<x-modal name="sync-issues" maxWidth="2xl" focusable>
    <section role="dialog" aria-modal="true" aria-labelledby="sync-issues-title" class="p-5">
        <div class="mb-4 flex items-center justify-between gap-3">
            <h2 id="sync-issues-title" class="text-base font-bold text-slate-800">Catatan sinkronisasi</h2>
            <button type="button" class="btn btn-secondary text-xs" x-on:click="$dispatch('close-modal', 'sync-issues')">Tutup</button>
        </div>
        <div class="mb-3 grid gap-3 sm:grid-cols-2">
            <label for="sync-issues-nim" class="campus-label">Cari NIM
                <input id="sync-issues-nim" type="search" inputmode="numeric" maxlength="50" placeholder="Masukkan NIM"
                       class="campus-input mt-1" autocomplete="off" oninput="renderSyncIssues()">
            </label>
            <label for="sync-issues-category" class="campus-label">Kategori
                <select id="sync-issues-category" class="campus-select mt-1" onchange="renderSyncIssues()">
                    <option value="">Semua kategori</option>
                    <option value="success">Berhasil</option>
                    <option value="failed">Gagal</option>
                    <option value="skipped">Dilewati</option>
                </select>
            </label>
        </div>
        <div id="sync-issues-content" class="max-h-[55vh] space-y-3 overflow-y-auto" aria-live="polite"></div>
    </section>
</x-modal>
<script>
let syncIssuesRequest = 0;
let syncIssuesPayload = null;

function renderSyncIssues() {
    if (!syncIssuesPayload) return;
    const content = document.getElementById('sync-issues-content');
    const nim = document.getElementById('sync-issues-nim').value.trim();
    const category = document.getElementById('sync-issues-category').value;
    const labels = { failed: 'Gagal', skipped: 'Dilewati', success: 'Berhasil' };
    const classes = { failed: 'badge-danger', skipped: 'badge-warning', success: 'badge-success' };
    const fragment = document.createDocumentFragment();
    const notes = syncIssuesPayload.issues.filter(issue =>
        (!category || category === issue.category) && (!nim || String(issue.nim ?? '').includes(nim))
    );
    if (!nim && (!category || category === 'success') && syncIssuesPayload.processed > 0) {
        notes.unshift({
            category: 'success',
            message: new Intl.NumberFormat('id-ID').format(syncIssuesPayload.processed) + ' data berhasil diproses. Log menyimpan jumlah berhasil tanpa daftar NIM.',
            summary: true,
        });
    }
    for (const issue of notes) {
        const card = document.createElement('article');
        card.className = 'rounded-lg border border-slate-200 p-3';
        const badge = document.createElement('span');
        badge.className = 'badge ' + (classes[issue.category] ?? 'badge-secondary');
        badge.textContent = labels[issue.category] ?? 'Catatan';
        card.append(badge);
        if (!issue.summary) {
            const identity = document.createElement('p');
            identity.className = 'mt-1 text-sm font-semibold text-slate-800 break-words';
            identity.textContent = [issue.nim ? 'NIM ' + issue.nim : 'NIM tidak tersedia', issue.name].filter(Boolean).join(' · ');
            const position = document.createElement('p');
            position.className = 'mt-1 break-words text-xs text-slate-500';
            position.textContent = [issue.record ? 'Record ' + issue.record : null, issue.path,
                issue.line ? 'Baris JSON ' + issue.line : 'Baris fisik tidak tersedia'].filter(Boolean).join(' · ');
            card.append(identity, position);
        }
        const message = document.createElement('p');
        message.className = 'mt-2 whitespace-pre-wrap break-words text-sm text-slate-700';
        message.textContent = issue.message;
        card.append(message);
        fragment.append(card);
    }
    content.replaceChildren(fragment);
    if (notes.length === 0) {
        content.textContent = nim && category === 'success'
            ? 'Log ini tidak menyimpan daftar NIM yang berhasil diproses.'
            : (nim || category ? 'Tidak ada catatan yang cocok dengan filter.' : 'Selesai tanpa catatan.');
    }
    content.scrollTop = 0;
}

async function openSyncIssues(button) {
    const request = ++syncIssuesRequest;
    const content = document.getElementById('sync-issues-content');
    syncIssuesPayload = null;
    document.getElementById('sync-issues-nim').value = '';
    document.getElementById('sync-issues-category').value = '';
    content.textContent = 'Memuat catatan…';
    window.dispatchEvent(new CustomEvent('open-modal', { detail: 'sync-issues' }));
    try {
        const response = await fetch(button.dataset.syncIssuesUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!response.ok) throw new Error('request failed');
        const payload = await response.json();
        if (request !== syncIssuesRequest) return;
        syncIssuesPayload = payload;
        renderSyncIssues();
    } catch (_) {
        if (request === syncIssuesRequest) content.textContent = 'Catatan belum dapat dimuat. Tutup lalu coba lagi.';
    }
}
</script>
