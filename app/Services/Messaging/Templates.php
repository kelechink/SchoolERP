<?php

namespace App\Services\Messaging;

use App\Models\MessageTemplate;

/** Message wording: school's own version if set, else the default in config/figureedu.php. */
class Templates
{
    public static function body(string $key): string
    {
        return MessageTemplate::where('key', $key)->value('body') ?? (string) config('figureedu.message_templates.'.$key.'.body', '');
    }

    public static function render(string $key, array $vars): string
    {
        $body = self::body($key);
        foreach ($vars as $name => $value) {
            $body = str_replace('{'.$name.'}', (string) $value, $body);
        }

        return trim(preg_replace('/\{[a-z_]+\}/', '', $body));
    }
}
