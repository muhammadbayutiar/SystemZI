<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                @if ($isWorksheetDetail ?? false)
                    <a href="{{ route('dashboard') }}" class="text-sm font-semibold text-emerald-700 hover:text-emerald-900">
                        ← {{ auth()->user()->hasRole(\App\Models\User::ROLE_TPP) ? 'Semua unit kerja' : 'Semua lembar kerja' }}
                    </a>
                    <h2 class="mt-2 text-xl font-semibold text-slate-800">Detail hasil penilaian</h2>
                    <p class="mt-1 text-sm text-slate-500">{{ $cycle->name }} · {{ $cycle->year }}</p>
                @else
                    <h2 class="text-xl font-semibold text-slate-800">Dashboard Evaluasi Zona Integritas</h2>
                    <p class="mt-1 text-sm text-slate-500">
                        @if (auth()->user()->hasRole(\App\Models\User::ROLE_ADMIN) && $dashboardAllPeriods)
                            {{ $selectedYear ? 'Pemantauan periode '.$selectedYear : 'Pemantauan semua periode penilaian' }}
                        @else
                            {{ $cycle ? $cycle->name.' · '.$cycle->year : 'Belum ada periode penilaian aktif' }}
                        @endif
                    </p>
                    @if (auth()->user()->hasRole(\App\Models\User::ROLE_ADMIN) && $dashboardAllPeriods)
                        <p class="mt-1 text-xs text-slate-500">Data diperbarui otomatis setiap 30 detik · terakhir diperbarui {{ now()->format('d-m-Y H:i:s') }}</p>
                    @endif
                @endif
            </div>
            @if (auth()->user()->hasRole(\App\Models\User::ROLE_ADMIN))
                <div class="flex flex-wrap gap-2">
                    @if ($dashboardAllPeriods)
                        <button type="button" onclick="window.location.reload()" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Perbarui sekarang</button>
                    @endif
                    <a href="{{ route('admin.index') }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Master Data</a>
                </div>
            @endif
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        @if (session('status'))
            <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
        @endif

        @if (auth()->user()->hasRole(\App\Models\User::ROLE_ADMIN))
            <section class="space-y-3" aria-label="Ringkasan administrasi">
                <div>
                    <h3 class="text-base font-semibold text-slate-900">Ringkasan administrasi</h3>
                    <p class="mt-1 text-sm text-slate-500">Cakupan unit, penugasan penilai, status lembar, dan periode penilaian.</p>
                </div>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <x-dashboard-metric-card
                        title="Unit kerja aktif"
                        :value="$unitCount"
                        chartType="distribution"
                        detail="Unit tersedia untuk penilaian"
                        :segments="[
                            ['label' => 'Aktif', 'value' => $activeUnitCount, 'color' => '#16b674'],
                            ['label' => 'Nonaktif', 'value' => $inactiveUnitCount, 'color' => '#cbd5e1'],
                        ]"
                        :href="route('admin.structure.index')"
                    />
                    <x-dashboard-metric-card
                        title="Akun TPP"
                        :value="$tppCount"
                        chartType="distribution"
                        detail="Akun dengan penugasan pada semua periode"
                        :segments="[
                            ['label' => 'Ditugaskan', 'value' => $assignedTppCount, 'color' => '#2B6B8E'],
                            ['label' => 'Belum ditugaskan', 'value' => $unassignedTppCount, 'color' => '#fbbf24'],
                        ]"
                        :href="route('admin.accounts.index')"
                    />
                    <x-dashboard-metric-card
                        title="Lembar dipantau"
                        :value="$totalEvaluations"
                        chartType="distribution"
                        detail="{{ $finalCount }} final · {{ $nonFinalCount }} belum final"
                        :segments="[
                            ['label' => 'Final', 'value' => $finalCount, 'color' => '#16b674'],
                            ['label' => 'Belum final', 'value' => $nonFinalCount, 'color' => '#f59e0b'],
                        ]"
                        href="#monitoring"
                    />
                    <x-dashboard-metric-card
                        title="Periode penilaian"
                        :value="$periodCount"
                        chartType="distribution"
                        detail="{{ $activePeriodCount }} aktif · {{ $inactivePeriodCount }} lainnya"
                        :segments="[
                            ['label' => 'Aktif', 'value' => $activePeriodCount, 'color' => '#2B6B8E'],
                            ['label' => 'Lainnya', 'value' => $inactivePeriodCount, 'color' => '#cbd5e1'],
                        ]"
                        :href="route('admin.index')"
                    />
                </div>
            </section>

            <x-dashboard-progress-chart
                title="Ringkasan capaian semua lembar"
                description="Perbandingan progres pengisian Unit, penilaian TPP, dan finalisasi."
                :items="[
                    ['label' => 'Progres pengisian Unit Kerja', 'value' => $unitProgress, 'detail' => $unitProgressDetail, 'href' => '#monitoring'],
                    ['label' => 'Progres penilaian TPP', 'value' => $tppProgress, 'detail' => $tppProgressDetail, 'href' => '#monitoring'],
                    ['label' => 'Finalisasi', 'value' => $finalProgress, 'detail' => $finalCount.'/'.$totalEvaluations.' lembar final', 'href' => '#monitoring'],
                ]"
            />
        @endif

        @if (auth()->user()->hasRole(\App\Models\User::ROLE_UNIT_ADMIN))
            @include('dashboard.partials.evaluation-sheet1', ['mode' => 'unit'])
        @elseif (auth()->user()->hasRole(\App\Models\User::ROLE_TPP))
            @include('dashboard.partials.evaluation-sheet1', ['mode' => 'tpp'])
        @else
        <section id="monitoring" class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-4 py-4">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <h3 class="font-semibold leading-5 text-slate-800">
                        Pemantauan penilaian unit kerja dan penugasan · {{ $selectedYear ? $selectedYear : 'semua periode' }}
                    </h3>
                    <form method="GET" action="{{ route('dashboard') }}" class="flex flex-wrap items-center gap-2 sm:shrink-0">
                        <label for="dashboard-year" class="text-xs font-semibold text-slate-600">Tahun periode</label>
                        <select id="dashboard-year" name="year" class="min-w-36 rounded-lg border-slate-300 py-2 pl-3 pr-8 text-sm">
                            <option value="" @selected($selectedYear === null)>Semua tahun</option>
                            @foreach ($availableYears as $year)
                                <option value="{{ $year }}" @selected((string) $selectedYear === (string) $year)>{{ $year }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="rounded-lg bg-asin-green px-3 py-2 text-sm font-semibold text-white hover:bg-emerald-700">
                            Terapkan
                        </button>
                    </form>
                </div>
                <p class="mt-2 text-sm text-slate-500">
                    {{ $selectedYear ? 'Data penilaian tahun '.$selectedYear : 'Data penilaian dari seluruh tahun' }}
                </p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[1080px] table-fixed divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="w-[30%] px-4 py-3">Unit kerja · periode</th>
                            <th class="w-[12%] px-3 py-3">TPP</th>
                            <th class="w-[17%] px-3 py-3">Status</th>
                            <th class="w-[12%] px-3 py-3">Progres unit</th>
                            <th class="w-[12%] px-3 py-3">Progres TPP</th>
                            <th class="w-[10%] px-3 py-3">Ringkasan</th>
                            <th class="w-[7%] px-2 py-3 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($evaluations as $evaluation)
                            @php
                                $summary = $evaluation->dashboard_summary;
                                $unitProgressDetail = $evaluation->dashboard_unit_progress;
                                $tppProgressDetail = $evaluation->dashboard_tpp_progress;
                            @endphp
                            <tr class="align-middle transition-colors hover:bg-slate-50/70">
                                <td class="break-words px-4 py-4">
                                    <p class="line-clamp-2 font-semibold leading-5 text-slate-800" title="{{ $evaluation->unit?->name ?? 'Unit kerja' }}">{{ $evaluation->unit?->name ?? 'Unit kerja' }}</p>
                                    <p class="mt-1 truncate text-xs font-medium text-slate-500" title="{{ $evaluation->cycle?->name }} · {{ $evaluation->cycle?->year }}">
                                        Periode {{ $evaluation->cycle?->year }} · {{ $evaluation->cycle?->name }}
                                    </p>
                                </td>
                                <td class="break-words px-3 py-4 text-slate-700">
                                    <span class="font-medium">{{ $evaluation->evaluator?->name ?? 'Belum ditugaskan' }}</span>
                                    <p class="mt-1 text-xs leading-4 {{ $evaluation->dashboard_is_assigned ? 'text-emerald-700' : 'text-amber-700' }}">
                                        {{ $evaluation->dashboard_is_assigned ? 'Penugasan aktif' : 'Belum ada penugasan' }}
                                    </p>
                                </td>
                                <td class="px-3 py-4">
                                    <span class="inline-flex max-w-full rounded-full px-2.5 py-1 text-xs font-semibold leading-4
                                        {{ $evaluation->status === \App\Models\Evaluation::STATUS_FINAL ? 'bg-emerald-100 text-emerald-800' : ($evaluation->dashboard_is_assigned ? 'bg-indigo-50 text-indigo-800' : 'bg-amber-100 text-amber-800') }}">
                                        {{ $evaluation->dashboard_status_label }}
                                    </span>
                                    @if ($evaluation->revision_note)
                                        <p class="mt-2 line-clamp-2 text-xs leading-4 text-amber-800" title="{{ $evaluation->revision_note }}">{{ $evaluation->revision_note }}</p>
                                    @endif
                                </td>
                                <td class="px-3 py-4">
                                    @if ($unitProgressDetail['total'] > 0)
                                        <p class="whitespace-nowrap text-xs font-medium tabular-nums text-slate-700">{{ $unitProgressDetail['completed'] }}/{{ $unitProgressDetail['total'] }} butir · {{ $unitProgressDetail['percent'] }}%</p>
                                        <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-100">
                                            <div class="h-full rounded-full bg-indigo-600" style="width: {{ $unitProgressDetail['percent'] }}%"></div>
                                        </div>
                                    @else
                                        <span class="text-xs text-slate-400">Belum tersedia</span>
                                    @endif
                                </td>
                                <td class="px-3 py-4">
                                    @if ($tppProgressDetail['total'] > 0)
                                        <p class="whitespace-nowrap text-xs font-medium tabular-nums text-slate-700">{{ $tppProgressDetail['completed'] }}/{{ $tppProgressDetail['total'] }} butir · {{ $tppProgressDetail['percent'] }}%</p>
                                        <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-100">
                                            <div class="h-full rounded-full bg-emerald-600" style="width: {{ $tppProgressDetail['percent'] }}%"></div>
                                        </div>
                                    @else
                                        <span class="text-xs text-slate-400">Belum tersedia</span>
                                    @endif
                                </td>
                                <td class="px-3 py-4">
                                    @if ($summary['has_scores'])
                                        <p class="text-xs font-semibold text-slate-800">Nilai akhir: {{ number_format($summary['final_score'], 2) }}</p>
                                        <details class="mt-2">
                                            <summary class="cursor-pointer text-xs font-medium text-indigo-700">Rincian skor</summary>
                                            <div class="mt-2 space-y-2 text-xs text-slate-600">
                                                @foreach ($summary['areas'] as $area)
                                                    <p>{{ $area['name'] }}: {{ number_format($area['percent'] * 100, 1) }}%</p>
                                                @endforeach
                                                @foreach ($summary['results'] as $result)
                                                    <p>{{ $result['name'] }}: {{ number_format($result['percent'] * 100, 1) }}%</p>
                                                @endforeach
                                            </div>
                                        </details>
                                    @else
                                        <span class="text-xs text-slate-400">Ringkasan nilai belum tersedia</span>
                                    @endif
                                </td>
                                <td class="px-2 py-4 text-center">
                                    @if ($evaluation->status === \App\Models\Evaluation::STATUS_FINAL)
                                        <a href="{{ route('evaluations.export', $evaluation) }}" aria-label="Unduh hasil {{ $evaluation->unit?->name }} dalam Excel" title="Unduh Excel" class="inline-flex h-10 w-10 items-center justify-center rounded-lg border border-emerald-200 bg-emerald-50 text-emerald-800 hover:border-emerald-300 hover:bg-emerald-100">
                                            <svg aria-hidden="true" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v12m0 0 4-4m-4 4-4-4M5 17v3h14v-3" />
                                            </svg>
                                        </a>
                                    @else
                                        <a href="{{ route('admin.index') }}#assignments" aria-label="Kelola penugasan {{ $evaluation->unit?->name }}" title="Kelola penugasan" class="inline-flex h-10 w-10 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-700 hover:border-emerald-300 hover:bg-emerald-50 hover:text-emerald-800">
                                            <svg aria-hidden="true" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.687a2.12 2.12 0 0 1 3 3l-9.193 9.193a4 4 0 0 1-1.686 1.029l-3.1.886.886-3.1a4 4 0 0 1 1.029-1.686l7.377-7.635ZM19 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2h6" />
                                            </svg>
                                        </a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-4 py-10 text-center text-slate-500">Belum ada penugasan atau lembar kerja yang mulai dikerjakan di seluruh periode.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        @endif
    </div>
    @if (auth()->user()->hasRole(\App\Models\User::ROLE_ADMIN) && $dashboardAllPeriods)
        <script>
            window.setInterval(() => {
                if (document.visibilityState === 'visible') {
                    window.location.reload();
                }
            }, 30000);
        </script>
    @endif
</x-app-layout>
