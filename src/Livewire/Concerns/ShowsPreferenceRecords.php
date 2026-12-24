<?php

namespace Wsmallnews\Preference\Livewire\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Wsmallnews\Preference\Exceptions\PreferenceException;
use Wsmallnews\Preference\Models\Preference;
use Wsmallnews\Preference\Support\Utils;
use Wsmallnews\Support\Contracts\HasSnIdentifiable;
use Wsmallnews\Support\Features\Site\SiteContext;
use Wsmallnews\Support\Support\Utils as SupportUtils;

/** Shared list state of the frontend and panel preference components. */
trait ShowsPreferenceRecords
{
    #[Locked]
    public ?Model $preferencer = null;

    #[Locked]
    public ?Model $preferenceable = null;

    #[Locked]
    public bool $manageable = false;

    /**
     * Model class of the subjects a list whose rows are subjects shows. A class
     * name, never a morph alias: the list resolves the alias itself, so an alias
     * change never touches a call site.
     *
     * @var class-string<Model>|null
     */
    #[Locked]
    public ?string $subjectType = null;

    /** Heading of the empty state; null shows the translation. */
    #[Locked]
    public ?string $emptyLabel = null;

    /** Second line of the empty state; null shows the translation. */
    #[Locked]
    public ?string $emptyTipLabel = null;

    /** Title of the list; null shows the translation. Not `heading`: the panel page class a panel list extends owns that name. */
    #[Locked]
    public ?string $listHeading = null;

    public function initializeList(): void
    {
        if (! $this->hasAuthUser()) {
            $actor = app(SiteContext::class)->actor();

            $actor instanceof HasSnIdentifiable && $this->authUser($actor);
        }

        $this->anchor();
        $this->effectiveSubjectType();
    }

    /**
     * Which object anchors the list, and so what each row is: a subject's rows
     * are actors, an actor's rows are subjects. The subject wins when both are set.
     *
     * @throws PreferenceException
     */
    public function anchor(): string
    {
        return match (true) {
            filled($this->preferenceable) => 'preferenceable',
            filled($this->preferencer) => 'preferencer',
            default => throw new PreferenceException('A list needs preferencer or preferenceable: the object its rows hang on.'),
        };
    }

    public function snHeading(): string
    {
        return $this->listHeading ?? __($this->labelKey('title'));
    }

    public function getEmptyLabel(): ?string
    {
        return $this->emptyLabel ?? __($this->labelKey('empty_heading'));
    }

    public function getEmptyTipLabel(): ?string
    {
        return $this->emptyTipLabel ?? __($this->labelKey('empty_description'));
    }

    #[Computed]
    public function getCount(): int
    {
        return $this->getQuery()->count();
    }

    public function isManageable(): bool
    {
        if (! $this->manageable || $this->anchor() !== 'preferencer') {
            return false;
        }

        $authUser = $this->getAuthUser();

        return $authUser instanceof Model && $this->preferencer?->is($authUser);
    }

    protected function labelKey(string $part): string
    {
        $suffix = $this->anchor() === 'preferenceable' ? 'subject' : 'user';

        return "sn-preference::preference.components.{$this->listTypeKey()}_{$part}_{$suffix}";
    }

    protected function listView(): string
    {
        return "sn-preference::livewire.components.{$this->listTypeKey()}";
    }

    protected function getQuery()
    {
        $subjectType = $this->effectiveSubjectType();

        return match ($this->anchor()) {
            'preferenceable' => $this->subjectQuery()->getQuery()
                ->with(SupportUtils::withTrashedRelations(['preferencer'])),
            'preferencer' => $this->applyContext($this->actorQuery()->getQuery())
                ->with(SupportUtils::withTrashedRelations(['preferenceable']))
                ->withPreferenceType($subjectType),
        };
    }

    /** A row action's target: only while the list is manageable, and only inside its anchors. */
    protected function findManageableRecord(int | string $id): ?Preference
    {
        return $this->isManageable() ? $this->addressableRecords()->find($id) : null;
    }

    /** The records behind a batch action; empty unless the list is manageable. */
    protected function selectedRecords()
    {
        return $this->isManageable()
            ? $this->addressableRecords()->whereIn('id', $this->selected)->get()
            : collect();
    }

    /**
     * Data space of the list: a subject anchors its own records, which only leaves
     * the tenant rule to apply; an actor has no data space of its own, so the page
     * says which site partition to read.
     */
    protected function applyContext(Builder $query): Builder
    {
        return $this->anchor() === 'preferenceable'
            ? $query->tenant()
            : $query->siteContext($this->partitionFilter());
    }

    /**
     * Subject class in effect. Every list whose rows are subjects must name it;
     * a list anchored on a subject ignores it, its rows being actors.
     *
     * @throws PreferenceException
     */
    protected function effectiveSubjectType(): ?string
    {
        if ($this->anchor() === 'preferenceable') {
            return null;
        }

        if ($this->subjectType === null) {
            throw new PreferenceException('A list whose rows are subjects needs subject-type, the model class of its rows.');
        }

        if (! is_subclass_of($this->subjectType, Model::class)) {
            throw new PreferenceException("Subject type [{$this->subjectType}] must be an Eloquent model class name.");
        }

        return $this->subjectType;
    }

    /** Query over the rows the list may address by id; actions never touch anything else. */
    private function addressableRecords(): Builder
    {
        $subjectType = $this->effectiveSubjectType();

        return $this->applyContext(Utils::getPreferenceModel()::query())
            ->with(SupportUtils::withTrashedRelations(['preferenceable', 'preferencer']))
            ->when($subjectType !== null, fn (Builder $query) => $query->withPreferenceType($subjectType))
            ->when($this->preferencer, fn (Builder $query) => $query->withPreferencer($this->preferencer))
            ->when($this->preferenceable, fn (Builder $query) => $query->withPreferenceable($this->preferenceable))
            ->withType($this->listType());
    }

    protected function subjectQuery(): MorphMany
    {
        return match ($this->listType()) {
            'like' => $this->preferenceable->likeRecords(),
            'follow' => $this->preferenceable->followRecords(),
            'view' => $this->preferenceable->viewRecords(),
        };
    }

    protected function actorQuery(): MorphMany
    {
        return match ($this->listType()) {
            'like' => $this->preferencer->likes(),
            'follow' => $this->preferencer->follows(),
            'view' => $this->preferencer->views(),
        };
    }

    /** Interaction the list shows: like, follow or view. */
    abstract protected function listType(): string;

    /** Plural key of that interaction, used for the view name and the translation keys. */
    abstract protected function listTypeKey(): string;

    /** Partition the list is narrowed to, or null when it is not narrowed at all. */
    abstract protected function partitionFilter(): ?string;
}
