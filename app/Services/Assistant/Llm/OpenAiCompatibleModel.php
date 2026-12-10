<?php

namespace App\Services\Assistant\Llm;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Any chat-completions API in the OpenAI format. xAI's Grok uses it
 * (https://api.x.ai/v1); so do several other hosts with free tiers.
 */
class OpenAiCompatibleModel implements AssistantModel
{
    public function __construct(private array $config, private string $label = 'Grok') {}

    public function turn(string $system, array $messages, array $tools): ModelTurn
    {
        $out = [['role' => 'system', 'content' => str_replace("\n\n---\n\n", "\n\n", $system)]];
        foreach ($messages as $m) {
            $blocks = Blocks::of($m['content']);
            if ($m['role'] === 'assistant') {
                $calls = collect($blocks)->where('type', 'tool_use')->map(fn ($b) => ['id' => $b['id'], 'type' => 'function', 'function' => ['name' => $b['name'], 'arguments' => json_encode((object) $b['input'])]])->values()->all();
                $out[] = array_filter(['role' => 'assistant', 'content' => collect($blocks)->where('type', 'text')->pluck('text')->implode("\n") ?: null, 'tool_calls' => $calls ?: null], fn ($v) => $v !== null);

                continue;
            }
            foreach ($blocks as $b) {
                $out[] = $b['type'] === 'tool_result'
                    ? ['role' => 'tool', 'tool_call_id' => $b['tool_use_id'], 'content' => (string) $b['content']]
                    : ['role' => 'user', 'content' => (string) $b['text']];
            }
        }

        $functions = array_map(fn ($t) => ['type' => 'function', 'function' => array_filter([
            'name' => $t['name'], 'description' => $t['description'] ?? '',
            'parameters' => Blocks::schema((array) ($t['inputSchema'] ?? $t['input_schema'] ?? [])) ?? ['type' => 'object', 'properties' => (object) []],
        ])], $tools);

        $data = $this->call(['messages' => $out] + ($functions ? ['tools' => $functions] : []));
        $message = $data['choices'][0]['message'] ?? [];
        $uses = array_map(fn ($c) => ['id' => $c['id'], 'name' => $c['function']['name'], 'input' => (array) (json_decode($c['function']['arguments'] ?? '{}', true) ?? [])], $message['tool_calls'] ?? []);
        $text = trim((string) ($message['content'] ?? ''));
        $content = array_merge($text !== '' ? [['type' => 'text', 'text' => $text]] : [], array_map(fn ($u) => ['type' => 'tool_use'] + $u, $uses));
        $finish = $data['choices'][0]['finish_reason'] ?? 'stop';

        return new ModelTurn(
            stopReason: $uses ? 'tool_use' : ($finish === 'content_filter' ? 'refusal' : 'end_turn'),
            text: $text, toolUses: $uses, content: $content ?: [['type' => 'text', 'text' => '']], model: $this->name(),
            usage: ['input' => $data['usage']['prompt_tokens'] ?? 0, 'output' => $data['usage']['completion_tokens'] ?? 0],
        );
    }

    public function write(string $instructions, string $material): ?string
    {
        $data = $this->call(['messages' => [['role' => 'system', 'content' => $instructions], ['role' => 'user', 'content' => $material]]]);
        if (($data['choices'][0]['finish_reason'] ?? null) === 'content_filter') {
            return null;
        }

        return trim((string) ($data['choices'][0]['message']['content'] ?? '')) ?: null;
    }

    /** No portable web search in this API format; writes from the model's own knowledge. */
    public function research(string $instructions, string $material, int $searches = 5): ?string
    {
        return $this->write($instructions, $material);
    }

    public function name(): string
    {
        return $this->config['model'];
    }

    private function call(array $body): array
    {
        try {
            $response = Http::withToken($this->config['key'])->timeout((int) ($this->config['timeout'] ?? 60))
                ->post(rtrim($this->config['base_url'], '/').'/chat/completions', ['model' => $this->config['model'], 'max_tokens' => 8192] + $body);
        } catch (ConnectionException $e) {
            throw new ModelUnavailable($this->label.': '.$e->getMessage());
        }

        return GeminiModel::checked($response, $this->label);
    }
}
