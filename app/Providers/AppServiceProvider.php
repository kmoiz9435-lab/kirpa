<?php

namespace App\Providers;

use App\Services\PaymentReminderService;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Step 12 — Super Admin always passes; module-wise permissions available.
        \Illuminate\Support\Facades\Gate::before(function (?\App\Models\User $user, string $ability) {
            if ($user && $user->isActive() && $user->isSuperAdmin()) {
                return true;
            }

            return null; // fall through to policies
        });

        // Register Settings policy (no model).
        \Illuminate\Support\Facades\Gate::policy(\App\Models\Setting::class, \App\Policies\SettingPolicy::class);

        View::composer('components.admin.topbar', function ($view) {
            if (! $view->offsetExists('paymentReminders')) {
                $view->with('paymentReminders', app(PaymentReminderService::class)->dueReminders());
            }
        });
    }
}
