@php
    $site = appsettings();
    $brand = preg_match('/^#[0-9a-fA-F]{3,8}$/', (string) $site->hos_color) ? $site->hos_color : '#011b33';
@endphp
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { size: A4 {{ $landscape ? 'landscape' : 'portrait' }}; margin: 10mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: 'Segoe UI', Arial, sans-serif; color: #1d1d1f; font-size: 10px; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        body { font-family: 'DejaVu Sans', 'Segoe UI', Arial, sans-serif; }
        table.letterhead { width: auto; border-bottom: 2px solid {{ $brand }}; width: 100%; margin-bottom: 4px; }
        table.letterhead td { border: 0; padding: 0 12px 8px 0; vertical-align: middle; background: none; }
        table.letterhead td.logo { width: 62px; }
        .letterhead img { width: 54px; height: auto; }
        .hospital { font-size: 17px; font-weight: 700; color: {{ $brand }}; }
        .contact { color: #5f6368; font-size: 9px; }
        h1 { font-size: 13px; margin: 10px 0 2px; }
        .sub { color: #5f6368; margin-bottom: 8px; }
        table { width: 100%; border-collapse: collapse; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        th, td { border: 1px solid #d7d9dc; padding: 4px 6px; text-align: left; vertical-align: top; word-break: break-word; }
        th { background: #f1f3f6; border-bottom: 2px solid {{ $brand }}; font-weight: 700; }
        tbody tr:nth-child(even) { background: #fafbfc; }
        footer { margin-top: 10px; color: #5f6368; font-size: 9px; }
    </style>
</head>
<body>
    @include('print.partials.letterhead')
    <h1>{{ $title }}</h1>
    <div class="sub">{{ $subtitle }}</div>
    <table>
        <thead><tr>@foreach($headings as $heading)<th>{{ $heading }}</th>@endforeach</tr></thead>
        <tbody>
            @forelse($rows as $row)
                <tr>@foreach($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>
            @empty
                <tr><td colspan="{{ max(1, count($headings)) }}">No records match.</td></tr>
            @endforelse
        </tbody>
    </table>
    @if(!empty($site->footer_text))<footer>{{ strip_tags($site->footer_text) }}</footer>@endif
    @if($printNow)<script>window.addEventListener('load', function () { window.print(); });</script>@endif
</body>
</html>
