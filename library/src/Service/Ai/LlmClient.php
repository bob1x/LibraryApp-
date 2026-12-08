<?php
namespace App\Service\Ai;

use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Thin client for any OpenAI-compatible chat endpoint:
 *  - OpenRouter  : https://openrouter.ai/api/v1
 *  - Ollama      : http://localhost:11434/v1
 * Swap the implementation for symfony/ai-bundle's Agent/Platform if you prefer; the agents only depend on chat()/json().
 */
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
        $response = $this->http->request('POST', rtrim($this->baseUrl, '/') . '/chat/completions', [
            'headers' => [
                'Authorization' => 'Bearer ' . $this->apiKey,
                'HTTP-Referer' => 'http://localhost',
                'X-Title' => 'ISET Library',
            ],
            'json' => ['model' => $this->model, 'messages' => $messages, 'temperature' => $temperature],
            'timeout' => 120,
        ]);
        $data = $response->toArray();
        return trim((string) ($data['choices'][0]['message']['content'] ?? ''));
    }

    /** Asks for JSON and tolerates code fences / chatter around it. @return array<mixed> */
    public function json(array $messages): array
    {
        $raw = $this->chat($messages, 0.2);
        if (preg_match('/\{.*\}/s', $raw, $m)) {
            $decoded = json_decode($m[0], true);
            if (is_array($decoded)) { return $decoded; }
        }
        throw new \RuntimeException('The AI model did not return valid JSON. Try again or use a stronger model.');
    }
}
