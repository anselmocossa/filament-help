@php
    $config = json_encode($data['config'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    $state = $data['state'];
@endphp

<div class="fi-help-lesson" data-help-lesson data-help-lesson-config="{{ $config }}">
    <div class="fi-help-player">
        @if ($data['video'])
            <video
                class="fi-help-player-video"
                src="{{ $data['video'] }}"
                @if ($data['poster']) poster="{{ $data['poster'] }}" @endif
                controls
                preload="metadata"
                playsinline
                aria-label="{{ __('filament-help::help.lesson.video_label', ['title' => $lesson->title]) }}"
                data-help-video
            ></video>
        @endif
        <p class="fi-help-player-error" data-help-video-error role="alert" @if ($data['video']) hidden @endif>{{ __('filament-help::help.lesson.failed') }}</p>
    </div>

    <div class="fi-help-lesson-bar">
        <span class="fi-help-lesson-status" data-help-lesson-status>
            {{ $lesson->duration }}@if ($state['percentage'] > 0 && ! $state['seen']) &middot; {{ __('filament-help::help.lesson.watched', ['percentage' => $state['percentage']]) }}@endif
        </span>

        <span class="fi-help-lesson-actions">
            <span class="fi-help-badge" data-help-seen-badge @if (! $state['seen']) hidden @endif>@include('filament-help::icon', ['name' => 'check']){{ __('filament-help::help.lesson.seen') }}</span>
            <button type="button" class="fi-help-button" data-help-mark @if ($state['seen']) hidden @endif>@include('filament-help::icon', ['name' => 'check']){{ __('filament-help::help.lesson.mark_seen') }}</button>
            @if ($data['next'])
                <a
                    class="fi-help-button fi-help-button-primary"
                    data-help-next
                    href="{{ $data['next']['url'] }}"
                    @if ($data['next']['external']) target="_blank" rel="noopener" @else wire:navigate @endif
                >{{ __('filament-help::help.lesson.next') }} &rsaquo;</a>
            @endif
        </span>
    </div>
</div>
