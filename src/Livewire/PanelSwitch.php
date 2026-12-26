<?php

namespace Ashraf\SeoPanel\Livewire;

use Ashraf\SeoPanel\SeoPanel;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * <livewire:seo-panel.switch />
 *
 * Only for users with the role in seo-panel.switch_role. Everyone else sees nothing, so it can
 * be on a page that other people use too.
 */
class PanelSwitch extends Component
{
    /** Says what it should become, so two people pressing at once do not undo each other. */
    public function switchTo(bool $on): void
    {
        abort_unless($this->allowed(), 403);

        SeoPanel::switchTo($on);
    }

    public function render(): View
    {
        return view('seo-panel::livewire.switch', ['allowed' => $this->allowed(), 'on' => SeoPanel::enabled()]);
    }

    private function allowed(): bool
    {
        $user = auth()->user();
        $role = config('seo-panel.switch_role', 'admin');

        if (! $user || ! is_string($role) || $role === '') {
            return false;
        }

        // spatie/laravel-permission, or a plain "role" column
        if (method_exists($user, 'hasRole')) {
            return $user->hasRole($role);
        }

        $own = $user->getAttributes()['role'] ?? null;

        return $own === $role;
    }
}
