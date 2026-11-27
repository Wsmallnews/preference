<?php

namespace Wsmallnews\Preference\Livewire\Concerns;

use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Wsmallnews\Preference\Exceptions\PreferenceException;
use Wsmallnews\Preference\Models\Preference;
use Wsmallnews\Preference\Support\Utils;

/**
 * Shared list state for the frontend and panel interaction components. The
 * data space is the tenant rule; a subject or an actor must anchor the rows,
 * and a partition only ever narrows an actor's list.
 */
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

    #[Locked]
    public Collection $records;

    public function initializeList(): void
    {
        $this->hasAuthUser() || $this->authUser(Filament::auth()->user());
        $this->records = $this->records ?? collect([]);

        $this->anchor();
        $this->effectiveSubjectType();
    }

    /**
     * Which object anchors the list, and so what each row is: a subject's rows
     * are actors, an actor's rows are subjects. Derived on every call, never
     * stored; one of the two is required, and the subject wins when both are set.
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

    public function getEmptyLabel(): ?string
    {
        return $this->getProperty('emptyLabel', __($this->labelKey('empty_heading')));
    }

    public function getEmptyTipLabel(): ?string
    {
        return $this->getProperty('emptyTipLabel', __($this->labelKey('empty_description')));
    }

    #[Computed]
    public function getCount(): int
    {
        return $this->getQuery()->count();
    }

    public function isManageable(): bool
    {
        return $this->manageable && $this->anchor() === 'preferencer';
    }

    protected function getCurrents()
    {
        return $this->records;
    }

    protected function labelKey(string $part): string
    {
        $suffix = $this->preferencer ? 'user' : 'subject';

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
            'preferenceable' => $this->applyContext($this->subjectQuery()->getQuery())->with(['preferencer']),
            'preferencer' => $this->applyContext($this->actorQuery()->getQuery())
                ->withPreferenceType($subjectType)
                ->with(['preferenceable']),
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

    /** Tenant rule, plus one partition only where the context names one. */
    protected function applyContext(Builder $query): Builder
    {
        $partition = $this->partitionScopeable();

        return filled($partition) ? $query->forScopeable($partition) : $query->scopeTenant();
    }

    protected function getFingerprint(): string
    {
        return md5(serialize([
            'anchor' => $this->anchor(),
            'preferencer' => $this->preferencer?->getKey(),
            'preferenceable' => $this->preferenceable?->getKey(),
            'subjectType' => $this->effectiveSubjectType(),
            'partition' => $this->partitionScopeable(),
        ]));
    }

    /**
     * Subject class in effect. Every list whose rows are subjects must name it;
     * a list anchored on a subject ignores it, its rows being actors. Missing or
     * not a model class is a wiring error, never an empty or mixed list.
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
            ->when($subjectType !== null, fn (Builder $query) => $query->withPreferenceType($subjectType))
            ->when($this->preferencer, fn (Builder $query) => $query->withPreferencer($this->preferencer))
            ->when($this->preferenceable, fn (Builder $query) => $query->withPreferenceable($this->preferenceable))
            ->withType($this->listType())
            ->with(['preferenceable', 'preferencer']);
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

    /**
     * Partition the list is narrowed to, or null when it is not narrowed at all.
     *
     * @return array{scope_type: string, scope_id: int}|null
     */
    abstract protected function partitionScopeable(): ?array;
}
