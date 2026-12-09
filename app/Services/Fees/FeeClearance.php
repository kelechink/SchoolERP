<?php

namespace App\Services\Fees;

use App\Models\Student;
use App\Support\Tenancy\CurrentSchool;

/**
 * What a parent who still owes fees may see of a published result, per the
 * school's fee_clearance_rule: full (everything, the default), partial
 * (summary only: average and position, no report card) or none.
 */
class FeeClearance
{
    public function __construct(private CurrentSchool $current) {}

    public function resultAccess(Student $student): string
    {
        if (Balance::forStudent($student) <= 0) {
            return 'full';
        }

        $rule = $this->current->get()->setting('fee_clearance_rule');

        return in_array($rule, ['full', 'partial', 'none'], true) ? $rule : 'full';
    }
}
