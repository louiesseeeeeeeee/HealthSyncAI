<?php

namespace App\Providers;

use App\Listeners\RecordAuthenticationEvents;
use App\Notifications\Channels\ResendTemplateChannel;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Verified;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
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
        if (app()->environment('production')) {
            URL::forceRootUrl(config('app.url'));
            URL::forceScheme('https');

            try {
                if ((Schema::hasTable('medical_supplies') && (! Schema::hasColumn('medical_supplies', 'expiration_date') || ! Schema::hasColumn('medical_supplies', 'category') || ! Schema::hasColumn('medical_supplies', 'campus'))) || (Schema::hasTable('check_ins') && ! Schema::hasColumn('check_ins', 'civil_status')) || (Schema::hasTable('clinic_providers') && (! Schema::hasColumn('clinic_providers', 'campus') || ! Schema::hasColumn('clinic_providers', 'is_present_in_clinic')))) {
                    Artisan::call('migrate', ['--force' => true]);
                }
            } catch (\Throwable) {
                // Ignore if database is not yet initialized
            }
        }

        Event::listen(Login::class, [RecordAuthenticationEvents::class, 'loginSucceeded']);
        Event::listen(Failed::class, [RecordAuthenticationEvents::class, 'loginFailed']);
        Event::listen(Logout::class, [RecordAuthenticationEvents::class, 'loggedOut']);
        Event::listen(PasswordReset::class, [RecordAuthenticationEvents::class, 'passwordReset']);
        Event::listen(Verified::class, [RecordAuthenticationEvents::class, 'emailVerified']);
        Event::listen(NotificationSending::class, static function (NotificationSending $event): ?bool {
            if (config('services.email_delivery.enabled')) {
                return null;
            }

            return in_array($event->channel, [
                'mail',
                MailChannel::class,
                ResendTemplateChannel::class,
            ], true) ? false : null;
        });
    }
}
