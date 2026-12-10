<?php

namespace App\Services\Assistant\Llm;

/** What one model call returned, independent of the SDK's classes. */
final class ModelTurn
{
    /**
     * @param  list<array{id: string, name: string, input: array<string, mixed>}>  $toolUses
     * @param  array<int, mixed>  $content  the assistant content to send back unchanged
     */
    public function __construct(
        public string $stopReason,
        public string $text,
        public array $toolUses,
        public array $content,
        public string $model,
        public array $usage = [],
    ) {}

    public function wantsTools(): bool
    {
        return $this->stopReason === 'tool_use' && $this->toolUses !== [];
    }
}
