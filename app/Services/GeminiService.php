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

        $payload = [
            'contents' => [
                ['parts' => [['text' => $prompt]]],
            ],
            'generationConfig' => [
                'maxOutputTokens' => 2048,
                'temperature' => 0.4,
            ],
        ];

        if ($systemInstruction !== '') {
            $payload['systemInstruction'] = [
                'parts' => [['text' => $systemInstruction]],
            ];
        }

        $models = [
            '/v1beta/models/gemini-2.5-flash-lite:generateContent',
            '/v1beta/models/gemini-2.5-flash:generateContent',
        ];

        foreach ($models as $path) {
            $url = "https://generativelanguage.googleapis.com{$path}?key=" . urlencode($apiKey);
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
