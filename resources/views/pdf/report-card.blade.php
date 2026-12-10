{{-- One report card page, laid out by the section's report design. Expects the array from ReportCardData::build(). --}}
@php
    $c = $card;
    $d = $c['design'];
    $accent = $d->accent;
    $tint = $d->tint();
    $modern = $d->style === 'modern';
    $compact = $d->style === 'compact';
    $num = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $th = 'background: '.($modern ? $accent : $tint).'; color: '.($modern ? '#fff' : '#111').';';
    $border = $modern ? 'border: 0; border-bottom: 1px solid #e5e7eb;' : 'border: 1px solid #bbb;';
    $label = 'color: '.$accent.'; font-size: 7px; text-transform: uppercase; margin-right: 4px; font-weight: bold;';
@endphp
<div class="page" style="{{ $compact ? 'font-size: 7.5px;' : '' }}">
    {{-- Header --}}
    @if ($modern)
        <table style="background: {{ $accent }}; color: #fff;">
            <tr>
                @if ($d->logo === 'left')<td style="width: 70px; padding: 8px">@if ($c['logo'])<img src="{{ $c['logo'] }}" style="height: 56px">@endif</td>@endif
                <td class="center" style="padding: 8px">
                    @if ($d->logo === 'center' && $c['logo'])<img src="{{ $c['logo'] }}" style="height: 46px"><br>@endif
                    <div class="school">{{ $c['school']->name }}</div>
                    <div style="font-size: 7px; opacity: .85">{{ $c['school']->address }}@if ($c['school']->phone) · {{ $c['school']->phone }}@endif</div>
                    <div class="title">{{ $d->title }} · {{ $c['term']->name }}, {{ $c['term']->academicSession->name }} session</div>
                </td>
                <td style="width: 70px; padding: 8px; text-align: right">
                    @if ($d->logo === 'right' && $c['logo'])<img src="{{ $c['logo'] }}" style="height: 56px">@elseif ($d->photo && $c['photo'])<img src="{{ $c['photo'] }}" style="height: 62px; width: 52px; border: 2px solid #fff">@endif
                </td>
            </tr>
        </table>
    @else
        <table class="head" style="border-bottom: 2px solid {{ $accent }}; padding-bottom: 4px">
            <tr>
                <td style="width: 70px">@if ($d->logo === 'left' && $c['logo'])<img src="{{ $c['logo'] }}" style="height: 60px">@endif</td>
                <td class="center">
                    @if ($d->logo === 'center' && $c['logo'])<img src="{{ $c['logo'] }}" style="height: 46px"><br>@endif
                    <div class="school" style="color: {{ $accent }}">{{ $c['school']->name }}</div>
                    <div class="small">{{ $c['school']->address }}@if ($c['school']->phone) · {{ $c['school']->phone }}@endif</div>
                    <div class="title">{{ $d->title }} · {{ $c['term']->name }}, {{ $c['term']->academicSession->name }} session</div>
                </td>
                <td style="width: 70px; text-align: right">
                    @if ($d->logo === 'right' && $c['logo'])<img src="{{ $c['logo'] }}" style="height: 60px">@elseif ($d->photo && $c['photo'])<img src="{{ $c['photo'] }}" style="height: 66px; width: 56px">@endif
                </td>
            </tr>
        </table>
    @endif

    @foreach ($d->blocks as $block)
        @switch($block)
            @case('info')
                <table class="info">
                    <tr>
                        <td style="{{ $border }}"><span style="{{ $label }}">Name</span> {{ $c['student']->fullName() }}</td>
                        <td style="{{ $border }}"><span style="{{ $label }}">Admission no.</span> {{ $c['student']->admission_no }}</td>
                        <td style="{{ $border }}"><span style="{{ $label }}">Class</span> {{ $c['arm']->label() }}</td>
                    </tr>
                    <tr>
                        <td style="{{ $border }}"><span style="{{ $label }}">Gender</span> {{ ucfirst((string) $c['student']->gender) }}</td>
                        @if ($c['observes'])
                            <td style="{{ $border }}"><span style="{{ $label }}">Areas observed</span> {{ count($c['observations']) }}</td>
                            <td style="{{ $border }}">@unless ($d->shows('attendance'))<span style="{{ $label }}">Next term begins</span> {{ $c['term']->next_term_starts_on?->format('j M Y') ?? '—' }}@endunless</td>
                        @else
                            <td style="{{ $border }}"><span style="{{ $label }}">Average</span> {{ $c['summary'] ? number_format((float) $c['summary']->average, 2) : '—' }}</td>
                            <td style="{{ $border }}">
                                @if ($c['positionsEnabled'] && $c['summary'])
                                    <span style="{{ $label }}">Position</span> {{ $c['summary']->position }} of {{ $c['summary']->out_of }}
                                @else
                                    <span style="{{ $label }}">Subjects</span> {{ $c['summary']?->subjects_count ?? count($c['subjects']) }}
                                @endif
                            </td>
                        @endif
                    </tr>
                    @unless ($d->shows('attendance'))
                        <tr>
                            <td style="{{ $border }}"><span style="{{ $label }}">Days present</span> {{ $c['comment']?->days_present ?? '—' }}</td>
                            <td style="{{ $border }}"><span style="{{ $label }}">Days absent</span> {{ $c['comment']?->days_absent ?? '—' }}</td>
                            <td style="{{ $border }}">@unless ($c['observes'])<span style="{{ $label }}">Next term begins</span> {{ $c['term']->next_term_starts_on?->format('j M Y') ?? '—' }}@endunless</td>
                        </tr>
                    @endunless
                </table>
                @break

            @case('attendance')
                @php($present = $c['comment']?->days_present)
                @php($absent = $c['comment']?->days_absent)
                @php($rate = ($present !== null && $present + (int) $absent > 0) ? round($present / ($present + (int) $absent) * 100) : null)
                <table style="margin-top: 6px; background: {{ $tint }};">
                    <tr>
                        <td style="padding: 5px"><span style="{{ $label }}">Days present</span> {{ $present ?? '—' }}</td>
                        <td style="padding: 5px"><span style="{{ $label }}">Days absent</span> {{ $absent ?? '—' }}</td>
                        <td style="padding: 5px"><span style="{{ $label }}">Attendance</span> {{ $rate !== null ? $rate.'%' : '—' }}</td>
                        <td style="padding: 5px"><span style="{{ $label }}">Next term begins</span> {{ $c['term']->next_term_starts_on?->format('j M Y') ?? '—' }}</td>
                    </tr>
                </table>
                @break

            @case('scores')
                @if ($c['observes'])
                    <table class="grid">
                        <thead><tr><th class="left" style="{{ $th }}">Area of learning</th><th style="{{ $th }}; width: 80px">Level</th><th class="left" style="{{ $th }}">Teacher's observation</th></tr></thead>
                        <tbody>
                            @forelse ($c['observations'] as $o)
                                <tr><td class="left" style="{{ $border }}">{{ $o['subject'] }}</td><td style="{{ $border }}"><b style="color: {{ $accent }}">{{ $o['descriptor'] ?? '—' }}</b></td><td class="left" style="{{ $border }}">{{ $o['note'] }}</td></tr>
                            @empty
                                <tr><td class="left" colspan="3" style="{{ $border }}">No observations recorded.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                    @if ($c['scaleBands'])
                        <div class="small" style="margin-top: 2px"><b>Key:</b> @foreach ($c['scaleBands'] as $band){{ $band['grade'] }}: {{ $band['remark'] }}@if (! $loop->last) · @endif @endforeach</div>
                    @endif
                @else
                    <table class="grid">
                        <thead>
                            <tr>
                                <th class="left" style="{{ $th }}">Subject</th>
                                @if ($d->column('components'))
                                    @foreach ($c['components'] as $comp)<th style="{{ $th }}">{{ $comp->name }}<br><span class="small" style="color: inherit">({{ $comp->max_score }})</span></th>@endforeach
                                @endif
                                <th style="{{ $th }}">Total<br><span class="small" style="color: inherit">(100)</span></th>
                                <th style="{{ $th }}">Grade</th>
                                @if ($c['positionsEnabled'] && $d->column('position'))<th style="{{ $th }}">Pos.</th>@endif
                                @if ($d->column('class_average'))<th style="{{ $th }}">Class avg.</th>@endif
                                @if ($d->column('high_low'))<th style="{{ $th }}">High</th><th style="{{ $th }}">Low</th>@endif
                                @if ($d->column('remark'))<th class="left" style="{{ $th }}">Remark</th>@endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($c['subjects'] as $i => $s)
                                <tr style="{{ $modern && $i % 2 ? 'background: #f9fafb' : '' }}">
                                    <td class="left" style="{{ $border }}">{{ $s['name'] }}</td>
                                    @if ($d->column('components'))
                                        @foreach ($s['components'] as $v)<td style="{{ $border }}">{{ $v === null ? '–' : $num($v) }}</td>@endforeach
                                    @endif
                                    <td style="{{ $border }}"><b>{{ $num($s['total']) }}</b></td>
                                    <td style="{{ $border }}">{{ $s['grade'] }}</td>
                                    @if ($c['positionsEnabled'] && $d->column('position'))<td style="{{ $border }}">{{ $s['position'] }}</td>@endif
                                    @if ($d->column('class_average'))<td style="{{ $border }}">{{ number_format($s['class_average'], 1) }}</td>@endif
                                    @if ($d->column('high_low'))<td style="{{ $border }}">{{ $num($s['class_highest']) }}</td><td style="{{ $border }}">{{ $num($s['class_lowest']) }}</td>@endif
                                    @if ($d->column('remark'))<td class="left" style="{{ $border }}">{{ $s['remark'] }}</td>@endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    @if ($c['year'] ?? null)
                        @php($y = $c['year'])
                        <div style="margin-top: 6px; font-weight: bold; color: {{ $accent }}">Whole-year summary</div>
                        <table class="grid">
                            <thead><tr>
                                <th class="left" style="{{ $th }}">Subject</th>
                                @foreach ($y['terms'] as $name)<th style="{{ $th }}">{{ $name }}</th>@endforeach
                                <th style="{{ $th }}">Year average</th><th style="{{ $th }}">Grade</th>
                            </tr></thead>
                            <tbody>
                                @foreach ($y['subjects'] as $row)
                                    <tr><td class="left" style="{{ $border }}">{{ $row['name'] }}</td>
                                        @foreach ($row['totals'] as $t)<td style="{{ $border }}">{{ $t === null ? '–' : $num($t) }}</td>@endforeach
                                        <td style="{{ $border }}"><b>{{ $row['average'] === null ? '–' : $num($row['average']) }}</b></td><td style="{{ $border }}">{{ $row['grade'] }}</td></tr>
                                @endforeach
                                <tr><td class="left" style="{{ $border }}"><b>Term average</b></td>
                                    @foreach ($y['termRows'] as $t)<td style="{{ $border }}">{{ $t['average'] === null ? '–' : number_format((float) $t['average'], 2) }}@if ($c['positionsEnabled'] && $t['position'])<br><span class="small">{{ $t['position'] }} of {{ $t['out_of'] }}</span>@endif</td>@endforeach
                                    <td style="{{ $border }}" colspan="2"><b>{{ $y['average'] === null ? '–' : number_format($y['average'], 2) }}</b></td></tr>
                            </tbody>
                        </table>
                        @if ($y['promotion'])<div style="margin-top: 3px"><b>Promotion:</b> {{ $y['promotion'] }}</div>@endif
                    @endif
                @endif
                @break

            @case('traits')
                <table class="lower">
                    <tr>
                        @foreach (['affective' => 'Affective traits', 'psychomotor' => 'Psychomotor skills'] as $domain => $name)
                            <td style="width: 40%; vertical-align: top">
                                <table class="grid">
                                    <thead><tr><th class="left" style="{{ $th }}">{{ $name }}</th><th style="{{ $th }}">Rating</th></tr></thead>
                                    <tbody>
                                        @forelse ($c['traits'][$domain] ?? [] as $t)
                                            <tr><td class="left" style="{{ $border }}">{{ $t->trait }}</td><td style="{{ $border }}">{{ $t->rating }}</td></tr>
                                        @empty
                                            <tr><td class="left" colspan="2" style="{{ $border }}">Not rated</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </td>
                        @endforeach
                        <td style="vertical-align: top"><div class="small"><b>Key:</b> @foreach ($c['traitScale'] as $n => $l){{ $n }} {{ $l }}@if (! $loop->last), @endif @endforeach</div></td>
                    </tr>
                </table>
                @break

            @case('comments')
                <table class="comments">
                    <tr><td style="{{ $border }}"><span style="{{ $label }}">Class teacher's comment</span> {{ $c['comment']?->class_teacher_comment ?? '' }}</td></tr>
                    <tr><td style="{{ $border }}"><span style="{{ $label }}">{{ $c['observes'] ? "Head teacher's" : "Principal's" }} comment</span> {{ $c['comment']?->principal_comment ?? '' }}</td></tr>
                </table>
                @break

            @case('fees')
                @if ($c['balanceKobo'] !== null)
                    <table class="comments"><tr><td style="{{ $border }}"><span style="{{ $label }}">Outstanding fees</span> ₦{{ number_format($c['balanceKobo'] / 100, 2) }}</td></tr></table>
                @endif
                @break

            @case('signatures')
                @if ($d->signatures)
                    <table style="margin-top: 14px">
                        <tr>
                            @foreach ($d->signatures as $i => $sig)
                                <td class="center" style="width: {{ round(100 / count($d->signatures), 2) }}%; padding: 0 10px; vertical-align: bottom">
                                    @if ($c['signatureImages'][$i] ?? null)<img src="{{ $c['signatureImages'][$i] }}" style="height: 28px"><br>@else<div style="height: 22px"></div>@endif
                                    <div style="border-top: 1px solid #555; padding-top: 2px">{{ $sig['name'] ?: '' }}</div>
                                    <div class="small" style="color: {{ $accent }}; text-transform: uppercase">{{ $sig['role'] }}</div>
                                </td>
                            @endforeach
                        </tr>
                    </table>
                @endif
                @break

            @case('verify')
                @if ($c['qr'])
                    <table style="margin-top: 6px"><tr>
                        <td style="width: 80px"><img src="{{ $c['qr'] }}" style="width: 70px; height: 70px"></td>
                        <td class="small">Scan to check this report is genuine.<br>Code: <b>{{ $c['summary']->verify_code }}</b></td>
                    </tr></table>
                @endif
                @break
        @endswitch
    @endforeach

    @if ($d->footer)
        <div class="small center" style="margin-top: 8px; color: {{ $accent }}">{{ $d->footer }}</div>
    @endif
</div>
