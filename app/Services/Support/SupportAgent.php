<?php

namespace App\Services\Support;

use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Services\Llm\LlmClient;
use Illuminate\Support\Facades\Log;
use Throwable;

class SupportAgent
{
    private const MAX_TOOL_ROUNDS = 3;

    public function __construct(
        private readonly LlmClient $llm,
        private readonly SupportToolRegistry $tools,
    ) {}

    public function reply(ChatSession $session, string $userMessage): ChatMessage
    {
        $session->messages()->create(['role' => 'user', 'content' => $userMessage]);

        try {
            for ($round = 0; $round <= self::MAX_TOOL_ROUNDS; $round++) {
                $response = $this->llm->generate($this->history($session), $this->tools->definitions());

                if (! $response->requestsTool()) {
                    return $session->messages()->create([
                        'role' => 'assistant',
                        'content' => $response->text ?: 'I could not prepare a response. Please try again.',
                    ]);
                }

                if ($round === self::MAX_TOOL_ROUNDS) {
                    return $session->messages()->create([
                        'role' => 'assistant',
                        'content' => 'I reached the limit for support actions in one message. Please try a more specific request.',
                    ]);
                }

                $arguments = $response->toolArguments ?? [];
                $result = $this->tools->execute($response->toolName, $arguments);
                $payload = $result + ['_arguments' => $arguments];
                $session->messages()->create([
                    'role' => 'tool',
                    'content' => $this->toolSummary($result),
                    'tool_name' => $response->toolName,
                    'tool_payload' => $payload,
                ]);
            }
        } catch (Throwable $exception) {
            Log::warning('Support agent request failed.', ['exception' => $exception::class]);

            return $session->messages()->create([
                'role' => 'assistant',
                'content' => 'I’m having trouble reaching support tools right now. Please try again in a moment.',
            ]);
        }

        return $session->messages()->create(['role' => 'assistant', 'content' => 'Please try your request again.']);
    }

    /** @return array<int, array{role: string, content: string, id: int, tool_name: ?string, tool_payload: ?array<string, mixed>}> */
    private function history(ChatSession $session): array
    {
        return $session->messages()->get()->map(function (ChatMessage $message): array {
            $toolPayload = $message->getAttribute('tool_payload');
            $payload = null;

            if (is_array($toolPayload)) {
                $payload = [];
                foreach ($toolPayload as $key => $value) {
                    if (is_string($key)) {
                        $payload[$key] = $value;
                    }
                }
            }
            $role = match ($message->role) {
                'user' => 'user',
                'tool' => 'tool',
                'assistant' => 'assistant',
                default => null,
            };

            if ($role === null) {
                $role = 'assistant';
            }

            return [
                'id' => $message->id,
                'role' => $role,
                'content' => $message->content,
                'tool_name' => $message->tool_name,
                'tool_payload' => $payload,
            ];
        })->all();
    }

    /** @param array<string, mixed> $payload */
    private function toolSummary(array $payload): string
    {
        return (string) ($payload['message'] ?? match ($payload['ok'] ?? false) {
            false => 'The tool could not complete this request.',
            default => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: 'Tool completed.',
        });
    }
}
