@php
    $isError = array_key_exists('error', $disk);
    $component = match (true) {
        $compact && $isError => 'compact-error-disk',
        $compact => 'compact-disk',
        $isError => 'error-disk',
        default => 'disk',
    };
@endphp

<x-dynamic-component
    :component="'filament-storage-monitor::'.$component"
    :$disk
    :truncate-path="$truncate"
/>
