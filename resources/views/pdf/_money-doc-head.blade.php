<style>
    @page { margin: 28px 32px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111; }
    h1 { font-size: 16px; margin: 0; } h2 { font-size: 13px; margin: 8px 0 4px; }
    table { width: 100%; border-collapse: collapse; }
    .lines th, .lines td { border: 1px solid #bbb; padding: 4px 6px; }
    .lines th { background: #f0f0f0; text-align: left; }
    .r { text-align: right; } .muted { color: #555; } .big { font-size: 14px; font-weight: bold; }
    .head td { vertical-align: top; }
</style>
@php($logo = $school->logo_path && \Illuminate\Support\Facades\Storage::disk('local')->exists($school->logo_path)
    ? 'data:image/png;base64,'.base64_encode(\Illuminate\Support\Facades\Storage::disk('local')->get($school->logo_path)) : null)
<table class="head"><tr>
    @if ($logo)<td style="width:60px"><img src="{{ $logo }}" style="max-height:55px; max-width:55px"></td>@endif
    <td><h1>{{ $school->name }}</h1><div class="muted">{{ $school->address }}<br>{{ $school->phone }} {{ $school->email }}</div></td>
</tr></table>
