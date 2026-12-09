<?php

namespace App\Services\Messaging\Channels;

interface MessageChannel
{
    /** Send and return the provider's message id. Throws on failure. */
    public function send(string $to, string $body): string;
}
