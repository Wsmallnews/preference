<?php

namespace Wsmallnews\Preference\Livewire\Components;

use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;
use Wsmallnews\Preference\Exceptions\PreferenceException;
use Wsmallnews\Preference\Models\Concerns\Preferenceable\Followable;
use Wsmallnews\Support\Livewire\Concerns\HasAuth;
use Wsmallnews\Support\Support\Utils;

/** Frontend follow toggle button for one subject. */
class FollowButton extends Base
{
    use HasAuth;

    #[Locked]
    public Model $preferenceable;

    /** Whether to show the follower count next to the button. */
    #[Locked]
    public bool $showCount = true;

    public function mount(): void
    {
        if (! in_array(Followable::class, class_uses_recursive($this->preferenceable))) {
            throw new PreferenceException('The preferenceable model must use the Followable trait.');
        }
    }

    public function snToggle(): void
    {
        if (Utils::isTrashed($this->preferenceable)) {
            Notification::make()
                ->title(__('sn-preference::preference.button.record_not_found'))
                ->warning()
                ->send();

            return;
        }

        $authUser = $this->getAuthUser();

        if (! $authUser instanceof Model || ! method_exists($authUser, 'toggleFollow')) {
            Notification::make()
                ->title(__('sn-preference::preference.button.login_required'))
                ->warning()
                ->send();

            return;
        }

        if ($this->preferenceable->is($authUser)) {
            return;
        }

        $authUser->toggleFollow($this->preferenceable);

        $this->preferenceable->refresh();
    }

    public function render()
    {
        $authUser = $this->getAuthUser();

        $isSelf = $authUser instanceof Model && $this->preferenceable->is($authUser);

        $following = $authUser instanceof Model
            && method_exists($authUser, 'isFollowing')
            && $authUser->isFollowing($this->preferenceable);

        return view('sn-preference::livewire.components.follow-button', [
            'isSelf' => $isSelf,
            'following' => $following,
            'count' => (int) ($this->preferenceable->counter['followed_num'] ?? 0),
        ]);
    }
}
