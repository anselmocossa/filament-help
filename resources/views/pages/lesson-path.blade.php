@if (count($data['items']))
    <nav class="fi-help-path" aria-label="{{ __('filament-help::help.lesson.path') }}" data-help-path>
        <h2 class="fi-help-section-title">{{ __('filament-help::help.lesson.path') }}</h2>
        <p class="fi-help-path-course">{{ $data['course']['title'] ?? '' }}</p>
        <p class="fi-help-path-count" data-help-path-count>{{ __('filament-help::help.lesson.count', ['seen' => $data['seenCount'], 'total' => count($data['items'])]) }}</p>

        <ol class="fi-help-path-list">
            @foreach ($data['items'] as $index => $item)
                <li>
                    <a
                        class="fi-help-path-item @if ($item['current']) is-current @endif @if ($item['seen']) is-seen @endif"
                        href="{{ $item['url'] }}"
                        data-help-path-item="{{ $item['path'] }}"
                        @if ($item['current']) aria-current="page" @endif
                        @if ($item['external']) target="_blank" rel="noopener" @else wire:navigate @endif
                    >
                        <span class="fi-help-path-mark">
                            <span class="fi-help-path-number">{{ $index + 1 }}</span>
                            <span class="fi-help-path-check">@include('filament-help::icon', ['name' => 'check'])</span>
                        </span>
                        <span class="fi-help-path-text">
                            <span class="fi-help-path-title">{{ $item['title'] }}</span>
                            <span class="fi-help-path-time">{{ $item['current'] ? __('filament-help::help.lesson.now') : $item['duration'] }}</span>
                        </span>
                    </a>
                </li>
            @endforeach
        </ol>
    </nav>
@endif

<div class="fi-help-path-note">
    <strong>{{ __('filament-help::help.lesson.saved_title') }}</strong>
    {{ __('filament-help::help.lesson.saved_text') }}
</div>
