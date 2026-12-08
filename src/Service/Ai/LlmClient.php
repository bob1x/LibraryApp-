<?php

namespace App\Service\Ai;

use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Calls any OpenAI-compatible endpoint (OpenRouter or Ollama) using plain PHP streams. */
class LlmClient
{
    public function __construct(
        private HttpClientInterface $http,
        private string $baseUrl,
        private string $apiKey,
        private string $model,
    ) {}

    /** @param array<int,array{role:string,content:string}> $messages */
    public function chat(array $messages, float $temperature = 0.3): string
    {
        $key = trim($this->apiKey, " \t\n\r\0\x0B\"'");
        $payload = json_encode(['model' => trim($this->model), 'messages' => $messages, 'temperature' => $temperature, 'max_tokens' => 1200]);
        $ctx = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => "Authorization: Bearer $key\r\nContent-Type: application/json\r\n",
            'content' => $payload,
            'timeout' => 120,
            'ignore_errors' => true,
        ]]);
        $raw = @file_get_contents(rtrim(trim($this->baseUrl), '/') . '/chat/completions', false, $ctx);
        if ($raw === false) {
            throw new \RuntimeException('Cannot reach the AI provider (network or SSL problem).');
        }
        $status = 0;
        if (isset($http_response_header[0]) && preg_match('#\s(\d{3})\s#', $http_response_header[0], $m)) {
            $status = (int) $m[1];
        }
        $data = json_decode($raw, true);
        if ($status >= 400 || !is_array($data)) {
            throw new \RuntimeException(sprintf('HTTP %d from provider: %s (key used: %s...%s, %d chars)', $status, mb_substr($raw, 0, 250), substr($key, 0, 9), substr($key, -4), strlen($key)));
        }
        return trim((string) ($data['choices'][0]['message']['content'] ?? ''));
    }

    /** Asks for JSON and tolerates code fences / chatter around it. @return array<mixed> */
    public function json(array $messages): array
    {
        $raw = $this->chat($messages, 0.2);
        if (preg_match('/\{.*\}/s', $raw, $m)) {
            $decoded = json_decode($m[0], true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        throw new \RuntimeException('The AI model did not return valid JSON. Try again or use a stronger model.');
    }
}
