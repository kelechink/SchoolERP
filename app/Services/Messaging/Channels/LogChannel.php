<?php

namespace App\Services\Messaging\Channels;

use Illuminate\Support\Str;

/** Development and tests: writes the message to the log instead of sending it. */
class LogChannel implements MessageChannel
{
    public function __construct(private string $name = 'log') {}

    public function send(string $to, string $body): string
    {
        logger()->info("[{$this->name}] to {$to}: {$body}");

        return $this->name.'-'.Str::ulid();
    }
}
