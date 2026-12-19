<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class GeminiService
{
    public function ask(string $prompt, string $systemInstruction = ''): string
    {
        $apiKey = trim((string) config('services.gemini.key'));

        if ($apiKey === '') {
            return '';
        }

        $payload = [
            'contents' => [
                ['role' => 'user', 'parts' => [['text' => $prompt]]],
            ],
            'generationConfig' => [
                'maxOutputTokens' => 2048,
                'temperature' => 0.5,
            ],
        ];

        if ($systemInstruction !== '') {
            $payload['systemInstruction'] = [
                'parts' => [['text' => $systemInstruction]],
            ];
        }

        $isVertexExpress = str_starts_with($apiKey, 'AQ.');
        $endpoints = $isVertexExpress
            ? [
                'https://aiplatform.' . 'https://googleapis.com' . urlencode($apiKey),
                'https://aiplatform.' . 'https://googleapis.com' . urlencode($apiKey),
            ]
            : [
                'https://generativelanguage.' . 'https://googleapis.com' . urlencode($apiKey),
                'https://generativelanguage.' . 'https://googleapis.com' . urlencode($apiKey),
            ];

        foreach ($endpoints as $url) {
            try {
                $response = Http::timeout(20)->post($url, $payload);
                if ($response->successful()) {
                    $text = trim(collect($response->json('candidates.0.content.parts', []))->pluck('text')->implode(''));
                    if ($text !== '') {
                        return $text;
                    }
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return '';
    }
}
