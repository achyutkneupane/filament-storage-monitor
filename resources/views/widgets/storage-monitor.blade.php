<x-filament-widgets::widget>
    <x-filament::section collapsible>
        <x-slot name="heading">
            {{ __('filament-storage-monitor::plugin.title') }}
        </x-slot>

        <div @class([
            'fi-storage-monitor-list',
            'fi-compact-list' => $isCompact,
            'fi-truncate-path-list' => $truncatePath,
        ])>
            @foreach($items as $item)
                <livewire:storage-monitor-row
                    :kind="$item['kind']"
                    :index="$item['index']"
                    :truncate="$truncatePath"
                    :compact="$isCompact"
                    :key="$item['kind'].'-'.$item['index']"
                    lazy
                />
            @endforeach
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
