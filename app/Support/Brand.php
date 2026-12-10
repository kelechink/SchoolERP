<?php

namespace App\Support;

/**
 * Turns a school's brand colour into the shade scale the interface uses.
 * Buttons, links and highlights are styled "indigo" in the views; that
 * palette reads these CSS variables, so every school sees its own colour.
 */
class Brand
{
    public const SHADES = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950];

    /** Where the brand colour itself sits; lighter shades mix in white, darker in black. */
    private const MIX = [50 => 0.95, 100 => 0.88, 200 => 0.76, 300 => 0.58, 400 => 0.32, 500 => 0.12, 600 => 0.0, 700 => -0.18, 800 => -0.34, 900 => -0.48, 950 => -0.64];

    public const NAV_POSITIONS = ['left' => 'Down the left side', 'right' => 'Down the right side', 'top' => 'Across the top'];

    /** @return array<int, string> shade => "r g b" */
    public static function palette(string $hex): array
    {
        [$r, $g, $b] = self::rgb($hex);
        // White text sits on shades 600–900, so a pale brand colour (yellow,
        // sky blue) is deepened until white on it is readable.
        while (0.299 * $r + 0.587 * $g + 0.114 * $b > 120) {
            [$r, $g, $b] = [$r * 0.9, $g * 0.9, $b * 0.9];
        }
        $out = [];
        foreach (self::MIX as $shade => $t) {
            $target = $t >= 0 ? 255 : 0;
            $f = abs($t);
            $out[$shade] = implode(' ', array_map(fn ($c) => (int) round($c + ($target - $c) * $f), [$r, $g, $b]));
        }

        return $out;
    }

    /** CSS custom properties for the palette, for a <style> block. */
    public static function css(?string $primary, ?string $secondary = null): string
    {
        $primary = self::valid($primary) ? $primary : '#4f46e5';
        $vars = collect(self::palette($primary))->map(fn ($rgb, $shade) => "--brand-{$shade}: {$rgb};")->implode(' ');
        $vars .= ' --brand: '.$primary.'; --brand-accent: '.(self::valid($secondary) ? $secondary : $primary).';';
        $vars .= ' --brand-contrast: '.(self::isDark($primary) ? '#ffffff' : '#111827').';';

        return 'html:root { '.$vars.' }';
    }

    public static function isDark(string $hex): bool
    {
        [$r, $g, $b] = self::rgb($hex);

        return (0.299 * $r + 0.587 * $g + 0.114 * $b) < 160;
    }

    private static function valid(?string $hex): bool
    {
        return is_string($hex) && preg_match('/^#[0-9a-fA-F]{6}$/', $hex) === 1;
    }

    /** @return array{int, int, int} */
    private static function rgb(string $hex): array
    {
        return [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))];
    }
}
