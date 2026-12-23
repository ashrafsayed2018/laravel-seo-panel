<?php

namespace Ashraf\SeoPanel\Livewire;

use Illuminate\Support\Facades\Gate;

/** Every screen is closed until the app defines the "seo-panel" gate and it allows the user. */
trait AuthorizesSeoPanel
{
    /** Runs on every request, also when a button is pressed after the page was opened. */
    public function bootAuthorizesSeoPanel(): void
    {
        abort_unless(Gate::has('seo-panel') && Gate::allows('seo-panel'), 403);
    }
}
