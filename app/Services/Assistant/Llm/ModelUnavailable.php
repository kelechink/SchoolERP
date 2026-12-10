<?php

namespace App\Services\Assistant\Llm;

use RuntimeException;

/** A provider could not answer (rate limit, outage, timeout, bad key). The chain moves on. */
class ModelUnavailable extends RuntimeException
{
    public function __construct(string $message, public int $retryAfter = 30)
    {
        parent::__construct($message);
    }
}
