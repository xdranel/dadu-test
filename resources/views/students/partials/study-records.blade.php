<div data-study-records class="space-y-5">
    <section data-study-section="active-courses" class="campus-card p-6">
        <h3 class="text-base font-semibold text-slate-800">Mata Kuliah Semester Ini (KRS Aktif)</h3>
        <p class="mt-1 mb-4 text-xs text-slate-500">Periode akademik {{ $krsLabel ?: 'Belum ditentukan' }} · Semester studi {{ $krsStudySemester ?: '-' }}</p>
        @if($krsAktif->isNotEmpty())
            <div class="overflow-x-auto"><table class="campus-table">
                <thead><tr><th>Kode MK</th><th>Nama Mata Kuliah</th><th>SKS</th><th>Kelas</th><th>Dosen</th></tr></thead>
                <tbody>@foreach($krsAktif as $course)
                    <tr><td class="font-mono">{{ $course->course_code }}</td><td>{{ $course->course_name }}</td><td>{{ $course->credits ?? '-' }}</td><td>{{ $course->course_class ?? '-' }}</td><td>{{ $course->lecturer_name ?? $course->lecturer_code ?? '-' }}</td></tr>
                @endforeach</tbody>
            </table></div>
        @else
            <p class="text-sm text-slate-500">{{ $activeAcademicPeriod ? 'Belum ada data KRS yang tertaut ke periode akademik aktif ('.$activeAcademicPeriod->label.'). Periksa data KRS atau lakukan impor ulang agar tertaut ke periode ini.' : 'Periode akademik aktif belum ditentukan oleh admin.' }}</p>
        @endif
    </section>

    <section data-study-section="all-grades" class="campus-card p-6">
        <h3 class="text-base font-semibold text-slate-800 mb-4">Histori Nilai</h3>
        @php($gradeRows = $student->grades)
        @if($gradeRows->isNotEmpty())
            <div class="overflow-x-auto"><table class="campus-table">
                <thead><tr><th>Kode MK</th><th>Mata Kuliah</th><th>SKS</th><th>Jenis</th><th>Tingkat</th><th>Tahun akademik</th><th>Nilai</th></tr></thead>
                <tbody>@foreach($gradeRows as $grade)
                    <tr><td class="font-mono">{{ $grade->course_code }}</td><td>{{ $grade->course_name }}</td><td>{{ $grade->credits ?? '-' }}</td><td>{{ $grade->type ?? '-' }}</td><td>{{ $grade->level ?? '-' }}</td><td>{{ $grade->academic_year ?? 'Belum tersedia' }}</td>
                        <td><span class="badge {{ in_array($grade->grade,['A','AB']) ? 'badge-success' : (in_array($grade->grade,['B','BC']) ? 'badge-info' : ($grade->grade === 'C' ? 'badge-warning' : ($grade->grade ? 'badge-danger' : 'bg-slate-100 text-slate-600'))) }}">{{ $grade->grade ?? 'Belum ada nilai' }}</span></td></tr>
                @endforeach</tbody>
            </table></div>
        @else
            <p class="text-sm text-slate-500">Belum ada data nilai.</p>
        @endif
    </section>
</div>
