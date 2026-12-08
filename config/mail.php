<?php

use App\Support\EmailDeliveryPolicy;

$emailDeliveryEnabled = EmailDeliveryPolicy::isEnabled(
    env('EMAIL_DELIVERY_ENABLED'),
    env('APP_ENV', 'production'),
);

$mailers = [
    'smtp' => [
        'transport' => 'smtp',
        'scheme' => env('MAIL_SCHEME'),
        'url' => env('MAIL_URL'),
        'host' => env('MAIL_HOST', '127.0.0.1'),
        'port' => env('MAIL_PORT', 2525),
        'username' => env('MAIL_USERNAME'),
        'password' => env('MAIL_PASSWORD'),
        'timeout' => null,
        'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
    ],
    'ses' => [
        'transport' => 'ses',
    ],
    'postmark' => [
        'transport' => 'postmark',
    ],
    'resend' => [
        'transport' => 'resend',
    ],
    'sendmail' => [
        'transport' => 'sendmail',
        'path' => env('MAIL_SENDMAIL_PATH', '/usr/sbin/sendmail -bs -i'),
    ],
    'log' => [
        'transport' => 'log',
        'channel' => env('MAIL_LOG_CHANNEL'),
    ],
    'array' => [
        'transport' => 'array',
    ],
    'failover' => [
        'transport' => 'failover',
        'mailers' => [
            'smtp',
            'log',
        ],
        'retry_after' => 60,
    ],
    'roundrobin' => [
        'transport' => 'roundrobin',
        'mailers' => [
            'ses',
            'postmark',
        ],
        'retry_after' => 60,
    ],
];

if (! $emailDeliveryEnabled) {
    // Explicitly selected mailers must not bypass the global delivery switch.
    $mailers = array_map(
        static fn (array $mailer): array => ['transport' => 'array'],
        $mailers,
    );
}

return [
    'default' => $emailDeliveryEnabled ? env('MAIL_MAILER', 'log') : 'array',

    'mailers' => $mailers,

    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'hello@example.com'),
        'name' => env('MAIL_FROM_NAME', env('APP_NAME', 'Laravel')),
    ],
];
