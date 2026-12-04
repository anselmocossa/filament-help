@php
    $json = json_encode($config, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    $share = fn (string $title, string $url): string => 'mailto:?subject='.rawurlencode($title).'&body='.rawurlencode(url($url));
    $here = request()->url();
@endphp

<div class="fi-help-ui" data-help-root data-help-screen="{{ $screen }}">
    <script type="application/json" data-help-payload>{!! $json !!}</script>

    <aside class="fi-help-panel" data-help-panel aria-label="{{ __('filament-help::help.panel.title') }}" hidden>
        <div class="fi-help-content" data-help-content>
            <section class="fi-help-tab" data-help-tab="topics">
                <h2 class="fi-help-title">{{ __('filament-help::help.panel.title') }}</h2>

                <div class="fi-help-search-wrap">
                    <input
                        type="search"
                        class="fi-help-search"
                        data-help-search
                        placeholder="{{ __('filament-help::help.panel.search') }}"
                        aria-label="{{ __('filament-help::help.panel.search') }}"
                        autocomplete="off"
                    >
                </div>

                @if ($article)
                    <div class="fi-help-section">
                        <a
                            class="fi-help-outline-button"
                            data-help-article
                            href="{{ $article['url'] }}"
                            @if ($article['external']) target="_blank" rel="noopener" @else wire:navigate @endif
                        >{{ __('filament-help::help.panel.what_is_this') }}</a>
                    </div>
                @endif

                <div class="fi-help-scroll">
                    <ul class="fi-help-list" data-help-list></ul>
                    <p class="fi-help-empty" data-help-empty hidden>{{ __('filament-help::help.panel.empty') }}</p>
                </div>
            </section>

            <section class="fi-help-tab" data-help-tab="learning" hidden>
                <h2 class="fi-help-title">{{ __('filament-help::help.panel.learning') }}</h2>

                <div class="fi-help-scroll">
                    @if ($learningCenterUrl)
                        <div class="fi-help-section">
                            <a class="fi-help-outline-button" href="{{ $learningCenterUrl }}" target="_blank" rel="noopener">{{ __('filament-help::help.panel.learning_center') }}</a>
                        </div>
                    @endif

                    @if ($communityUrl)
                        <div class="fi-help-section">
                            <a class="fi-help-outline-button" href="{{ $communityUrl }}" target="_blank" rel="noopener">{{ __('filament-help::help.panel.community') }}</a>
                        </div>
                    @endif

                    <ul class="fi-help-cards">
                        @foreach ($tours as $index => $tour)
                            <li class="fi-help-card" data-help-card>
                                <button type="button" class="fi-help-card-main" data-help-tour-choice="{{ $index }}">
                                    <span class="fi-help-card-title">@include('filament-help::icon', ['name' => 'tour'])<span>{{ $tour['title'] }}</span></span>
                                </button>
                                <a class="fi-help-card-share" href="{{ $share($tour['title'], $here) }}" aria-label="{{ __('filament-help::help.panel.share') }}" title="{{ __('filament-help::help.panel.share') }}">@include('filament-help::icon', ['name' => 'envelope'])</a>
                            </li>
                        @endforeach

                        @foreach ($lessons as $item)
                            <li class="fi-help-card" data-help-card data-help-lesson-card>
                                <a
                                    class="fi-help-card-main"
                                    href="{{ $item['url'] }}"
                                    @if ($item['external']) target="_blank" rel="noopener" @else wire:navigate @endif
                                >
                                    <span class="fi-help-card-title">@include('filament-help::icon', ['name' => 'play'])<span>{{ $item['title'] }}</span></span>
                                    @if (filled($item['description']))
                                        <span class="fi-help-card-text">{{ $item['description'] }}</span>
                                    @endif
                                </a>
                                <span class="fi-help-card-meta">
                                    @if (filled($item['duration']))
                                        <span data-help-lesson-duration>{{ $item['duration'] }}</span>
                                    @endif
                                    @if ($item['seen'])
                                        <span class="fi-help-card-seen" data-help-lesson-seen title="{{ __('filament-help::help.lesson.seen') }}">@include('filament-help::icon', ['name' => 'check'])<span class="fi-help-sr">{{ __('filament-help::help.lesson.seen') }}</span></span>
                                    @endif
                                </span>
                                <a class="fi-help-card-share" href="{{ $share($item['title'], $item['url']) }}" aria-label="{{ __('filament-help::help.panel.share') }}" title="{{ __('filament-help::help.panel.share') }}">@include('filament-help::icon', ['name' => 'envelope'])</a>
                            </li>
                        @endforeach

                        @foreach ($articles as $item)
                            <li class="fi-help-card" data-help-card>
                                <a
                                    class="fi-help-card-main"
                                    href="{{ $item['url'] }}"
                                    @if ($item['external']) target="_blank" rel="noopener" @else wire:navigate @endif
                                >
                                    <span class="fi-help-card-title">@include('filament-help::icon', ['name' => 'document'])<span>{{ $item['title'] }}</span></span>
                                    @if (filled($item['description']))
                                        <span class="fi-help-card-text">{{ $item['description'] }}</span>
                                    @endif
                                </a>
                                <a class="fi-help-card-share" href="{{ $share($item['title'], $item['url']) }}" aria-label="{{ __('filament-help::help.panel.share') }}" title="{{ __('filament-help::help.panel.share') }}">@include('filament-help::icon', ['name' => 'envelope'])</a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </section>
        </div>

        <nav class="fi-help-rail" aria-label="{{ __('filament-help::help.panel.title') }}">
            <button type="button" class="fi-help-rail-button" data-help-close aria-label="{{ __('filament-help::help.panel.close') }}" title="{{ __('filament-help::help.panel.close') }}">@include('filament-help::icon', ['name' => 'x'])</button>
            <button type="button" class="fi-help-rail-button fi-help-rail-tab" data-help-tab-button="topics" aria-label="{{ __('filament-help::help.panel.title') }}" title="{{ __('filament-help::help.panel.title') }}">@include('filament-help::icon', ['name' => 'chat'])</button>
            <button type="button" class="fi-help-rail-button fi-help-rail-tab" data-help-tab-button="learning" aria-label="{{ __('filament-help::help.panel.learning') }}" title="{{ __('filament-help::help.panel.learning') }}">@include('filament-help::icon', ['name' => 'cap'])</button>
            <span class="fi-help-rail-spacer"></span>
            <button type="button" class="fi-help-rail-button fi-help-rail-collapse" data-help-collapse aria-label="{{ __('filament-help::help.panel.collapse') }}" title="{{ __('filament-help::help.panel.collapse') }}">
                <span data-help-collapse-icon="collapse">@include('filament-help::icon', ['name' => 'collapse'])</span>
                <span data-help-collapse-icon="expand" hidden>@include('filament-help::icon', ['name' => 'expand'])</span>
            </button>
        </nav>
    </aside>
</div>
