<?php

namespace App\Events;

use App\Models\ResultPublication;
use Illuminate\Foundation\Events\Dispatchable;

class ResultsPublished
{
    use Dispatchable;

    public function __construct(public ResultPublication $publication) {}
}
