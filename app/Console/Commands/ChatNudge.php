<?php

namespace App\Console\Commands;

use App\Models\School;
use App\Services\Messaging\ParentChat;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\URL;

class ChatNudge extends Command
{
    protected $signature = 'figureedu:chat-nudge {--school= : Only this school (slug)}';

    protected $description = 'Remind parents by WhatsApp about private school messages they have not read';

    public function handle(CurrentSchool $current): int
    {
        $schools = School::where('status', School::STATUS_ACTIVE)->when($this->option('school'), fn ($q, $slug) => $q->where('slug', $slug))->get();
        foreach ($schools as $school) {
            if (! $school->hasModule('communication')) {
                continue;
            }
            $sent = $current->run($school, function () use ($school) {
                URL::forceRootUrl((parse_url(config('app.url'), PHP_URL_SCHEME) ?: 'https').'://'.$school->platformHost());
                try {
                    return app(ParentChat::class)->nudgeUnread();
                } finally {
                    URL::forceRootUrl(null);
                }
            });
            $this->line("{$school->name}: {$sent} reminder(s) sent");
        }

        return self::SUCCESS;
    }
}
