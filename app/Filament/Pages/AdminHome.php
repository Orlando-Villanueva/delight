<?php

namespace App\Filament\Pages;

use App\Services\RecapEmailSchedule;
use Filament\Pages\Dashboard;

class AdminHome extends Dashboard
{
    protected static ?string $title = 'Admin';

    protected string $view = 'filament.pages.admin-home';

    protected function getViewData(): array
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        return ['recapCampaign' => app(RecapEmailSchedule::class)->status()];
    }
}
