<?php

namespace App\Services\Assistant\Llm;

/**
 * The language model behind the school assistant. ClaudeModel calls the
 * Claude API; OfflineModel answers the common questions with simple rules
 * when no API key is set, so the product still works (and demos) offline.
 */
interface AssistantModel
{
    /**
     * One model turn. $messages use the Anthropic SDK's message shape
     * (camelCase keys); pass ModelTurn::$content back as the assistant turn.
     *
     * @param  list<array<string, mixed>>  $messages
     * @param  list<array<string, mixed>>  $tools
     */
    public function turn(string $system, array $messages, array $tools): ModelTurn;

    /** A short plain-text write-up (morning summary, support first reply); null if unavailable. */
    public function write(string $instructions, string $material): ?string;

    public function name(): string;
}
