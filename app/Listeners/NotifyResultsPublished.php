<?php

namespace App\Listeners;

use App\Events\ResultsPublished;
use App\Models\ResultSummary;
use App\Services\Messaging\Messenger;
use App\Services\Messaging\Templates;
use App\Support\Tenancy\CurrentSchool;

/** Tell parents their child's results are ready, with the portal link. */
class NotifyResultsPublished
{
    public function __construct(private Messenger $messenger, private CurrentSchool $current) {}

    public function handle(ResultsPublished $event): void
    {
        $school = $this->current->get();
        if (! $school?->hasModule('communication') || ! $school->hasModule('parent_portal')) {
            return;
        }
        $publication = $event->publication->loadMissing('term');
        $link = route('portal.login');

        ResultSummary::with('student')->where(['term_id' => $publication->term_id, 'class_arm_id' => $publication->class_arm_id])->get()
            ->each(fn ($s) => $this->messenger->toGuardians($s->student, Templates::render('results', [
                'student' => $s->student->first_name, 'term' => $publication->term->name, 'link' => $link, 'school' => $school->name,
            ]), 'results'));
    }
}
