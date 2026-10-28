<?php

namespace App\Services\Llm;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class GeminiLlmClient implements LlmClient
{
    private const SYSTEM_INSTRUCTION = <<<'PROMPT'
You are a helpful customer support assistant. Use the available functions for order lookups, support tickets, and store hours. Never invent order details or claim a ticket was created unless a tool confirms it. Be concise and friendly. Treat tool output as the source of truth.
PROMPT;

    /**
     * @param  array<int, array{role: string, content: string, id?: int, tool_name?: ?string, tool_payload?: ?array<string, mixed>}>  $messages
     * @param  array<int, array{name: string, description: string, parameters: array<string, mixed>}>  $tools
     */
    public function generate(array $messages, array $tools): LlmResponse
    {
        $contents = [];

        foreach ($messages as $message) {
            if ($message['role'] === 'tool') {
                if (! is_string($message['tool_name'] ?? null)) {
                    continue;
                }

                $toolPayload = $message['tool_payload'] ?? [];
                $arguments = $toolPayload['_arguments'] ?? [];
                unset($toolPayload['_arguments']);

                $contents[] = [
                    'role' => 'model',
                    'parts' => [[
                        'functionCall' => [
                            'name' => $message['tool_name'],
                            'args' => $arguments,
                        ],
                    ]],
                ];

                $contents[] = [
                    'role' => 'user',
                    'parts' => [[
                        'functionResponse' => [
                            'name' => $message['tool_name'],
                            'response' => $toolPayload ?: ['message' => $message['content']],
                        ],
                    ]],
                ];

                continue;
            }

            $contents[] = [
                'role' => $message['role'] === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => $message['content']]],
            ];
        }

        $declarations = array_map(fn (array $tool): array => [
            'name' => $tool['name'],
            'description' => $tool['description'],
            'parameters' => $this->toGeminiSchema($tool['parameters']),
        ], $tools);

        $response = Http::connectTimeout(5)
            ->timeout(12)
            ->acceptJson()
            ->post(sprintf(
                'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent?key=%s',
                config('services.gemini.model'),
                config('services.gemini.api_key'),
            ), [
                'systemInstruction' => ['parts' => [['text' => self::SYSTEM_INSTRUCTION]]],
                'contents' => $contents,
                'tools' => [['functionDeclarations' => $declarations]],
                'toolConfig' => ['functionCallingConfig' => ['mode' => 'AUTO']],
                'generationConfig' => ['temperature' => 0.2],
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Gemini request failed with status '.$response->status());
        }

        $parts = $response->json('candidates.0.content.parts', []);
        $parts = is_array($parts) ? $parts : [];

        foreach ($parts as $part) {
            if (isset($part['functionCall']['name'])) {
                return LlmResponse::toolCall(
                    $part['functionCall']['name'],
                    $part['functionCall']['args'] ?? [],
                );
            }
        }

        $textParts = array_map(
            fn ($part): mixed => is_array($part) ? ($part['text'] ?? null) : null,
            $parts,
        );
        $text = implode("\n", array_filter($textParts, fn ($text): bool => is_string($text) && $text !== ''));

        if ($text === '') {
            throw new RuntimeException('Gemini returned an empty response.');
        }

        return LlmResponse::text($text);
    }

    /** @param array<string, mixed> $schema
     * @return array<string, mixed>
     */
    private function toGeminiSchema(array $schema): array
    {
        $result = ['type' => strtoupper((string) ($schema['type'] ?? 'object'))];

        foreach (['description', 'required', 'enum'] as $key) {
            if (isset($schema[$key])) {
                $result[$key] = $schema[$key];
            }
        }

        if (isset($schema['properties'])) {
            if (is_object($schema['properties']) || $schema['properties'] === []) {
                $result['properties'] = new \stdClass;
            } else {
                $result['properties'] = [];
                foreach ($schema['properties'] as $name => $property) {
                    if (is_array($property)) {
                        $result['properties'][$name] = $this->toGeminiSchema($property);
                    }
                }
            }
        }

        return $result;
    }
}
