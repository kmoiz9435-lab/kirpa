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

        View::composer(['components.admin.topbar', 'components.admin.sidebar'], function ($view) {
            if (! $view->offsetExists('paymentReminders')) {
                $view->with('paymentReminders', app(PaymentReminderService::class)->dueReminders());
            }
        });

        View::composer('components.admin.sidebar', function ($view) {
            if (! $view->offsetExists('todoCounts')) {
                if (\Illuminate\Support\Facades\Schema::hasTable('todos')) {
                    $today = now()->startOfDay()->toDateString();
                    $view->with('todoCounts', [
                        'pending' => \App\Models\Todo::query()->pending()->count(),
                        'urgent' => \App\Models\Todo::query()
                            ->pending()
                            ->whereNotNull('due_date')
                            ->whereDate('due_date', '<=', $today)
                            ->count(),
                    ]);
                } else {
                    $view->with('todoCounts', ['pending' => 0, 'urgent' => 0]);
                }
            }

            if (! $view->offsetExists('dueChequesCount')) {
                $view->with(
                    'dueChequesCount',
                    \Illuminate\Support\Facades\Schema::hasTable('cheques')
                        ? \App\Models\Cheque::query()
                            ->whereIn('status', ['pending', 'deposited'])
                            ->whereDate('cheque_date', '<=', now()->toDateString())
                            ->count()
                        : 0
                );
            }
        });
    }
}
