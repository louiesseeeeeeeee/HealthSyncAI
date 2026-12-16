<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class GeminiService
{
    public function ask(string $prompt, string $systemInstruction = ''): string
    {
        $apiKey = config('services.gemini.key');

        if (blank($apiKey)) {
            return '';
        }

        $host = 'generativelanguage.' . 'googleapis.com';
        $path = '/v1beta/models/gemini-3.5-flash-lite:generateContent';
        $url = "https://{$host}{$path}?key=" . urlencode($apiKey);

        $payload = [
            'contents' => [
                ['parts' => [['text' => $prompt]]],
            ],
            'generationConfig' => [
                'maxOutputTokens' => 2048,
                'temperature' => 0.3,
            ],
        ];

        if ($systemInstruction !== '') {
            $payload['systemInstruction'] = [
                'parts' => [['text' => $systemInstruction]],
            ];
        }

        try {
            $response = Http::timeout(20)->post($url, $payload);
        } catch (\Throwable $e) {
            return '';
        }

        if ($response->failed()) {
            return '';
        }

        return collect($response->json('candidates.0.content.parts', []))->pluck('text')->implode('');
    }
}
