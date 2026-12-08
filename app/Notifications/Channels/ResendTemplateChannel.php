<?php

namespace App\Notifications\Channels;

use App\Exceptions\ResendDeliveryException;
use App\Services\ResendEmailSender;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Resend\Exceptions\ErrorException;
use Resend\Exceptions\TransporterException;
use Resend\Exceptions\UnserializableResponse;
use RuntimeException;

class ResendTemplateChannel
{
    public function send(object $notifiable, Notification $notification): bool
    {
        if (! method_exists($notification, 'toResendTemplate')) {
            throw new RuntimeException('Resend notification has no template payload.');
        }

        $recipient = $notifiable->routeNotificationFor('mail', $notification);

        if (! is_string($recipient) || blank($recipient)) {
            throw new ResendDeliveryException('Resend notification has no mail recipient.');
        }

        $apiKey = config('services.resend.key');
        $template = $notification->toResendTemplate($notifiable);
        $templateId = $template['template_id'] ?? null;

        if (blank($apiKey) || blank($templateId)) {
            throw new ResendDeliveryException('Resend notification is missing required configuration.');
        }

        $fromAddress = config('mail.from.address');
        $fromName = config('mail.from.name');

        try {
            return app(ResendEmailSender::class)->send([
                'from' => "{$fromName} <{$fromAddress}>",
                'to' => [$recipient],
                'template' => [
                    'id' => $templateId,
                    'variables' => $template['variables'],
                ],
            ], $template['idempotency_key']);
        } catch (ErrorException|TransporterException|UnserializableResponse $exception) {
            Log::warning('Resend template delivery failed.', [
                'notification' => $notification::class,
                'template_id' => $templateId,
                'exception' => $exception::class,
            ]);

            throw new ResendDeliveryException('Resend template delivery failed.', previous: $exception);
        }
    }
}
