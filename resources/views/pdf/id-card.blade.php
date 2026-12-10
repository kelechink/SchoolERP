<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    @page { margin: 0; }
    body { margin: 0; font-family: DejaVu Sans, sans-serif; font-size: 7pt; color: #111; }
    .band { background: {{ $school->primary_colour }}; color: #fff; padding: 5pt 8pt; height: 22pt; }
    .band img { height: 20pt; float: left; margin-right: 5pt; }
    .band .name { font-size: 8.5pt; font-weight: bold; line-height: 10pt; }
    .body { padding: 6pt 8pt; }
    .photo { float: left; width: 52pt; height: 62pt; border: 1px solid #ccc; margin-right: 8pt; text-align: center; }
    .photo img { width: 52pt; height: 62pt; }
    .label { color: #666; font-size: 6pt; text-transform: uppercase; }
    .value { font-size: 8pt; font-weight: bold; margin-bottom: 3pt; }
    .qr { position: absolute; right: 7pt; bottom: 10pt; width: 46pt; height: 46pt; }
    .foot { position: absolute; bottom: 0; left: 0; right: 0; background: {{ $school->secondary_colour }}; height: 6pt; }
</style>
</head>
<body>
    <div class="band">
        @if ($logo)<img src="{{ $logo }}" alt="">@endif
        <div class="name">{{ $school->name }}</div>
        <div>Student identity card</div>
    </div>
    <div class="body">
        <div class="photo">@if ($photo)<img src="{{ $photo }}" alt="">@endif</div>
        <div class="label">Name</div><div class="value">{{ $student->fullName() }}</div>
        <div class="label">Admission no.</div><div class="value">{{ $student->admission_no }}</div>
        <div class="label">Class</div><div class="value">{{ $student->currentEnrollment?->classArm->label() ?? '—' }}</div>
    </div>
    {{-- Scanned by the bus crew (and anywhere else a quick lookup helps). --}}
    <img class="qr" src="{{ \App\Support\Qr::dataUri('FE-STU:'.$student->ulid, 140) }}" alt="">
    <div class="foot"></div>
</body>
</html>
