<!DOCTYPE html><html><head><meta charset="utf-8"><style>
    @page { margin: 20px; } body { font-family: DejaVu Sans, sans-serif; font-size: 10px; }
    .slip { display: inline-block; width: 46%; margin: 0 1.5% 10px; padding: 8px; border: 1px dashed #777; vertical-align: top; page-break-inside: avoid; }
    .pin { font-size: 18px; font-weight: bold; letter-spacing: 2px; } .muted { color: #555; }
</style></head><body>
@foreach ($attempts as $a)
    <div class="slip">
        <strong>{{ $school->name }}</strong> · {{ $test->subject->name }} CBT<br>
        {{ $a->student->fullName() }} ({{ $a->student->currentEnrollment?->classArm?->label() }})<br>
        Admission no.: <strong>{{ $a->student->admission_no }}</strong><br>
        PIN: <span class="pin">{{ $a->pin }}</span><br>
        <span class="muted">Go to {{ $url }} · {{ $test->opens_at->timezone(config('figureedu.timezone'))->format('D j M, g:ia') }} · {{ $test->duration_minutes }} min</span>
    </div>
@endforeach
</body></html>
