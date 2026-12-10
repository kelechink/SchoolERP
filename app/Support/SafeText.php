<?php

namespace App\Support;

/** AI replies as HTML: everything escaped, then only **bold** and line breaks restored. */
final class SafeText
{
    public static function render(string $text): string
    {
        $html = e($text);
        $html = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $html);

        return nl2br($html, false);
    }
}
