<!DOCTYPE html><html><head><meta charset="utf-8"><style>
    @page { margin: 20px; } body { font-family: DejaVu Sans, sans-serif; font-size: 10px; }
    .slip { display: inline-block; width: 46%; margin: 0 1.5% 10px; padding: 8px; border: 1px solid #c7d2fe; border-radius: 6px; vertical-align: top; page-break-inside: avoid; }
    .pin { font-size: 18px; font-weight: bold; letter-spacing: 2px; } .muted { color: #555; } .tag { color: #4338ca; font-weight: bold; }
</style></head><body>
@foreach ($students as $s)
    <div class="slip">
        <span class="tag">WEEKLY PRACTICE</span> · <strong>{{ $school->name }}</strong><br>
        {{ $s->fullName() }} ({{ $arm->label() }})<br>
        Admission no.: <strong>{{ $s->admission_no }}</strong><br>
        Practice PIN: <span class="pin">{{ $s->practice_pin }}</span><br>
        <span class="muted">Go to {{ $url }} any time. Keep this card: the same PIN works every week.</span>
    </div>
@endforeach
</body></html>
