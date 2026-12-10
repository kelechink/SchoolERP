<?php

namespace App\Services\Results;

use App\Models\Section;

/**
 * The report card designer's settings for one section: which blocks show and
 * in what order, which score columns, logo placement, colours, signatures.
 * Stored as JSON on the section; anything missing falls back to the preset.
 */
class ReportDesign
{
    /** Blocks a school can show, move and hide. */
    public const BLOCKS = [
        'info' => 'Student details',
        'scores' => 'Scores or observations',
        'traits' => 'Behaviour and skills',
        'attendance' => 'Attendance',
        'comments' => 'Comments',
        'fees' => 'Outstanding fees',
        'signatures' => 'Signatures',
        'verify' => 'QR verification',
    ];

    /** Optional columns in the scores table (subject, total and grade always show). */
    public const COLUMNS = [
        'components' => 'CA and exam columns',
        'position' => 'Subject position',
        'class_average' => 'Class average',
        'high_low' => 'Highest and lowest',
        'remark' => 'Remark',
    ];

    public const LOGO_POSITIONS = ['left' => 'Left', 'center' => 'Centre, above the name', 'right' => 'Right', 'none' => 'Hide logo'];

    public const PRESETS = [
        'classic' => [
            'label' => 'Classic',
            'description' => 'Bordered tables, logo left, photo right. The familiar Nigerian report sheet.',
            'accent' => '#1f2937', 'logo' => 'left', 'style' => 'classic',
            'blocks' => ['info', 'scores', 'traits', 'verify', 'comments', 'fees', 'signatures'],
            'columns' => ['components', 'position', 'class_average', 'high_low', 'remark'],
        ],
        'modern' => [
            'label' => 'Modern',
            'description' => 'Coloured header band, centred logo, airy tables.',
            'accent' => '#0b6e4f', 'logo' => 'center', 'style' => 'modern',
            'blocks' => ['info', 'attendance', 'scores', 'traits', 'comments', 'signatures', 'verify', 'fees'],
            'columns' => ['components', 'class_average', 'remark'],
        ],
        'compact' => [
            'label' => 'Compact',
            'description' => 'Fits many subjects on one page: smaller type, no behaviour grid.',
            'accent' => '#1e3a8a', 'logo' => 'left', 'style' => 'compact',
            'blocks' => ['info', 'scores', 'comments', 'signatures', 'verify'],
            'columns' => ['components', 'position', 'class_average'],
        ],
        'early_years' => [
            'label' => 'Early years',
            'description' => 'Observations and a friendly layout for nursery and reception.',
            'accent' => '#b45309', 'logo' => 'center', 'style' => 'modern',
            'blocks' => ['info', 'attendance', 'scores', 'traits', 'comments', 'signatures'],
            'columns' => ['remark'],
        ],
    ];

    public function __construct(public array $values) {}

    public static function for(?Section $section): self
    {
        $saved = $section?->report_design ?? [];
        $preset = self::PRESETS[$saved['preset'] ?? ''] ?? self::PRESETS[$section?->report_template] ?? self::PRESETS['classic'];

        return new self(self::normalise($saved + ['preset' => array_search($preset, self::PRESETS, true) ?: 'classic'], $preset));
    }

    /** Fill gaps from the preset and drop anything unknown. */
    public static function normalise(array $input, ?array $preset = null): array
    {
        $preset ??= self::PRESETS[$input['preset'] ?? 'classic'] ?? self::PRESETS['classic'];
        $blocks = array_values(array_intersect($input['blocks'] ?? $preset['blocks'], array_keys(self::BLOCKS)));
        $accent = (string) ($input['accent'] ?? $preset['accent']);

        return [
            'preset' => array_key_exists($input['preset'] ?? '', self::PRESETS) ? $input['preset'] : 'classic',
            'style' => in_array($input['style'] ?? $preset['style'], ['classic', 'modern', 'compact'], true) ? ($input['style'] ?? $preset['style']) : 'classic',
            'title' => trim((string) ($input['title'] ?? '')) ?: 'Report sheet',
            'accent' => preg_match('/^#[0-9a-fA-F]{6}$/', $accent) ? strtolower($accent) : $preset['accent'],
            'logo' => array_key_exists($input['logo'] ?? '', self::LOGO_POSITIONS) ? $input['logo'] : $preset['logo'],
            'photo' => (bool) ($input['photo'] ?? true),
            'year_summary' => (bool) ($input['year_summary'] ?? true), // whole-year table on the session's last term
            'blocks' => $blocks,
            'columns' => array_values(array_intersect($input['columns'] ?? $preset['columns'], array_keys(self::COLUMNS))),
            'signatures' => collect($input['signatures'] ?? [['role' => 'Class teacher'], ['role' => 'Principal']])
                ->map(fn ($s) => ['role' => mb_substr(trim((string) ($s['role'] ?? '')), 0, 40), 'name' => mb_substr(trim((string) ($s['name'] ?? '')), 0, 60), 'image' => $s['image'] ?? null])
                ->filter(fn ($s) => $s['role'] !== '')->take(3)->values()->all(),
            'footer' => mb_substr(trim((string) ($input['footer'] ?? '')), 0, 200),
        ];
    }

    public function shows(string $block): bool
    {
        return in_array($block, $this->values['blocks'], true);
    }

    public function column(string $column): bool
    {
        return in_array($column, $this->values['columns'], true);
    }

    public function __get(string $key): mixed
    {
        return $this->values[$key] ?? null;
    }

    /** A pale tint of the accent for header fills. */
    public function tint(float $amount = 0.88): string
    {
        [$r, $g, $b] = sscanf($this->values['accent'], '#%02x%02x%02x');
        $mix = fn ($c) => (int) round($c + (255 - $c) * $amount);

        return sprintf('#%02x%02x%02x', $mix($r), $mix($g), $mix($b));
    }
}
