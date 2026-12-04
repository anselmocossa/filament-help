@php
    $json = json_encode($config, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
@endphp

<div class="fi-help-ui" data-help-root data-help-screen="{{ $screen }}">
    <script type="application/json" data-help-payload>{!! $json !!}</script>

    <div class="fi-help-banner" data-help-banner role="status" hidden>
        <span>{{ __('filament-help::help.banner.text') }}</span>
        <button type="button" class="fi-help-banner-exit" data-help-exit-mode>{{ __('filament-help::help.banner.exit') }}</button>
    </div>

    <div class="fi-help-backdrop" data-help-backdrop hidden></div>

    <aside
        class="fi-help-panel"
        data-help-panel
        role="dialog"
        aria-modal="true"
        aria-labelledby="fi-help-panel-title"
        hidden
    >
        <header class="fi-help-panel-header">
            <div>
                <h2 id="fi-help-panel-title" class="fi-help-panel-title">{{ __('filament-help::help.panel.title') }}</h2>
                <p class="fi-help-panel-screen" data-help-screen-label></p>
            </div>
            <button type="button" class="fi-help-icon-button" data-help-close aria-label="{{ __('filament-help::help.panel.close') }}">
                <span aria-hidden="true">&times;</span>
            </button>
        </header>

        <div class="fi-help-panel-body">
            <input
                type="search"
                class="fi-help-search"
                data-help-search
                placeholder="{{ __('filament-help::help.panel.search') }}"
                aria-label="{{ __('filament-help::help.panel.search_label') }}"
                autocomplete="off"
            >

            @if ($hasHotspots || count($tours))
                <div class="fi-help-actions">
                    @if ($hasHotspots)
                        <button type="button" class="fi-help-action" data-help-start-mode>
                            <span class="fi-help-action-dot" aria-hidden="true">?</span>
                            {{ __('filament-help::help.panel.help_mode') }}
                        </button>
                    @endif

                    @if (count($tours))
                        <button type="button" class="fi-help-action" data-help-start-tour aria-expanded="false">
                            <span class="fi-help-action-dot" aria-hidden="true">&#9654;</span>
                            {{ __('filament-help::help.panel.tour') }}
                        </button>
                    @endif
                </div>

                @if (count($tours) > 1)
                    <ul class="fi-help-tour-choices" data-help-tour-choices hidden>
                        @foreach ($tours as $index => $tour)
                            <li><button type="button" data-help-tour-choice="{{ $index }}">{{ $tour['title'] }}</button></li>
                        @endforeach
                    </ul>
                @endif
            @endif

            <div data-help-topics>
                <h3 class="fi-help-section-title">{{ __('filament-help::help.panel.on_screen') }}</h3>

                @forelse ($topics as $topic)
                    @include('filament-help::topic', ['topic' => $topic])
                @empty
                    <p class="fi-help-empty">{{ __('filament-help::help.panel.empty') }}</p>
                @endforelse

                @if (count($related))
                    <h3 class="fi-help-section-title">{{ __('filament-help::help.panel.related') }}</h3>

                    <ul class="fi-help-related">
                        @foreach ($related as $item)
                            <li>
                                <a href="{{ $item['url'] }}" @if ($item['external']) target="_blank" rel="noopener" @else wire:navigate @endif>{{ $item['title'] }}</a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            <div data-help-results hidden>
                <h3 class="fi-help-section-title">{{ __('filament-help::help.panel.results') }}</h3>
                <div data-help-results-list></div>
            </div>
        </div>

        <footer class="fi-help-panel-footer">
            {{ __('filament-help::help.panel.source', ['name' => $sourceName]) }}
        </footer>
    </aside>
</div>
