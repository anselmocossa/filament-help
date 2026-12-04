<details class="fi-help-topic">
    <summary class="fi-help-topic-title">{{ $topic['title'] }}</summary>

    <div class="fi-help-topic-body">
        @if (filled($topic['description']))
            <p>{{ $topic['description'] }}</p>
        @endif

        <a
            class="fi-help-link"
            href="{{ $topic['url'] }}"
            @if ($topic['external']) target="_blank" rel="noopener" @else wire:navigate @endif
        >{{ __('filament-help::help.panel.read_more') }} &rarr;</a>
    </div>
</details>
