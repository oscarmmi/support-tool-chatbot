<?php

namespace App\Services\Llm;

class LlmResponse
{
    /** @param array<string, mixed>|null $toolArguments */
    public function __construct(
        public readonly ?string $text = null,
        public readonly ?string $toolName = null,
        public readonly ?array $toolArguments = null,
    ) {}

    public static function text(string $text): self
    {
        return new self(text: $text);
    }

    /** @param array<string, mixed> $arguments */
    public static function toolCall(string $name, array $arguments): self
    {
        return new self(toolName: $name, toolArguments: $arguments);
    }

    public function requestsTool(): bool
    {
        return $this->toolName !== null;
    }
}
