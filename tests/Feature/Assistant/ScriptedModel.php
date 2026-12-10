<?php

namespace Tests\Feature\Assistant;

use App\Services\Assistant\Llm\AssistantModel;
use App\Services\Assistant\Llm\ModelTurn;

/** A stand-in for Claude that plays back scripted turns and records what it was sent. */
class ScriptedModel implements AssistantModel
{
    /** @var list<array{system: string, messages: array, tools: array}> */
    public array $calls = [];

    /** @param list<ModelTurn|callable> $turns a callable receives ($messages) and returns a ModelTurn */
    public function __construct(private array $turns) {}

    public static function tool(string $name, array $input, string $id = 'toolu_1'): ModelTurn
    {
        $use = ['id' => $id, 'name' => $name, 'input' => $input];

        return new ModelTurn('tool_use', '', [$use], [['type' => 'tool_use'] + $use], 'scripted');
    }

    public static function say(string $text): ModelTurn
    {
        return new ModelTurn('end_turn', $text, [], [['type' => 'text', 'text' => $text]], 'scripted');
    }

    public function turn(string $system, array $messages, array $tools): ModelTurn
    {
        $this->calls[] = compact('system', 'messages', 'tools');
        $next = array_shift($this->turns) ?? self::say('(no more turns)');

        return is_callable($next) ? $next($messages) : $next;
    }

    public function write(string $instructions, string $material): ?string
    {
        return null;
    }

    public function research(string $instructions, string $material, int $searches = 5): ?string
    {
        return null;
    }

    public function name(): string
    {
        return 'scripted';
    }

    /** The tool results sent back after the last tool call, decoded. */
    public function lastToolResults(): array
    {
        $messages = end($this->calls)['messages'] ?? [];
        $last = end($messages);

        return array_map(fn ($b) => ['content' => json_decode($b['content'], true), 'isError' => $b['isError']], is_array($last['content']) ? $last['content'] : []);
    }
}
