<?php

namespace App\Jobs;

use App\Models\AiConversation;
use App\Models\School;
use App\Services\Assistant\SchoolAssistant;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\URL;

/** Answers one inbound WhatsApp message on the queue, as the school. */
class HandleAssistantMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1; // a retry could reply twice; failures hand over to staff instead

    public function __construct(public int $schoolId, public string $phone, public string $text) {}

    public function handle(CurrentSchool $current): void
    {
        $school = School::findOrFail($this->schoolId);
        $current->run($school, function () use ($school) {
            // Pay links in replies must point at the school's own host.
            URL::forceRootUrl((parse_url(config('app.url'), PHP_URL_SCHEME) ?: 'https').'://'.$school->platformHost());
            try {
                app(SchoolAssistant::class)->handle(AiConversation::forPhone($this->phone, 'whatsapp'), $this->text, 'whatsapp');
            } finally {
                URL::forceRootUrl(null);
            }
        });
    }
}
