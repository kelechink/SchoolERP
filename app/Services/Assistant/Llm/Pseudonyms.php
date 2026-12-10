<?php

namespace App\Services\Assistant\Llm;

/**
 * Children's names never leave FigureEdu: each is swapped for "Pupil 1",
 * "Pupil 2"… before material goes to an AI provider, and swapped back in
 * the answer. Free AI tiers may keep and read what is sent.
 */
final class Pseudonyms
{
    /** @var array<int, string> number => real name */
    private array $names = [];

    public function for(string $name): string
    {
        $n = array_search($name, $this->names, true);
        if ($n === false) {
            $n = count($this->names) + 1;
            $this->names[$n] = $name;
        }

        return 'Pupil '.$n;
    }

    public function restore(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        return preg_replace_callback('/\bPupil (\d+)\b/', fn ($m) => $this->names[(int) $m[1]] ?? $m[0], $text);
    }

    public const INSTRUCTION = 'Each child is called by a placeholder such as "Pupil 3". Use the placeholder exactly as the child\'s name.';
}
