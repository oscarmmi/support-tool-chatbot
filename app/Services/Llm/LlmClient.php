<?php

namespace App\Services\Llm;

interface LlmClient
{
    /**
     * @param  array<int, array{role: string, content: string, id?: int, tool_name?: ?string, tool_payload?: ?array<string, mixed>}>  $messages
     * @param  array<int, array{name: string, description: string, parameters: array<string, mixed>}>  $tools
     */
    public function generate(array $messages, array $tools): LlmResponse;
}
