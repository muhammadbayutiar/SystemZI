@if ($criterion->guideline || $criterion->answer_definition)
    <aside class="mt-4 rounded-xl border border-emerald-100 border-l-4 border-l-emerald-500 bg-emerald-50/70 p-4 sm:p-5">
        <h6 class="flex items-center gap-2 text-sm font-bold text-emerald-950">
            <svg class="h-4 w-4 shrink-0 text-emerald-700" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                <path fill-rule="evenodd" d="M18 10A8 8 0 114 4.1a8 8 0 0114 5.9zM10 8a1 1 0 100-2 1 1 0 000 2zm-1 2a1 1 0 000 2h.25v2H9a1 1 0 100 2h2a1 1 0 100-2h-.25v-3a1 1 0 00-1-1H9z" clip-rule="evenodd" />
            </svg>
            Panduan pengisian
        </h6>
        @if ($criterion->answer_definition)
            <div class="mt-3 rounded-lg border border-emerald-100 bg-white/80 px-3 py-2.5">
                <p class="text-[11px] font-bold uppercase tracking-wide text-emerald-800">Format jawaban</p>
                <p class="mt-1 whitespace-pre-line text-sm leading-6 text-slate-700">{{ $criterion->answer_definition }}</p>
            </div>
        @endif
        @if ($criterion->guideline)
            <div class="mt-3 whitespace-pre-line text-sm leading-7 text-slate-700">{{ $criterion->guideline }}</div>
        @endif
    </aside>
@endif
