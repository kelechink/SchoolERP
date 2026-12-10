<?php

namespace App\Services\Assistant\Llm;

/**
 * The assistant keeps conversations in the Anthropic message shape. These
 * helpers read that shape (arrays, or SDK objects from a Claude turn) so
 * other providers can translate it.
 */
final class Blocks
{
    /** @return list<array<string, mixed>> */
    public static function of(mixed $content): array
    {
        if (is_string($content)) {
            return [['type' => 'text', 'text' => $content]];
        }

        return array_values(array_map(fn ($b) => [
            'type' => data_get($b, 'type'),
            'text' => data_get($b, 'text'),
            'id' => data_get($b, 'id'),
            'name' => data_get($b, 'name'),
            'input' => (array) (data_get($b, 'input') ?? []),
            'tool_use_id' => data_get($b, 'toolUseID') ?? data_get($b, 'tool_use_id'),
            'content' => data_get($b, 'content'),
            'is_error' => (bool) (data_get($b, 'isError') ?? data_get($b, 'is_error')),
        ], (array) $content));
    }

    /** Tool names by tool_use id across a conversation, for providers that answer tools by name. */
    public static function toolNames(array $messages): array
    {
        $names = [];
        foreach ($messages as $m) {
            foreach (self::of($m['content']) as $b) {
                if ($b['type'] === 'tool_use') {
                    $names[$b['id']] = $b['name'];
                }
            }
        }

        return $names;
    }

    /** A JSON schema trimmed to what every provider accepts. */
    public static function schema(array $schema): ?array
    {
        $props = (array) ($schema['properties'] ?? []);
        if ($props === []) {
            return null;
        }
        $clean = function ($s) use (&$clean) {
            $s = (array) $s;
            unset($s['additionalProperties'], $s['$schema'], $s['default']);
            if (isset($s['properties'])) {
                $s['properties'] = array_map($clean, (array) $s['properties']);
            }
            if (isset($s['items'])) {
                $s['items'] = $clean($s['items']);
            }

            return $s;
        };

        return $clean(['type' => 'object', 'properties' => $props] + (isset($schema['required']) ? ['required' => $schema['required']] : []));
    }
}
