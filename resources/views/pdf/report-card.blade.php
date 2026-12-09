{{-- One report card page. Expects the array from ReportCardData::build(). --}}
@php($c = $card)
<div class="page">
    <table class="head">
        <tr>
            <td style="width: 70px">@if ($c['logo'])<img src="{{ $c['logo'] }}" style="height: 60px">@endif</td>
            <td class="center">
                <div class="school">{{ $c['school']->name }}</div>
                <div class="small">{{ $c['school']->address }}@if ($c['school']->phone) · {{ $c['school']->phone }}@endif</div>
                <div class="title">Report sheet · {{ $c['term']->name }}, {{ $c['term']->academicSession->name }} session</div>
            </td>
            <td style="width: 70px; text-align: right">@if ($c['photo'])<img src="{{ $c['photo'] }}" style="height: 66px; width: 56px">@endif</td>
        </tr>
    </table>

    <table class="info">
        <tr>
            <td><span class="l">Name</span> {{ $c['student']->fullName() }}</td>
            <td><span class="l">Admission no.</span> {{ $c['student']->admission_no }}</td>
            <td><span class="l">Class</span> {{ $c['arm']->label() }}</td>
        </tr>
        <tr>
            <td><span class="l">Gender</span> {{ ucfirst($c['student']->gender) }}</td>
            <td><span class="l">Average</span> {{ $c['summary'] ? number_format((float) $c['summary']->average, 2) : '—' }}</td>
            <td>
                @if ($c['positionsEnabled'] && $c['summary'])
                    <span class="l">Position</span> {{ $c['summary']->position }} of {{ $c['summary']->out_of }}
                @else
                    <span class="l">Subjects</span> {{ $c['summary']?->subjects_count ?? 0 }}
                @endif
            </td>
        </tr>
        <tr>
            <td><span class="l">Days present</span> {{ $c['comment']?->days_present ?? '—' }}</td>
            <td><span class="l">Days absent</span> {{ $c['comment']?->days_absent ?? '—' }}</td>
            <td><span class="l">Next term begins</span> {{ $c['term']->next_term_starts_on?->format('j M Y') ?? '—' }}</td>
        </tr>
    </table>

    <table class="grid">
        <thead>
            <tr>
                <th class="left">Subject</th>
                @foreach ($c['components'] as $comp)<th>{{ $comp->name }}<br><span class="small">({{ $comp->max_score }})</span></th>@endforeach
                <th>Total<br><span class="small">(100)</span></th>
                <th>Grade</th>
                @if ($c['positionsEnabled'])<th>Pos.</th>@endif
                <th>Class avg.</th>
                <th>High</th>
                <th>Low</th>
                <th class="left">Remark</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($c['subjects'] as $s)
                <tr>
                    <td class="left">{{ $s['name'] }}</td>
                    @foreach ($s['components'] as $v)<td>{{ $v === null ? '–' : rtrim(rtrim(number_format((float) $v, 2), '0'), '.') }}</td>@endforeach
                    <td><b>{{ rtrim(rtrim(number_format($s['total'], 2), '0'), '.') }}</b></td>
                    <td>{{ $s['grade'] }}</td>
                    @if ($c['positionsEnabled'])<td>{{ $s['position'] }}</td>@endif
                    <td>{{ number_format($s['class_average'], 1) }}</td>
                    <td>{{ rtrim(rtrim(number_format($s['class_highest'], 2), '0'), '.') }}</td>
                    <td>{{ rtrim(rtrim(number_format($s['class_lowest'], 2), '0'), '.') }}</td>
                    <td class="left">{{ $s['remark'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="lower">
        <tr>
            @foreach (['affective' => 'Affective traits', 'psychomotor' => 'Psychomotor skills'] as $domain => $label)
                <td style="width: 34%; vertical-align: top">
                    <table class="grid">
                        <thead><tr><th class="left">{{ $label }}</th><th>Rating</th></tr></thead>
                        <tbody>
                            @forelse ($c['traits'][$domain] ?? [] as $t)
                                <tr><td class="left">{{ $t->trait }}</td><td>{{ $t->rating }}</td></tr>
                            @empty
                                <tr><td class="left" colspan="2">Not rated</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </td>
            @endforeach
            <td style="vertical-align: top">
                <div class="small"><b>Key:</b> @foreach ($c['traitScale'] as $n => $l){{ $n }} {{ $l }}@if (! $loop->last), @endif @endforeach</div>
                @if ($c['qr'])
                    <div style="text-align: center; margin-top: 6px">
                        <img src="{{ $c['qr'] }}" style="width: 90px; height: 90px"><br>
                        <span class="small">Scan to verify · {{ $c['summary']->verify_code }}</span>
                    </div>
                @endif
            </td>
        </tr>
    </table>

    <table class="comments">
        <tr><td><span class="l">Class teacher's comment</span> {{ $c['comment']?->class_teacher_comment ?? '' }}</td></tr>
        <tr><td><span class="l">Principal's comment</span> {{ $c['comment']?->principal_comment ?? '' }}</td></tr>
        @if ($c['balanceKobo'] !== null)
            <tr><td><span class="l">Outstanding fees</span> ₦{{ number_format($c['balanceKobo'] / 100, 2) }}</td></tr>
        @endif
    </table>
</div>
