<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OllamaService
{
    protected string $baseUrl;
    protected string $model;

    public function __construct()
    {
        $this->baseUrl = config('ollama.url', 'http://host.docker.internal:11434');
        $this->model = config('ollama.model', 'qwen2.5:7b');
    }

    public function generate(string $prompt, ?string $format = null, array $options = [])
    {
        $payload = [
            'model' => $this->model,
            'prompt' => $prompt,
            'stream' => false,
        ];

        if ($format !== null) {
            $payload['format'] = $format;
        }

        if (!empty($options)) {
            $payload['options'] = $options;
        }

        try {
            $timeout = config('ollama.timeout', 180);
            $connectTimeout = config('ollama.connect_timeout', 15);

            $response = Http::connectTimeout($connectTimeout)
                ->timeout($timeout)
                ->post("{$this->baseUrl}/api/generate", $payload);

            if ($response->successful()) {
                $body = $response->body();


                $joined = '';
                $lines = preg_split('/\r?\n/', trim($body));
                $allJsonLike = true;
                foreach ($lines as $line) {
                    $line = trim($line);
                    if ($line === '') continue;
                    $decodedLine = json_decode($line, true);
                    if (json_last_error() === JSON_ERROR_NONE && isset($decodedLine['response'])) {
                        $joined .= $decodedLine['response'];
                    } else {
                        $allJsonLike = false;
                        break;
                    }
                }

                if ($allJsonLike && $joined !== '') {
                    return $joined;
                }


                return $body;
            }

            $body = $response->body();
            Log::error("Ollama Service Error: HTTP {$response->status()} - " . substr($body, 0, 200));
            throw new \Exception("Ollama API error: HTTP {$response->status()}");
        } catch (\Exception $e) {
            Log::error("Ollama Service Error: " . $e->getMessage());

            throw $e;
        }
    }


    public function healthCheck(): bool
    {
        $urls = array_unique(array_filter([
            rtrim($this->baseUrl, '/'),
            'http://127.0.0.1:11434',
            'http://localhost:11434',
        ]));

        $connectTimeout = config('ollama.connect_timeout', 15);

        foreach ($urls as $url) {
            try {
                $resp = Http::connectTimeout($connectTimeout)
                    ->timeout(5)
                    ->get("{$url}/api/tags");

                if ($resp->successful()) {
                    $this->baseUrl = $url;

                    return true;
                }
            } catch (\Exception) {
                continue;
            }
        }

        Log::warning('Ollama health check failed for all URLs: ' . implode(', ', $urls));

        return false;
    }

    public function getModel(): string
    {
        return $this->model;
    }
}
