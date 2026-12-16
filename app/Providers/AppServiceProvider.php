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
use Illuminate\Database\Schema\Blueprint;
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
                if (! Schema::hasTable('clinic_hours_settings')) {
                    Schema::create('clinic_hours_settings', function (Blueprint $table) {
                        $table->id();
                        $table->string('campus')->unique();
                        $table->boolean('weekday_open')->default(true);
                        $table->string('weekday_start', 5)->default('08:00');
                        $table->string('weekday_end', 5)->default('17:00');
                        $table->boolean('saturday_open')->default(true);
                        $table->string('saturday_start', 5)->default('08:00');
                        $table->string('saturday_end', 5)->default('12:00');
                        $table->string('lunch_start', 5)->nullable()->default('12:00');
                        $table->string('lunch_end', 5)->nullable()->default('13:00');
                        $table->timestamps();
                    });
                } else {
                    Schema::table('clinic_hours_settings', function (Blueprint $table) {
                        if (! Schema::hasColumn('clinic_hours_settings', 'saturday_open')) {
                            $table->boolean('saturday_open')->default(true);
                        }
                        if (! Schema::hasColumn('clinic_hours_settings', 'saturday_start')) {
                            $table->string('saturday_start', 5)->default('08:00');
                        }
                        if (! Schema::hasColumn('clinic_hours_settings', 'saturday_end')) {
                            $table->string('saturday_end', 5)->default('12:00');
                        }
                    });
                }
                foreach (['users', 'patients', 'patient_identities', 'appointments', 'check_ins', 'clinic_providers', 'provider_schedules'] as $tbl) {
                    if (Schema::hasTable($tbl) && ! Schema::hasColumn($tbl, 'campus')) {
                        Schema::table($tbl, function (Blueprint $table) {
                            $table->string('campus', 20)->default('QC');
                        });
                    }
                }
                if (Schema::hasTable('clinic_providers')) {
                    Schema::table('clinic_providers', function (Blueprint $table) {
                        if (! Schema::hasColumn('clinic_providers', 'user_id')) {
                            $table->unsignedBigInteger('user_id')->nullable();
                        }
                        if (! Schema::hasColumn('clinic_providers', 'is_present_in_clinic')) {
                            $table->boolean('is_present_in_clinic')->default(false);
                        }
                    });
                }
                if (Schema::hasTable('medical_supplies') && (! Schema::hasColumn('medical_supplies', 'expiration_date') || ! Schema::hasColumn('medical_supplies', 'category') || ! Schema::hasColumn('medical_supplies', 'campus'))) {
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
