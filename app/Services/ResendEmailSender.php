<?php

namespace App\Services;

use Resend\Client;

class ResendEmailSender
{
    public function __construct(private ?Client $client = null) {}

    /**
     * Send a template email through the installed Resend SDK.
     *
     * @param  array<string, mixed>  $payload
     */
    public function send(array $payload, string $idempotencyKey): bool
    {
        if (! config('services.email_delivery.enabled')) {
            return false;
        }

        ($this->client ?? \Resend::client((string) config('services.resend.key')))
            ->emails
            ->send($payload, ['idempotency_key' => $idempotencyKey]);

        return true;
    }
}
