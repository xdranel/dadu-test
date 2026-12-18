<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Daftar Hadir Ujian</title>
    <style>
        @page { margin: 13mm; }
        body { font: 10pt "DejaVu Sans", sans-serif; color: #000; }
        h1 { text-align: center; font-size: 14pt; margin: 0 0 5mm; }
        table { width: 100%; border-collapse: collapse; }
        .info td { padding: 1mm; vertical-align: top; overflow-wrap: break-word; }
        .roster { table-layout: auto; }
        .roster > thead > tr.labels > th, .roster > tbody > tr > td { border: 1px solid #404040; padding: 1.4mm 1.8mm; overflow-wrap: break-word; }
        .roster > thead > tr.labels > th { background: #eee; text-align: center; }
        .roster > tbody > tr > td { height: 4.7mm; }
        .metadata { text-align: left; font-weight: normal; padding: 0 0 4mm; }
        .next { page-break-before: always; }
        .center { text-align: center; }
    </style>
</head>
<body>
@foreach ($pages as $page)
    @php
        $booking = $page['booking'];
        $class = $booking->examClassSchedule;
        $group = ['odd' => 'NIM Ganjil', 'even' => 'NIM Genap'][$booking->exam_participant_group] ?? null;
    @endphp
    <section class="{{ $loop->first ? '' : 'next' }}">
        <table class="roster">
            <thead>
                <tr>
                    <th colspan="5" class="metadata">
                        <h1>DAFTAR HADIR {{ strtoupper($class->period->type) }}</h1>
                        <table class="info">
                            <tr>
                                <td style="width: 23mm">Nama MK</td><td style="width: 68mm">{{ $class->course_name ?: $class->course_code }}</td>
                                <td style="width: 19mm">Tanggal</td><td>{{ $booking->start_date->locale('id')->translatedFormat('d F Y') }}</td>
                            </tr>
                            <tr>
                                <td>Kode Dosen</td><td>{{ $page['codes'] ?: '—' }}</td>
                                <td>Ruangan</td><td>{{ $booking->room->room_code }}{{ $group ? ' · '.$group : '' }}</td>
                            </tr>
                            <tr>
                                <td>Kelas</td><td>{{ $class->course_class }}</td>
                                <td>Jam</td><td>{{ $booking->examStartsAt()->format('H:i') }}–{{ $booking->examEndsAt()->format('H:i') }} WIB</td>
                            </tr>
                        </table>
                    </th>
                </tr>
                <tr class="labels">
                    <th style="width: 8mm">No.</th><th style="width: 26mm">NIM</th><th>Nama</th>
                    <th style="width: 21mm">Kelas</th><th style="width: 38mm">Tanda Tangan</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($page['students'] as $student)
                    <tr>
                        <td class="center">{{ $page['offset'] + $loop->iteration }}</td><td>{{ $student['nim'] }}</td>
                        <td>{{ $student['name'] }}</td><td class="center">{{ $class->course_class }}</td><td></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="center">Belum ada peserta untuk ruangan ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
@endforeach
</body>
</html>
