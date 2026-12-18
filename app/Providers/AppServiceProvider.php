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
        if (app()->environment('production') || str_starts_with((string) config('app.url'), 'https://') || str_contains((string) request()->getHost(), 'healthsyncai.cloud')) {
            URL::forceScheme('https');

            try {
                if (Schema::hasTable('users')) {
                    Schema::table('users', function (Blueprint $table) {
                        if (! Schema::hasColumn('users', 'last_seen_at')) {
                            $table->timestamp('last_seen_at')->nullable();
                        }
                        if (! Schema::hasColumn('users', 'campus')) {
                            $table->string('campus', 20)->default('QC');
                        }
                    });
                }
                if (! Schema::hasTable('workspace_click_logs')) {
                    Schema::create('workspace_click_logs', function (Blueprint $table) {
                        $table->id();
                        $table->unsignedBigInteger('user_id')->index();
                        $table->string('role', 50)->nullable();
                        $table->string('campus', 30)->nullable()->index();
                        $table->string('action_type', 40)->nullable();
                        $table->string('element_label', 255)->nullable();
                        $table->string('page_url', 500)->nullable();
                        $table->json('metadata')->nullable();
                        $table->timestamps();
                    });
                }
                if (Schema::hasTable('check_ins')) {
                    Schema::table('check_ins', function (Blueprint $table) {
                        foreach ([
                            'campus' => fn () => $table->string('campus', 20)->default('QC'),
                            'visit_type' => fn () => $table->string('visit_type', 40)->default('walk_in'),
                            'requested_at' => fn () => $table->timestamp('requested_at')->nullable(),
                            'check_in_date' => fn () => $table->date('check_in_date')->nullable(),
                            'queue_number' => fn () => $table->unsignedInteger('queue_number')->nullable(),
                            'queue_registered_at' => fn () => $table->timestamp('queue_registered_at')->nullable(),
                            'called_at' => fn () => $table->timestamp('called_at')->nullable(),
                            'completed_at' => fn () => $table->timestamp('completed_at')->nullable(),
                            'time_in_at' => fn () => $table->timestamp('time_in_at')->nullable(),
                            'time_out_at' => fn () => $table->timestamp('time_out_at')->nullable(),
                            'appointments_due_at_registration' => fn () => $table->unsignedInteger('appointments_due_at_registration')->default(0),
                            'consultations_in_progress_at_registration' => fn () => $table->unsignedInteger('consultations_in_progress_at_registration')->default(0),
                            'symptom_concern' => fn () => $table->string('symptom_concern', 255)->nullable(),
                            'symptom_summary' => fn () => $table->text('symptom_summary')->nullable(),
                            'possible_match_patient_id' => fn () => $table->unsignedBigInteger('possible_match_patient_id')->nullable(),
                            'requested_patient_id' => fn () => $table->unsignedBigInteger('requested_patient_id')->nullable(),
                            'reviewed_by_user_id' => fn () => $table->unsignedBigInteger('reviewed_by_user_id')->nullable(),
                            'existing_patient_number' => fn () => $table->string('existing_patient_number', 50)->nullable(),
                            'consent_given' => fn () => $table->boolean('consent_given')->default(true),
                            'age' => fn () => $table->unsignedTinyInteger('age')->nullable(),
                            'civil_status' => fn () => $table->string('civil_status', 30)->nullable(),
                            'strand_course' => fn () => $table->string('strand_course', 120)->nullable(),
                            'emergency_contact_name' => fn () => $table->string('emergency_contact_name', 150)->nullable(),
                            'emergency_contact_relationship' => fn () => $table->string('emergency_contact_relationship', 80)->nullable(),
                            'emergency_contact_number' => fn () => $table->string('emergency_contact_number', 30)->nullable(),
                            'family_history' => fn () => $table->json('family_history')->nullable(),
                            'personal_medical_history' => fn () => $table->json('personal_medical_history')->nullable(),
                            'social_history' => fn () => $table->json('social_history')->nullable(),
                            'laboratory_examinations' => fn () => $table->json('laboratory_examinations')->nullable(),
                            'immunization_record' => fn () => $table->json('immunization_record')->nullable(),
                        ] as $col => $add) {
                            if (! Schema::hasColumn('check_ins', $col)) {
                                $add();
                            }
                        }
                    });
                }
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
