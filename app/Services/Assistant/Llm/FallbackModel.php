<?php

namespace App\Services\Assistant\Llm;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Tries each provider in order. A provider that is rate-limited or down is
 * skipped for a while (free tiers run out of requests per minute and per day),
 * and the next one answers. The last link is normally the offline model.
 */
class FallbackModel implements AssistantModel
{
    private ?string $lastName = null;

    /** @param  array<string, AssistantModel>  $models  keyed by provider name */
    public function __construct(private array $models) {}

    public function turn(string $system, array $messages, array $tools): ModelTurn
    {
        return $this->first(fn (AssistantModel $m) => $m->turn($system, $messages, $tools), fn ($turn) => $turn->stopReason !== 'refusal');
    }

    public function write(string $instructions, string $material): ?string
    {
        return $this->first(fn (AssistantModel $m) => $m->write($instructions, $material), fn ($text) => $text !== null, null);
    }

    public function research(string $instructions, string $material, int $searches = 5): ?string
    {
        return $this->first(fn (AssistantModel $m) => $m->research($instructions, $material, $searches), fn ($text) => $text !== null, null);
    }

    /** The provider that answered last, or the first in line. */
    public function name(): string
    {
        return $this->lastName ?? (array_values($this->models)[0] ?? null)?->name() ?? 'offline';
    }

    /** @return list<string> */
    public function providers(): array
    {
        return array_keys($this->models);
    }

    public static function coolingDown(string $provider): bool
    {
        return Cache::has('ai-cooldown:'.$provider);
    }

    private function first(callable $call, callable $good, mixed $fallback = 'throw'): mixed
    {
        $last = null;
        $answer = null;
        foreach ($this->models as $provider => $model) {
            $isLast = $provider === array_key_last($this->models);
            if (! $isLast && self::coolingDown($provider)) {
                continue;
            }
            try {
                $answer = $call($model);
                $this->lastName = $model->name();
                if ($good($answer) || $isLast) {
                    return $answer;
                }
            } catch (Throwable $e) {
                $last = $e;
                Cache::put('ai-cooldown:'.$provider, true, $e instanceof ModelUnavailable ? $e->retryAfter : 60);
                Log::warning("AI provider {$provider} unavailable, trying the next one", ['error' => $e->getMessage()]);
            }
        }
        if ($answer !== null) {
            return $answer;
        }
        if ($fallback === 'throw') {
            throw $last ?? new ModelUnavailable('No AI provider is configured.');
        }

        return $fallback;
    }
}
