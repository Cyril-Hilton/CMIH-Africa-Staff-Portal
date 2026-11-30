<?php

namespace App\Providers;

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
        \App\Support\PortalLinks::configureConsoleRoot();

        // Account access and leave are the only approved outbound email categories.
        config(['performance.email_enabled'=>false,'creative.email_enabled'=>false]);
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Mail\Events\MessageSending::class, function ($event) {
            $allowed = [\App\Mail\PortalCredentialsMail::class, \App\Mail\LeaveApprovalNeededMail::class,
                \App\Mail\LeaveApplicantStatusMail::class, \App\Mail\LeaveCoverNotificationMail::class];
            $notification = $event->data['__laravel_notification'] ?? null;
            return in_array($event->data['__laravel_mailable'] ?? null, $allowed, true)
                || in_array($notification, [\Illuminate\Auth\Notifications\ResetPassword::class, \App\Notifications\MerchandiserResetPassword::class], true) ? null : false;
        });
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Notifications\Events\NotificationSending::class,
            fn ($event) => $event->channel === 'mail' && !($event->notification instanceof \Illuminate\Auth\Notifications\ResetPassword) ? false : null);


        \Illuminate\Validation\Rules\Password::defaults(function () {
            return \Illuminate\Validation\Rules\Password::min(8)
                ->letters()
                ->numbers();
        });

        \Illuminate\Support\Facades\View::composer(['layouts.app', 'layouts.guest', 'components.application-logo'], function ($view) {
            try {
                $theme = \App\Models\SiteContent::getValue('site_theme', 'BOLDER and BETTER');
            } catch (\Throwable $e) {
                $theme = 'BOLDER and BETTER';
            }
            $view->with('site_theme', (string) $theme);
        });
    }
}
