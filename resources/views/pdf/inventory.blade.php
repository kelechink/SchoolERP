<!DOCTYPE html>
<html><head><meta charset="utf-8">
<style>
    @page { margin: 24px 28px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111; }
    h1 { font-size: 15px; margin: 0 0 6px; } h2 { font-size: 12px; margin: 12px 0 4px; }
    table { width: 100%; border-collapse: collapse; }
    th, td { border: 1px solid #bbb; padding: 3px 5px; text-align: left; } th { background: #f0f0f0; }
    .muted { color: #555; }
</style></head>
<body>
    <h1>{{ $currentSchool->name }}: {{ $title }}</h1>
    <p class="muted">Printed {{ now()->timezone(config('figureedu.timezone'))->format('j M Y, g:ia') }}</p>
    @foreach ($sections as $section)
        <h2>{{ $section['title'] }}</h2>
        <table>
            <tr>@foreach ($section['headings'] as $h)<th>{{ $h }}</th>@endforeach</tr>
            @forelse ($section['rows'] as $row)
                <tr>@foreach ($row as $cell)<td>{{ \App\Exports\ReportSectionsExport::text($cell) }}</td>@endforeach</tr>
            @empty
                <tr><td colspan="{{ count($section['headings']) }}" class="muted">Nothing to show.</td></tr>
            @endforelse
        </table>
        @isset($section['note'])<p class="muted">{{ $section['note'] }}</p>@endisset
    @endforeach
</body></html>
