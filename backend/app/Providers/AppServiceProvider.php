<?php

namespace App\Providers;

use App\Console\Commands\RefreshPrematchOdds;
use App\Console\Commands\SettleBets;
use App\Models\User;
use App\Services\Betting\ApiFootballFixtureLookup;
use App\Services\Betting\ApiFootballResultLookup;
use App\Services\Betting\FixtureLookup;
use App\Services\Betting\OpenWallet;
use App\Services\Betting\PrematchSelectionOdds;
use App\Services\Betting\ResultLookup;
use App\Services\Betting\SelectionOdds;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(FixtureLookup::class, ApiFootballFixtureLookup::class);
        $this->app->bind(ResultLookup::class, ApiFootballResultLookup::class);
        $this->app->bind(SelectionOdds::class, PrematchSelectionOdds::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->commands([
            SettleBets::class,
            RefreshPrematchOdds::class,
        ]);

        User::created(function (User $user): void {
            app(OpenWallet::class)->for($user);
        });
    }
}
