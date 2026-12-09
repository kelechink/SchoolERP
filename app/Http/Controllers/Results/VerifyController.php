<?php

namespace App\Http\Controllers\Results;

use App\Http\Controllers\Controller;
use App\Models\ResultPublication;
use App\Models\ResultSummary;
use Illuminate\Http\Response;

/** Public page the report card QR code opens: confirms the result is genuine. */
class VerifyController extends Controller
{
    public function __invoke(string $code): Response
    {
        $summary = ResultSummary::with(['student', 'term.academicSession', 'classArm.schoolClass'])
            ->where('verify_code', strtoupper($code))->first();

        $valid = $summary && ResultPublication::isLocked($summary->term_id, $summary->class_arm_id);

        return response()->view('results.verify', ['summary' => $valid ? $summary : null], $valid ? 200 : 404);
    }
}
