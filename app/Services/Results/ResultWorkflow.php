<?php

namespace App\Services\Results;

use App\Events\ResultsPublished;
use App\Models\ClassArm;
use App\Models\ResultPublication;
use App\Models\ResultSummary;
use App\Models\Term;
use App\Models\User;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Support\Str;

/** Draft → approved (principal) → published (a role in the school's result_publishers). */
class ResultWorkflow
{
    public function __construct(private ResultCalculator $calculator, private CurrentSchool $current) {}

    public function approve(User $user, Term $term, ClassArm $arm): ResultPublication
    {
        abort_unless($user->can('results.approve'), 403);

        $publication = ResultPublication::for($term, $arm);
        abort_if($publication->isPublished(), 422, 'Already published.');

        $this->calculator->compute($term, $arm);

        $publication->update(['status' => 'approved', 'approved_by' => $user->id, 'approved_at' => now()]);
        activity()->performedOn($publication)->event('approved')->log('Results approved for '.$arm->label());

        return $publication;
    }

    public function canPublish(User $user): bool
    {
        $publishers = (array) $this->current->get()->setting('result_publishers');

        return $user->can('results.publish') && $user->hasAnyRole($publishers);
    }

    public function publish(User $user, Term $term, ClassArm $arm): ResultPublication
    {
        abort_unless($this->canPublish($user), 403, 'Your role cannot publish results at this school.');

        $publication = ResultPublication::for($term, $arm);
        abort_unless($publication->status === 'approved', 422, 'Results must be approved before they are published.');

        $this->calculator->compute($term, $arm);

        ResultSummary::where(['term_id' => $term->id, 'class_arm_id' => $arm->id])
            ->whereNull('verify_code')
            ->get()
            ->each(fn ($s) => $s->update(['verify_code' => $this->code()]));

        $publication->update(['status' => 'published', 'published_by' => $user->id, 'published_at' => now()]);
        activity()->performedOn($publication)->event('published')->log('Results published for '.$arm->label());

        ResultsPublished::dispatch($publication);

        return $publication;
    }

    /** Send back to draft (before publication only). */
    public function reopen(User $user, Term $term, ClassArm $arm): void
    {
        abort_unless($user->can('results.approve'), 403);
        $publication = ResultPublication::for($term, $arm);
        abort_if($publication->isPublished(), 422, 'Published results stay published; change individual scores with a reason.');

        $publication->update(['status' => 'draft', 'approved_by' => null, 'approved_at' => null]);
    }

    private function code(): string
    {
        do {
            $code = Str::upper(Str::random(10));
        } while (ResultSummary::withoutGlobalScopes()->where('verify_code', $code)->exists());

        return $code;
    }
}
