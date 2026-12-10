<?php

namespace App\Services\Assistant\Llm;

use Anthropic\Beta\Messages\BetaMessage;
use Anthropic\Client;

/**
 * The Claude API through the official Anthropic PHP SDK. Adaptive thinking
 * is on by default for this model; effort is set from config (low suits
 * short parent answers). Server-side fallback is enabled so a policy
 * decline is retried on the default fallback model instead of failing.
 */
class ClaudeModel implements AssistantModel
{
    private ?Client $client = null;

    public function __construct(private array $config) {}

    private function client(): Client
    {
        return $this->client ??= new Client(
            apiKey: $this->config['key'],
            requestOptions: ['timeout' => (float) ($this->config['timeout'] ?? 60)],
        );
    }

    private function create(array $system, array $messages, array $tools = [], ?string $effort = null): BetaMessage
    {
        $args = [
            'maxTokens' => (int) ($this->config['max_tokens'] ?? 16000),
            'messages' => $messages,
            'model' => $this->config['model'],
            'system' => $system,
            'tools' => $tools ?: null,
            'outputConfig' => ['effort' => $effort ?? $this->config['effort'] ?? 'low'],
        ];
        // Short tutoring answers need no thinking: it saves output tokens (Haiku accepts this at effort high or below).
        if (($this->config['thinking'] ?? null) === 'disabled') {
            $args['thinking'] = ['type' => 'disabled'];
        }
        // Server-side refusal fallback: Opus and Fable have one; Haiku does not, so it is not asked for.
        if (preg_match('/^claude-(opus|fable)-/', (string) $this->config['model'])) {
            $args['fallbacks'] = 'default';
            $args['betas'] = ['server-side-fallback-2026-07-01'];
        }

        return $this->client()->beta->messages->create(...$args);
    }

    public function turn(string $system, array $messages, array $tools): ModelTurn
    {
        // The rules come first and are cached; the per-conversation facts follow.
        [$stable, $volatile] = array_pad(explode("\n\n---\n\n", $system, 2), 2, '');
        $blocks = [['type' => 'text', 'text' => $stable, 'cacheControl' => ['type' => 'ephemeral']]];
        if ($volatile !== '') {
            $blocks[] = ['type' => 'text', 'text' => $volatile];
        }

        $response = $this->create($blocks, $messages, $tools);

        $text = '';
        $uses = [];
        foreach ($response->content as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            } elseif ($block->type === 'tool_use') {
                $uses[] = ['id' => $block->id, 'name' => $block->name, 'input' => (array) $block->input];
            }
        }

        return new ModelTurn(
            stopReason: (string) $response->stopReason,
            text: trim($text),
            toolUses: $uses,
            content: $response->content,
            model: $response->model,
            usage: ['input' => $response->usage->inputTokens, 'output' => $response->usage->outputTokens],
        );
    }

    public function write(string $instructions, string $material): ?string
    {
        $response = $this->create(
            [['type' => 'text', 'text' => $instructions]],
            [['role' => 'user', 'content' => $material]],
        );
        if ($response->stopReason === 'refusal') {
            return null;
        }
        $text = '';
        foreach ($response->content as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            }
        }

        return trim($text) ?: null;
    }

    public function research(string $instructions, string $material, int $searches = 5): ?string
    {
        $messages = [['role' => 'user', 'content' => $material]];
        $tools = [['type' => 'web_search_20260318', 'name' => 'web_search', 'maxUses' => $searches]];

        // Web search runs on Anthropic's side; a long search can pause the
        // turn, and sending the partial answer back lets it carry on.
        for ($i = 0; $i < 4; $i++) {
            $response = $this->create([['type' => 'text', 'text' => $instructions]], $messages, $tools, 'medium');
            if ($response->stopReason !== 'pause_turn') {
                break;
            }
            $messages[] = ['role' => 'assistant', 'content' => $response->content];
        }
        if ($response->stopReason === 'refusal') {
            return null;
        }
        $text = '';
        foreach ($response->content as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            }
        }

        return trim($text) ?: null;
    }

    public function name(): string
    {
        return $this->config['model'];
    }
}
