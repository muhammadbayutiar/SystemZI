@php
    $changes = $unitChangeHistory->get($criterion->id, collect());
    $fieldLabels = [
        'unit_answer' => 'Jawaban Unit',
        'unit_explanation' => 'Catatan / penjelasan',
        'unit_evidence' => 'Bukti dukung',
    ];
@endphp

@if ($changes->isNotEmpty())
    <details class="rounded-lg border border-amber-200 bg-amber-50">
        <summary class="cursor-pointer px-3 py-2 text-xs font-semibold text-amber-900">
            Riwayat perubahan Unit ({{ $changes->count() }})
        </summary>
        <div class="space-y-3 border-t border-amber-200 p-3">
            @foreach ($changes as $change)
                <article class="text-xs text-slate-700">
                    <p class="font-semibold">
                        {{ $fieldLabels[$change->field] ?? $change->field }}
                        · {{ $change->actor?->name ?? 'Pengguna tidak diketahui' }}
                        · {{ $change->created_at?->format('d/m/Y H:i') }}
                    </p>
                    <p class="mt-1 whitespace-pre-line"><span class="font-medium">Sebelumnya:</span> {{ $change->old_value !== null && $change->old_value !== '' ? $change->old_value : '—' }}</p>
                    <p class="mt-1 whitespace-pre-line"><span class="font-medium">Perubahan:</span> {{ $change->new_value !== null && $change->new_value !== '' ? $change->new_value : '—' }}</p>
                </article>
            @endforeach
        </div>
    </details>
@endif
