<?php

namespace App\Services\Results;

/**
 * Rule-based starting points for principal and class-teacher comments, by
 * average. Staff always edit before saving; AI drafts come in a later milestone.
 */
class CommentSuggester
{
    private const BANDS = [
        [75, 'An excellent result. {name} has worked very hard this term; keep it up.', 'Outstanding performance. Well done.'],
        [65, 'A very good result. {name} is capable of even more with steady effort.', 'Very good result. Keep improving.'],
        [55, 'A good result. {name} should keep working on weaker subjects.', 'Good result. More effort will bring better grades.'],
        [45, 'A fair result. {name} needs to read more and ask questions in class.', 'Fair result. Needs to sit up.'],
        [0, '{name} needs serious improvement and closer support at home and in school.', 'Poor result. Needs to work much harder next term.'],
    ];

    public function classTeacher(string $firstName, float $average): string
    {
        foreach (self::BANDS as [$min, $comment]) {
            if ($average >= $min) {
                return str_replace('{name}', $firstName, $comment);
            }
        }

        return '';
    }

    public function principal(float $average): string
    {
        foreach (self::BANDS as [$min, , $comment]) {
            if ($average >= $min) {
                return $comment;
            }
        }

        return '';
    }
}
