<?php

namespace App\Support;

use App\Models\School;
use App\Support\Tenancy\CurrentSchool;

/**
 * The behaviour and skills a school rates on report cards: two groups with
 * their own headings and items, and the 1–5 scale wording. Each school can
 * change them under Setup; FigureEdu's list is the default.
 */
class SchoolTraits
{
    public const DOMAINS = ['affective' => 'Affective traits', 'psychomotor' => 'Psychomotor skills'];

    private static function school(?School $school): ?School
    {
        return $school ?? app(CurrentSchool::class)->get();
    }

    /** @return array<string, list<string>> domain => items */
    public static function lists(?School $school = null): array
    {
        $saved = (array) (self::school($school)?->setting('traits') ?? []);

        return collect(self::DOMAINS)->mapWithKeys(fn ($h, $d) => [$d => array_values($saved[$d] ?? config('figureedu.traits.'.$d, []))])->all();
    }

    /** @return array<string, string> domain => heading */
    public static function headings(?School $school = null): array
    {
        $saved = (array) (self::school($school)?->setting('trait_headings') ?? []);

        return collect(self::DOMAINS)->mapWithKeys(fn ($h, $d) => [$d => $saved[$d] ?? $h])->all();
    }

    /** @return array<int, string> 5 => Excellent … 1 => Poor */
    public static function scale(?School $school = null): array
    {
        $saved = (array) (self::school($school)?->setting('trait_scale') ?? []);

        return collect(config('figureedu.trait_scale'))->mapWithKeys(fn ($label, $n) => [$n => $saved[$n] ?? $label])->all();
    }
}
