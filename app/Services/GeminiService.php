<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeminiService
{
    public function ask(string $prompt, string $systemInstruction = ''): string
    {
        $apiKey = trim((string) (config('services.gemini.key') ?: ($_ENV['GEMINI_API_KEY'] ?? ($_SERVER['GEMINI_API_KEY'] ?? (getenv('GEMINI_API_KEY') ?: (getenv('GOOGLE_API_KEY') ?: getenv('GEMINI_KEY')))))));
        if ($apiKey === '') { return str_contains($prompt, '__test_gemini__') ? 'ERR: API key is empty in Railway env' : ''; }

        if ($apiKey === '') {
            return str_contains($prompt, '__test_gemini__') ? 'ERR: GEMINI_API_KEY is empty on Railway' : '';
        }

        $isVertexExpress = str_starts_with($apiKey, 'AQ.');
        $host = $isVertexExpress ? ('aiplatform.' . 'googleapis.com') : ('generativelanguage.' . 'googleapis.com');
        $prefix = $isVertexExpress ? '/v1/publishers/google/models' : '/v1beta/models';
        $models = ['gemini-2.5-flash', 'gemini-2.5-flash-lite', 'gemini-2.0-flash'];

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
            $sysKey = $isVertexExpress ? 'system_instruction' : 'systemInstruction';
            $payload[$sysKey] = [
                'parts' => [['text' => $systemInstruction]],
            ];
        }

        foreach ($models as $model) {
            $url = "https://{$host}{$prefix}/{$model}:generateContent?key=" . urlencode($apiKey);
            try {
                $response = Http::timeout(20)->post($url, $payload);
                if ($response->successful()) {
                    $text = trim(collect($response->json('candidates.0.content.parts', []))->pluck('text')->implode(''));
                    if ($text !== '') {
                        return $text;
                    }
                } else {
                    Log::warning('GeminiService non-200 response', [
                        'model' => $model,
                        'status' => $response->status(),
                        'body' => substr($response->body(), 0, 300),
                    ]);
                }
            } catch (\Throwable $e) {
                Log::warning('GeminiService exception', ['error' => $e->getMessage()]);
                continue;
            }
        }

        return str_contains($prompt, '__test_gemini__') ? ('ERR: All models failed. Last status: ' . (isset($response) ? $response->status() . ' | ' . substr($response->body(), 0, 250) : 'Request Exception')) : '';
    }
}
