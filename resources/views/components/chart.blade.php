@props([
    'id',
    'type' => 'line',
    'labels' => [],
    'datasets' => [],
    'height' => 320,
    'title' => null,
])

<div
    x-data="chartWidget"
    data-chart-id="{{ $id }}"
    data-chart-type="{{ $type }}"
    data-chart-labels="{{ json_encode($labels) }}"
    data-chart-datasets="{{ json_encode($datasets) }}"
    data-chart-title="{{ $title }}"
>
    <div wire:ignore class="relative w-full" style="height: {{ $height }}px">
        <canvas id="{{ $id }}" role="img" aria-label="{{ $title ?? __('Graphique') }}"></canvas>
    </div>
</div>
