<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Bukti Identitas Pengawas</title>
    <style>
        @page { margin: 13mm 12mm; }
        body { margin: 0; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        td { width: 50%; height: 62mm; text-align: center; vertical-align: middle; padding: 0; }
        .next { page-break-before: always; }
    </style>
</head>
<body>
@foreach ($pages as $page)
    <div class="{{ $loop->first ? '' : 'next' }}">
        <table>
            @foreach (array_chunk($page, 2) as $row)
                <tr>
                    @foreach ($row as $photo)
                        <td><img alt="" src="{{ $photo['src'] }}" style="width: {{ round($photo['width'], 2) }}mm; height: {{ round($photo['height'], 2) }}mm"></td>
                    @endforeach
                    @if (count($row) === 1)
                        <td></td>
                    @endif
                </tr>
            @endforeach
        </table>
    </div>
@endforeach
</body>
</html>
