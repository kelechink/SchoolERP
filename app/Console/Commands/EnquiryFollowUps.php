<?php

namespace App\Console\Commands;

use App\Models\School;
use App\Services\Admissions\EnquiryDesk;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\URL;

class EnquiryFollowUps extends Command
{
    protected $signature = 'figureedu:enquiry-follow-ups {--school= : Only this school (slug)}';

    protected $description = 'Send the follow-up messages that are due to prospective parents';

    public function handle(CurrentSchool $current): int
    {
        $schools = School::where('status', School::STATUS_ACTIVE)->when($this->option('school'), fn ($q, $slug) => $q->where('slug', $slug))->get();
        foreach ($schools as $school) {
            if (! $school->hasModule('enquiries')) {
                continue;
            }
            $sent = $current->run($school, function () use ($school) {
                URL::forceRootUrl((parse_url(config('app.url'), PHP_URL_SCHEME) ?: 'https').'://'.$school->platformHost());
                try {
                    return app(EnquiryDesk::class)->sendDue();
                } finally {
                    URL::forceRootUrl(null);
                }
            });
            $this->line("{$school->name}: {$sent} follow-up(s) sent");
        }

        return self::SUCCESS;
    }
}
