<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    @page { margin: 18px 22px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 8.5px; color: #111; }
    .page { page-break-after: always; }
    .page:last-child { page-break-after: auto; }
    table { border-collapse: collapse; width: 100%; }
    .head td { vertical-align: middle; }
    .center { text-align: center; }
    .school { font-size: 15px; font-weight: bold; }
    .title { margin-top: 3px; font-size: 10px; font-weight: bold; text-transform: uppercase; }
    .small { font-size: 7px; color: #444; }
    .info { margin-top: 6px; }
    .info td { border: 1px solid #bbb; padding: 3px 5px; }
    .l { color: #555; font-size: 7px; text-transform: uppercase; margin-right: 4px; }
    .grid { margin-top: 6px; }
    .grid th, .grid td { border: 1px solid #bbb; padding: 2px 3px; text-align: center; }
    .grid th { background: #eee; font-size: 7.5px; }
    .left { text-align: left !important; }
    .lower { margin-top: 4px; }
    .lower > tbody > tr > td { padding-right: 6px; }
    .comments { margin-top: 6px; }
    .comments td { border: 1px solid #bbb; padding: 5px; height: 16px; }
    @if ($preview ?? false)
    html { background: #e5e7eb; }
    *, *::before, *::after { box-sizing: border-box; }
    body { margin: 12px auto; width: calc(100% - 24px); max-width: 800px; padding: 22px 26px; background: #fff; box-shadow: 0 10px 30px rgba(0,0,0,.12); font-size: 10px; }
    .school { font-size: 17px; }
    @endif
</style>
</head>
<body>
    @foreach ($cards as $card)
        @include('pdf.report-card', ['card' => $card])
    @endforeach
</body>
</html>
