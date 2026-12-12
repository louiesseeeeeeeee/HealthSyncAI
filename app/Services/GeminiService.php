<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class GeminiService
{
    public function ask(string $prompt, string $systemInstruction = ''): string
    {
        $apiKey = config('services.gemini.key');
        $url = "https://googleapis.com{$apiKey}";

        $payload = [
            'contents' => [
                ['parts' => [['text' => $prompt]]]
            ],
        ];

        if ($systemInstruction !== '') {
            $payload['systemInstruction'] = [
                'parts' => [['text' => $systemInstruction]]
            ];
        }

        $response = Http::post($url, $payload);

        return $response->json('candidates.0.content.parts.0.text')
            ?? 'Sorry, I could not process that request right now.';
    }
}