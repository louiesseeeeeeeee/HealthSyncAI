<?php

use App\Support\EmailDeliveryPolicy;

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
        'queue_template_id' => env('RESEND_QUEUE_TEMPLATE_ID'),
        'templates' => [
            'appointment_slot_secured' => env('RESEND_TEMPLATE_APPOINTMENT_SLOT_SECURED') ?: '127da623-24fb-428a-9a01-9b2343524825',
            'appointment_schedule_confirmed' => env('RESEND_TEMPLATE_APPOINTMENT_SCHEDULE_CONFIRMED') ?: 'f1793457-727e-4525-96a0-0db9b3ce538f',
            'appointment_details_resent' => env('RESEND_TEMPLATE_APPOINTMENT_DETAILS_RESENT', '36a6139c-efb8-45c1-8a79-89c81c4bb0e3'),
            'appointment_no_show' => env('RESEND_TEMPLATE_APPOINTMENT_NO_SHOW', 'cdb76fb7-fbd7-456c-b4f2-ca39ae77fd7b'),
            'appointment_reminder' => env('RESEND_TEMPLATE_APPOINTMENT_REMINDER') ?: '25c229b6-4f61-46c8-a5e7-856900feb476',
            'queue_registration_confirmed' => env('RESEND_TEMPLATE_QUEUE_REGISTRATION_CONFIRMED') ?: 'a93727dc-a3fe-4e7f-aff1-9db4782439bd',
            'queue_notification_call' => env('RESEND_TEMPLATE_QUEUE_NOTIFICATION_CALL') ?: 'e3f568a4-816e-454d-883e-ae0d2f3a3a42',
            'password_reset' => env('RESEND_TEMPLATE_PASSWORD_RESET') ?: '55e41081-0648-426d-b4ca-17c0a34477a2',
            'staff_account_approved' => env('RESEND_TEMPLATE_STAFF_ACCOUNT_APPROVED') ?: '6192825d-ea70-4d4e-b565-09b6643a6268',
            'staff_account_rejected' => env('RESEND_TEMPLATE_STAFF_ACCOUNT_REJECTED') ?: '335b94a8-4039-4f15-8ce2-06e68b165501',
            'new_staff_registration' => env('RESEND_TEMPLATE_NEW_STAFF_REGISTRATION') ?: 'a63139cc-7426-4980-9676-216087b1d519',
            'failed_login_attempt_alert' => env('RESEND_TEMPLATE_FAILED_LOGIN_ATTEMPT_ALERT') ?: 'f49430d6-fae8-40cd-832a-9567196ed344',
            'system_error_alert' => env('RESEND_TEMPLATE_SYSTEM_ERROR_ALERT'),
        ],
        'system_error_alerts_enabled' => env('RESEND_SYSTEM_ERROR_ALERTS_ENABLED', false),
    ],

    'email_delivery' => [
        'enabled' => EmailDeliveryPolicy::isEnabled(
            env('EMAIL_DELIVERY_ENABLED'),
            env('APP_ENV', 'production'),
        ),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],
          'gemini' => [
        'key' => env('GEMINI_API_KEY'),
    ],



];
