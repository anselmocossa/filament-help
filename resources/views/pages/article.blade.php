@php
    $article = $this->getArticle();
    $rendered = $this->getRendered();
    $related = $this->getRelated();
    $lesson = $this->getLesson();
    $data = $lesson ? $this->getLessonData() : null;
@endphp

<x-filament-panels::page>
    <div class="fi-help-article">
        <article class="fi-help-article-main">
            @if ($article->updated)
                <p class="fi-help-article-meta">{{ __('filament-help::help.article.updated', ['date' => $article->updated]) }}</p>
            @endif

            @if (filled($article->description))
                <p class="fi-help-article-lead">{{ $article->description }}</p>
            @endif

            @if ($lesson)
                @include('filament-help::pages.lesson-player', ['lesson' => $lesson, 'data' => $data])
            @endif

            <div class="fi-help-prose">{{ $rendered['html'] }}</div>

            <p class="fi-help-article-back">
                <a href="{{ filament()->getUrl() }}" class="fi-help-link" onclick="if (window.history.length > 1) { window.history.back(); return false; }">&larr; {{ __('filament-help::help.article.back') }}</a>
            </p>
        </article>

        <aside class="fi-help-article-side">
            @if ($lesson)
                @include('filament-help::pages.lesson-path', ['lesson' => $lesson, 'data' => $data])
            @endif

            @if (count($rendered['toc']))
                <nav aria-label="{{ __('filament-help::help.article.on_this_page') }}">
                    <h2 class="fi-help-section-title">{{ __('filament-help::help.article.on_this_page') }}</h2>
                    <ul class="fi-help-toc">
                        @foreach ($rendered['toc'] as $item)
                            <li class="fi-help-toc-level-{{ $item['level'] }}"><a href="#{{ $item['id'] }}">{{ $item['text'] }}</a></li>
                        @endforeach
                    </ul>
                </nav>
            @endif

            @if (count($related))
                <nav aria-label="{{ __('filament-help::help.article.related') }}">
                    <h2 class="fi-help-section-title">{{ __('filament-help::help.article.related') }}</h2>
                    <ul class="fi-help-related">
                        @foreach ($related as $item)
                            <li><a href="{{ $this->linkTo($item) }}" wire:navigate>{{ $item->title }}</a></li>
                        @endforeach
                    </ul>
                </nav>
            @endif
        </aside>
    </div>
</x-filament-panels::page>
