<?php

namespace App\Services\Assistant\Llm;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Google Gemini through the Generative Language REST API. Works on the free
 * tier, but read config('services.gemini') notes: on the free tier Google may
 * use prompts to improve its products, and its terms bar apps for under-18s.
 */
class GeminiModel implements AssistantModel
{
    public function __construct(private array $config) {}

    public function turn(string $system, array $messages, array $tools): ModelTurn
    {
        $names = Blocks::toolNames($messages);
        $contents = [];
        foreach ($messages as $m) {
            $parts = [];
            foreach (Blocks::of($m['content']) as $b) {
                $parts[] = match ($b['type']) {
                    'text' => ['text' => (string) $b['text']],
                    'tool_use' => ['functionCall' => ['name' => $b['name'], 'args' => (object) $b['input']]],
                    'tool_result' => ['functionResponse' => ['name' => $names[$b['tool_use_id']] ?? 'tool', 'response' => ['result' => json_decode((string) $b['content'], true) ?? $b['content']]]],
                    default => null,
                };
            }
            $contents[] = ['role' => $m['role'] === 'assistant' ? 'model' : 'user', 'parts' => array_values(array_filter($parts))];
        }

        $declarations = array_map(fn ($t) => array_filter([
            'name' => $t['name'], 'description' => $t['description'] ?? '', 'parameters' => Blocks::schema((array) ($t['inputSchema'] ?? $t['input_schema'] ?? [])),
        ]), $tools);

        $data = $this->call([
            'systemInstruction' => ['parts' => [['text' => str_replace("\n\n---\n\n", "\n\n", $system)]]],
            'contents' => $contents,
            'tools' => $declarations ? [['functionDeclarations' => $declarations]] : null,
        ]);

        $text = '';
        $uses = [];
        $content = [];
        foreach ($data['candidates'][0]['content']['parts'] ?? [] as $part) {
            if (isset($part['text']) && ! ($part['thought'] ?? false)) {
                $text .= $part['text'];
            } elseif (isset($part['functionCall'])) {
                $use = ['id' => $part['functionCall']['id'] ?? 'g_'.Str::random(12), 'name' => $part['functionCall']['name'], 'input' => (array) ($part['functionCall']['args'] ?? [])];
                $uses[] = $use;
                $content[] = ['type' => 'tool_use'] + $use;
            }
        }
        if (trim($text) !== '') {
            array_unshift($content, ['type' => 'text', 'text' => trim($text)]);
        }
        $finish = $data['candidates'][0]['finishReason'] ?? 'STOP';

        return new ModelTurn(
            stopReason: $uses ? 'tool_use' : (in_array($finish, ['SAFETY', 'PROHIBITED_CONTENT', 'BLOCKLIST', 'SPII'], true) ? 'refusal' : 'end_turn'),
            text: trim($text), toolUses: $uses, content: $content ?: [['type' => 'text', 'text' => '']],
            model: $this->name(),
            usage: ['input' => $data['usageMetadata']['promptTokenCount'] ?? 0, 'output' => $data['usageMetadata']['candidatesTokenCount'] ?? 0],
        );
    }

    public function write(string $instructions, string $material): ?string
    {
        return $this->text($this->call([
            'systemInstruction' => ['parts' => [['text' => $instructions]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => $material]]]],
        ]));
    }

    /** Grounded in Google Search, which Gemini runs itself. */
    public function research(string $instructions, string $material, int $searches = 5): ?string
    {
        return $this->text($this->call([
            'systemInstruction' => ['parts' => [['text' => $instructions]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => $material]]]],
            'tools' => [['google_search' => (object) []]],
        ]));
    }

    public function name(): string
    {
        return $this->config['model'];
    }

    private function text(array $data): ?string
    {
        $finish = $data['candidates'][0]['finishReason'] ?? null;
        $text = collect($data['candidates'][0]['content']['parts'] ?? [])->reject(fn ($p) => $p['thought'] ?? false)->pluck('text')->filter()->implode('');

        return $finish === 'STOP' || $finish === 'MAX_TOKENS' ? (trim($text) ?: null) : null;
    }

    private function call(array $body): array
    {
        $body['generationConfig'] = ['maxOutputTokens' => 8192];
        // Child-facing and school content: block harmful material at the stricter threshold.
        $body['safetySettings'] = array_map(fn ($c) => ['category' => $c, 'threshold' => 'BLOCK_LOW_AND_ABOVE'],
            ['HARM_CATEGORY_HARASSMENT', 'HARM_CATEGORY_HATE_SPEECH', 'HARM_CATEGORY_SEXUALLY_EXPLICIT', 'HARM_CATEGORY_DANGEROUS_CONTENT']);

        try {
            $response = Http::withHeaders(['x-goog-api-key' => $this->config['key']])
                ->timeout((int) ($this->config['timeout'] ?? 60))
                ->post(rtrim($this->config['base_url'], '/').'/models/'.$this->config['model'].':generateContent', array_filter($body, fn ($v) => $v !== null));
        } catch (ConnectionException $e) {
            throw new ModelUnavailable('Gemini: '.$e->getMessage());
        }

        return self::checked($response, 'Gemini');
    }

    public static function checked(Response $response, string $who): array
    {
        if ($response->status() === 429) {
            throw new ModelUnavailable("{$who}: rate limited", (int) ($response->header('Retry-After') ?: 60));
        }
        if ($response->failed()) {
            throw new ModelUnavailable("{$who}: HTTP {$response->status()} ".Str::limit((string) $response->body(), 200), $response->serverError() ? 30 : 300);
        }

        return (array) $response->json();
    }
}
