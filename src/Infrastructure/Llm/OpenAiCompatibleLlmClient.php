<?php

declare(strict_types=1);

namespace App\Infrastructure\Llm;

use App\Application\Classification\LlmClient;
use App\Application\Classification\PermanentLlmError;
use App\Application\Classification\PromptBuilder;
use App\Application\Classification\RawLlmOutput;
use App\Application\Classification\TransientLlmError;
use App\Domain\ValueObject\TicketContent;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Speaks the OpenAI chat-completions protocol. The base URL points at a hosted
 * provider or a local server such as Ollama; the key is optional because
 * Ollama does not require one.
 */
final readonly class OpenAiCompatibleLlmClient implements LlmClient
{
    private const string PROVIDER = 'openai-compatible';

    public function __construct(
        private HttpClientInterface $httpClient,
        private PromptBuilder $promptBuilder,
        private string $baseUrl,
        private string $model,
        private string $apiKey,
        private float $timeoutSeconds,
    ) {
    }

    public function classify(TicketContent $content, ?string $validationError = null): RawLlmOutput
    {
        $baseUrl = trim($this->baseUrl);

        // PRD NFR5: with no provider configured the system must still run.
        // This is permanent, so the pipeline goes straight to the rules.
        if ('' === $baseUrl) {
            throw new PermanentLlmError('LLM_BASE_URL is not configured; using the rules fallback.');
        }

        $prompt = $this->promptBuilder->build($content, $validationError);
        $headers = [];

        if ('' !== trim($this->apiKey)) {
            $headers['Authorization'] = 'Bearer '.$this->apiKey;
        }

        try {
            $response = $this->httpClient->request('POST', rtrim($baseUrl, '/').'/chat/completions', [
                'headers' => $headers,
                'json' => [
                    'model' => $this->model,
                    'messages' => [
                        ['role' => 'system', 'content' => $prompt->system],
                        ['role' => 'user', 'content' => $prompt->user],
                    ],
                    'temperature' => 0,
                    // Ask the provider for a JSON object. The validator remains
                    // the authority; a provider that ignores this still works.
                    'response_format' => ['type' => 'json_object'],
                ],
                'timeout' => $this->timeoutSeconds,
            ]);

            $status = $response->getStatusCode();
            $body = $response->getContent(false);
        } catch (TransportExceptionInterface $exception) {
            throw new TransientLlmError('The LLM request failed: '.$exception->getMessage(), 0, $exception);
        }

        if (429 === $status || $status >= 500) {
            throw new TransientLlmError(sprintf('The LLM provider returned HTTP %d.', $status));
        }

        if ($status < 200 || $status >= 300) {
            throw new PermanentLlmError(sprintf('The LLM provider returned HTTP %d.', $status));
        }

        try {
            $payload = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new TransientLlmError('The LLM provider returned a non-JSON response.', 0, $exception);
        }

        if (!is_array($payload)) {
            throw new TransientLlmError('The LLM provider returned an unexpected response.');
        }

        $choices = $payload['choices'] ?? null;

        if (!is_array($choices) || !isset($choices[0]) || !is_array($choices[0])) {
            throw new TransientLlmError('The LLM response has no choices.');
        }

        $message = $choices[0]['message'] ?? null;

        if (!is_array($message) || !isset($message['content']) || !is_string($message['content'])) {
            throw new TransientLlmError('The LLM response has no message content.');
        }

        $usage = $payload['usage'] ?? null;

        return new RawLlmOutput(
            $message['content'],
            self::PROVIDER,
            $this->model,
            $this->tokenCount($usage, 'prompt_tokens'),
            $this->tokenCount($usage, 'completion_tokens'),
        );
    }

    private function tokenCount(mixed $usage, string $field): ?int
    {
        if (!is_array($usage)) {
            return null;
        }

        $value = $usage[$field] ?? null;

        return is_int($value) ? $value : null;
    }
}
