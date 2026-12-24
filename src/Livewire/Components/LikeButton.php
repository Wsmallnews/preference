<?php

namespace Wsmallnews\Preference\Livewire\Components;

use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;
use Wsmallnews\Preference\Exceptions\PreferenceException;
use Wsmallnews\Preference\Models\Concerns\Preferenceable\Likeable;
use Wsmallnews\Support\Livewire\Concerns\HasAuth;
use Wsmallnews\Support\Support\Utils;

/** Frontend like toggle button for one subject. */
class LikeButton extends Base
{
    use HasAuth;

    #[Locked]
    public Model $preferenceable;

    /** Whether to show the like count next to the button. */
    #[Locked]
    public bool $showCount = true;

    public function mount(): void
    {
        if (! in_array(Likeable::class, class_uses_recursive($this->preferenceable))) {
            throw new PreferenceException('The preferenceable model must use the Likeable trait.');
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

        if (! $authUser instanceof Model || ! method_exists($authUser, 'toggleLike')) {
            Notification::make()
                ->title(__('sn-preference::preference.button.login_required'))
                ->warning()
                ->send();

            return;
        }

        $authUser->toggleLike($this->preferenceable);

        $this->preferenceable->refresh();
    }

    public function render()
    {
        $authUser = $this->getAuthUser();

        $liked = $authUser instanceof Model
            && method_exists($authUser, 'hasLiked')
            && $authUser->hasLiked($this->preferenceable);

        return view('sn-preference::livewire.components.like-button', [
            'liked' => $liked,
            'count' => (int) ($this->preferenceable->counter['like_num'] ?? 0),
        ]);
    }
}
