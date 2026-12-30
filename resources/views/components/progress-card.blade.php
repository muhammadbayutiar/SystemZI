@props(['title', 'value'])
<div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
    <div class="mb-3 flex items-center justify-between">
        <p class="text-sm font-medium text-slate-700">{{ $title }}</p>
        <span class="text-sm font-semibold text-slate-900">{{ $value }}%</span>
    </div>
    <div class="h-2 overflow-hidden rounded-full bg-slate-100">
        <div class="h-full rounded-full bg-indigo-600" style="width: {{ $value }}%"></div>
    </div>
</div>
