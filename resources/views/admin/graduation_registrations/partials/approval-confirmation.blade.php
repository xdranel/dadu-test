<x-modal name="approve-yudisium" maxWidth="md" focusable>
    <div role="dialog" aria-modal="true" aria-labelledby="approve-yudisium-title" class="space-y-4 p-6">
        <h3 id="approve-yudisium-title" class="text-lg font-bold text-slate-800">Setujui pengajuan?</h3>
        <p class="text-sm text-slate-600">
            Dengan menyetujui pengajuan, Anda mengonfirmasi mahasiswa bebas sanksi.
            @if(($payload['honors_predicate'] ?? $registration->honors_predicate ?? 'none') !== 'none')
                Anda juga mengonfirmasi persyaratan predikat sudah diperiksa dan dinyatakan sesuai.
            @endif
        </p>
        <div class="flex flex-wrap justify-end gap-2">
            <button type="button" x-on:click="$dispatch('close-modal', 'approve-yudisium')" class="btn btn-secondary">Kembali</button>
            <button type="submit" name="action" value="confirm_approval" class="btn btn-primary">Ya, setujui</button>
        </div>
    </div>
</x-modal>
