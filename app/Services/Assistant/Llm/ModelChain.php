<?php

namespace App\Services\Assistant\Llm;

/**
 * Builds the provider chain from config. Each provider carries what its
 * terms say about data use and children, so student-facing features can
 * refuse providers that may not be used for them.
 */
class ModelChain
{
    /** @return array<string, array{configured: bool, trains_on_inputs: bool, allows_minors: bool, model: string, label: string}> */
    public static function providers(): array
    {
        return [
            'claude' => ['label' => 'Claude (Anthropic)', 'configured' => (bool) config('services.anthropic.key'), 'model' => (string) config('services.anthropic.model'),
                'trains_on_inputs' => false, 'allows_minors' => (bool) config('services.anthropic.allows_minors')],
            'gemini' => ['label' => 'Gemini (Google)', 'configured' => (bool) config('services.gemini.key'), 'model' => (string) config('services.gemini.model'),
                'trains_on_inputs' => (bool) config('services.gemini.free_tier'), 'allows_minors' => false],
            'grok' => ['label' => 'Grok (xAI)', 'configured' => (bool) config('services.grok.key'), 'model' => (string) config('services.grok.model'),
                'trains_on_inputs' => (bool) config('services.grok.data_sharing'), 'allows_minors' => (bool) config('services.grok.allows_minors')],
            'groq' => ['label' => 'Groq', 'configured' => (bool) config('services.groq.key'), 'model' => (string) config('services.groq.model'),
                'trains_on_inputs' => false, 'allows_minors' => (bool) config('services.groq.allows_minors')],
            'mistral' => ['label' => 'Mistral', 'configured' => (bool) config('services.mistral.key'), 'model' => (string) config('services.mistral.model'),
                'trains_on_inputs' => ! config('services.mistral.training_opt_out'), 'allows_minors' => false],
        ];
    }

    /** Staff and parent features: every configured provider in the preferred order, then offline. */
    public static function general(): AssistantModel
    {
        return self::build(fn () => true);
    }

    /**
     * Parent chat: it handles real names, balances and messages, so only
     * providers that do not train on inputs (e.g. Groq, paid Gemini, Claude).
     */
    public static function private(): AssistantModel
    {
        return self::build(fn ($p) => ! $p['trains_on_inputs']);
    }

    /**
     * Student-facing chat: only providers whose terms allow use by children
     * and that do not keep conversations for training. No offline stand-in:
     * if none qualifies the feature stays off.
     */
    public static function forStudents(): ?AssistantModel
    {
        $chain = self::build(fn ($p) => $p['allows_minors'] && ! $p['trains_on_inputs'], false, students: true);

        return $chain->providers() === [] ? null : $chain;
    }

    private static function build(callable $allowed, bool $withOffline = true, bool $students = false): FallbackModel
    {
        $providers = self::providers();
        $models = [];
        foreach ((array) config('services.ai.order') as $key) {
            $p = $providers[$key] ?? null;
            if ($p && $p['configured'] && $allowed($p)) {
                $models[$key] = self::make($key, $students);
            }
        }
        if ($withOffline) {
            $models['offline'] = new OfflineModel;
        }

        return new FallbackModel($models);
    }

    public static function make(string $key, bool $students = false): AssistantModel
    {
        return match ($key) {
            // Children get the low-cost model; staff features use the configured one.
            'claude' => new ClaudeModel($students ? ['model' => config('services.anthropic.study_model'), 'max_tokens' => 1024, 'thinking' => 'disabled', 'effort' => 'low'] + config('services.anthropic') : config('services.anthropic')),
            'gemini' => new GeminiModel(config('services.gemini')),
            'grok' => new OpenAiCompatibleModel(config('services.grok'), 'Grok'),
            'groq' => new OpenAiCompatibleModel(config('services.groq'), 'Groq'),
            'mistral' => new OpenAiCompatibleModel(config('services.mistral'), 'Mistral'),
        };
    }
}
