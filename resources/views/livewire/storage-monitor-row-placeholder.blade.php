@php
    use Filament\Support\Enums\IconSize;
    use Filament\Support\Icons\Heroicon;
    use function Filament\Support\generate_icon_html;
    use function Filament\Support\get_color_css_variables;

    $icon = generate_icon_html($disk['icon'] ?? Heroicon::OutlinedServer, size: IconSize::TwoExtraLarge);
    $label = $disk['label'] ?? null;
    $path = $disk['path'] ?? null;
@endphp

<div @class([
    'fi-storage-monitor-item',
    'fi-compact-inline' => $compact,
]) aria-busy="true">
    @unless ($compact)
        <div class="fi-storage-monitor-icon" style="{{ get_color_css_variables($disk['color'] ?? 'primary', [300, 400]) }}">
            {{ $icon }}
        </div>
    @endunless

    <div class="fi-storage-monitor-content">
        @if ($compact)
            <div class="fi-storage-monitor-identity">
                <span class="fi-storage-monitor-label">{{ $label ?? '' }}</span>
                <span class="fi-storage-monitor-skeleton fi-storage-monitor-skeleton-compact"></span>
            </div>

            <div class="fi-storage-monitor-progress-wrapper">
                <div class="fi-storage-monitor-progress-bg">
                    <span class="fi-storage-monitor-skeleton fi-storage-monitor-skeleton-bar"></span>
                </div>

                <span class="fi-storage-monitor-skeleton fi-storage-monitor-skeleton-percentage"></span>
            </div>
        @else
            <div class="fi-storage-monitor-meta">
                <div class="fi-storage-monitor-identity">
                    <span class="fi-storage-monitor-label">{{ $label ?? '' }}</span>
                    @if ($path !== null)
                        <x-filament-storage-monitor::path
                            :path="$path"
                            :path-start="$disk['pathStart'] ?? null"
                            :path-end="$disk['pathEnd'] ?? null"
                            :truncate-path="$truncate"
                        />
                    @endif
                </div>

                <span class="fi-storage-monitor-skeleton fi-storage-monitor-skeleton-percentage"></span>
            </div>

            <div class="fi-storage-monitor-progress-container">
                <div class="fi-storage-monitor-progress-bg">
                    <span class="fi-storage-monitor-skeleton fi-storage-monitor-skeleton-bar"></span>
                </div>
            </div>

            <div class="fi-storage-monitor-details">
                <span class="fi-storage-monitor-skeleton fi-storage-monitor-skeleton-text"></span>
                <span class="fi-storage-monitor-skeleton fi-storage-monitor-skeleton-text"></span>
            </div>
        @endif
    </div>

    <span class="fi-storage-monitor-sr-only">
        {{ __('filament-storage-monitor::plugin.labels.calculating') }}
    </span>
</div>
