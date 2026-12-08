<?php

namespace App\Notifications\Concerns;

use App\Notifications\Channels\ResendTemplateChannel;

trait UsesResendTemplate
{
    abstract public function resendTemplateName(): string;

    abstract public function resendTemplateSubject(): string;

    /**
     * @return array<string, string>
     */
    abstract public function resendTemplateVariables(object $notifiable): array;

    abstract public function resendIdempotencyKey(object $notifiable): string;

    /**
     * @return list<class-string|string>
     */
    protected function resendMailChannels(): array
    {
        return filled(config('services.resend.templates.'.$this->resendTemplateName()))
            ? [ResendTemplateChannel::class]
            : ['mail'];
    }

    /**
     * @return array{
     *   template_id: string,
     *   subject: string,
     *   variables: array<string, string>,
     *   idempotency_key: string
     * }
     */
    public function toResendTemplate(object $notifiable): array
    {
        return [
            'template_id' => config('services.resend.templates.'.$this->resendTemplateName()),
            'subject' => $this->resendTemplateSubject(),
            'variables' => $this->resendTemplateVariables($notifiable),
            'idempotency_key' => $this->resendIdempotencyKey($notifiable),
        ];
    }
}
