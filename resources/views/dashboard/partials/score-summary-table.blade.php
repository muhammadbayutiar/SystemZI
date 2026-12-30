@php
    $hasScores = $summary['has_scores'] ?? false;
    $scoreText = fn ($value) => $hasScores && $value !== null ? number_format((float) $value, 2) : '—';
    $percentText = fn ($value) => $hasScores && $value !== null ? number_format((float) $value * 100, 1).'%' : '—';
    $statusText = fn ($value) => $hasScores && is_string($value) && $value !== '' ? $value : '—';
@endphp

<section class="overflow-hidden rounded-lg border border-slate-200">
    <div class="border-b border-slate-100 bg-slate-50 px-4 py-3">
        <h4 class="font-semibold text-slate-800">{{ $assessmentTitle }}</h4>
    </div>
    @if (! $hasScores && ! ($showTableWhenEmpty ?? false))
        <p class="px-4 py-5 text-sm text-slate-500">{{ $emptyMessage }}</p>
    @elseif ($sheetLayout)
        <div class="overflow-x-auto">
            <table class="min-w-[900px] w-full border-collapse text-sm">
                <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">
                    <tr>
                        <th class="border border-slate-200 px-4 py-3">Area Perubahan</th>
                        <th class="border border-slate-200 px-4 py-3 text-right">Bobot</th>
                        <th class="border border-slate-200 px-4 py-3 text-right">Pemenuhan</th>
                        <th class="border border-slate-200 px-4 py-3 text-right">Reform</th>
                        <th class="border border-slate-200 px-4 py-3 text-right">Nilai</th>
                        <th class="border border-slate-200 px-4 py-3 text-right">%</th>
                        <th class="border border-slate-200 px-4 py-3">Pemenuhan Nilai Min</th>
                    </tr>
                </thead>
                <tbody>
                    <tr class="bg-indigo-100 font-bold text-slate-800">
                        <td class="border border-slate-200 px-4 py-3">{{ $sheetLayout['pengungkit_label'] }}</td>
                        <td class="border border-slate-200 px-4 py-3 text-right">{{ number_format($sheetLayout['pengungkit_weight'], 2) }}</td>
                        <td class="border border-slate-200 px-4 py-3" colspan="5"></td>
                    </tr>
                    @foreach ($sheetLayout['areas'] as $index => $area)
                        @php $areaScore = $summary['areas'][$index] ?? []; @endphp
                        <tr class="text-slate-700">
                            <td class="border border-slate-200 px-4 py-3">{{ $area['name'] }}</td>
                            <td class="border border-slate-200 px-4 py-3 text-right">{{ number_format($area['weight'], 2) }}</td>
                            <td class="border border-slate-200 px-4 py-3 text-right">{{ $scoreText($areaScore['pemenuhan'] ?? null) }}</td>
                            <td class="border border-slate-200 px-4 py-3 text-right">{{ $scoreText($areaScore['reform'] ?? null) }}</td>
                            <td class="border border-slate-200 px-4 py-3 text-right font-medium">{{ $scoreText($areaScore['score'] ?? null) }}</td>
                            <td class="border border-slate-200 px-4 py-3 text-right">{{ $percentText($areaScore['percent'] ?? null) }}</td>
                            <td class="border border-slate-200 px-4 py-3">{{ $statusText($areaScore['status'] ?? null) }}</td>
                        </tr>
                    @endforeach
                    <tr class="bg-slate-100 font-bold text-slate-800">
                        <td class="border border-slate-200 px-4 py-3">TOTAL PENGUNGKIT</td>
                        <td class="border border-slate-200 px-4 py-3 text-right">—</td>
                        <td class="border border-slate-200 px-4 py-3" colspan="2"></td>
                        <td class="border border-slate-200 px-4 py-3 text-right">{{ $scoreText($summary['total_score'] ?? null) }}</td>
                        <td class="border border-slate-200 px-4 py-3 text-right">{{ $percentText($summary['percent'] ?? null) }}</td>
                        <td class="border border-slate-200 px-4 py-3">{{ $statusText($summary['pengungkit_status'] ?? null) }}</td>
                    </tr>

                    <tr class="bg-indigo-100 font-bold text-slate-800">
                        <td class="border border-slate-200 px-4 py-3">{{ $sheetLayout['hasil_label'] }}</td>
                        <td class="border border-slate-200 px-4 py-3 text-right">{{ number_format($sheetLayout['hasil_weight'], 2) }}</td>
                        <td class="border border-slate-200 px-4 py-3" colspan="5"></td>
                    </tr>
                    @foreach ($sheetLayout['result_sections'] as $sectionIndex => $section)
                        @php $sectionScore = $summary['result_sections'][$sectionIndex] ?? []; @endphp
                        <tr class="bg-slate-50 font-semibold text-slate-800">
                            <td class="border border-slate-200 px-4 py-3">
                                {{ trim(($section['code'] ?? '').' '.$section['name']) }}
                            </td>
                            <td class="border border-slate-200 px-4 py-3 text-right">{{ number_format($section['weight'], 2) }}</td>
                            <td class="border border-slate-200 px-4 py-3" colspan="2"></td>
                            <td class="border border-slate-200 px-4 py-3 text-right">{{ $scoreText($sectionScore['score'] ?? null) }}</td>
                            <td class="border border-slate-200 px-4 py-3 text-right">{{ $percentText($sectionScore['percent'] ?? null) }}</td>
                            <td class="border border-slate-200 px-4 py-3">{{ $statusText($sectionScore['status'] ?? null) }}</td>
                        </tr>
                        @foreach ($section['items'] as $itemIndex => $item)
                            @php $itemScore = $sectionScore['items'][$itemIndex] ?? []; @endphp
                            <tr class="text-slate-700">
                                <td class="border border-slate-200 px-4 py-3 pl-8">
                                    {{ trim(($item['code'] ?? '').' '.$item['name']) }}
                                </td>
                                <td class="border border-slate-200 px-4 py-3 text-right">{{ number_format($item['weight'], 2) }}</td>
                                <td class="border border-slate-200 px-4 py-3 text-right">—</td>
                                <td class="border border-slate-200 px-4 py-3 text-right">—</td>
                                <td class="border border-slate-200 px-4 py-3 text-right">{{ $scoreText($itemScore['score'] ?? null) }}</td>
                                <td class="border border-slate-200 px-4 py-3 text-right">{{ $percentText($itemScore['percent'] ?? null) }}</td>
                                <td class="border border-slate-200 px-4 py-3">{{ $statusText($itemScore['status'] ?? null) }}</td>
                            </tr>
                        @endforeach
                    @endforeach
                    <tr class="bg-slate-100 font-bold text-slate-800">
                        <td class="border border-slate-200 px-4 py-3">TOTAL HASIL</td>
                        <td class="border border-slate-200 px-4 py-3 text-right">—</td>
                        <td class="border border-slate-200 px-4 py-3" colspan="2"></td>
                        <td class="border border-slate-200 px-4 py-3 text-right">{{ $scoreText($summary['result_score'] ?? null) }}</td>
                        <td class="border border-slate-200 px-4 py-3 text-right">{{ $percentText($summary['result_percent'] ?? null) }}</td>
                        <td class="border border-slate-200 px-4 py-3">{{ $statusText($summary['result_status'] ?? $summary['hasil_status'] ?? null) }}</td>
                    </tr>
                    <tr class="bg-indigo-700 font-bold text-white">
                        <td class="border border-indigo-800 px-4 py-3" colspan="4">NILAI EVALUASI REFORMASI BIROKRASI</td>
                        <td class="border border-indigo-800 px-4 py-3 text-right">{{ $scoreText($summary['final_score'] ?? null) }}</td>
                        <td class="border border-indigo-800 px-4 py-3 text-right">—</td>
                        <td class="border border-indigo-800 px-4 py-3">{{ $statusText($summary['final_status'] ?? null) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    @endif
</section>
