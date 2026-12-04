@php
    $article = $this->getArticle();
    $rendered = $this->getRendered();
    $lesson = $this->getLesson();
    $data = $lesson ? $this->getLessonData() : null;
    $branch = $lesson ? [] : $this->getTree()->branch($article->path);
    $crumbs = $this->getCrumbs();
    $neighbours = $this->getNeighbours();
    $isPublic = $article->isPublic();
    $config = json_encode($this->getDocConfig(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    $hasIndex = count($branch) > 0;
    $asideName = $lesson ? __('filament-help::help.article.name_path') : __('filament-help::help.article.name_on_this_page');
    $product = \Filament\Facades\Filament::getCurrentPanel()->getPlugin(\Filament\Help\FilamentHelpPlugin::ID)->getProductName();
    $lessonNumber = $data ? (int) array_search(true, array_column($data['items'], 'current'), true) + 1 : 0;
@endphp

<x-filament-panels::page>
    <div
        class="fi-help-doc"
        data-help-doc
        data-help-doc-config="{{ $config }}"
        data-index="{{ $hasIndex ? 'open' : 'none' }}"
        data-aside="open"
        @if ($lesson) data-lesson @endif
    >
        <div class="fi-help-bars" data-help-bars>
            <nav class="fi-help-crumbs" aria-label="{{ __('filament-help::help.article.breadcrumbs') }}">
                @foreach ($crumbs as $i => $crumb)
                    @php $last = $i === count($crumbs) - 1 @endphp
                    <span class="fi-help-crumb">
                        @if ($i > 0)
                            @include('filament-help::doc-icon', ['name' => 'chevron-right', 'class' => 'fi-help-crumb-sep'])
                        @endif
                        @if (filled($crumb['url']) && ! $last)
                            <a href="{{ $crumb['url'] }}" @if ($crumb['external']) target="_blank" rel="noopener" @else wire:navigate @endif>{{ $crumb['name'] }}</a>
                        @else
                            <span @if ($last) aria-current="page" class="is-last" @endif>{{ $crumb['name'] }}</span>
                        @endif
                    </span>
                @endforeach
            </nav>

            <div class="fi-help-toolbar">
                <div class="fi-help-grid">
                    @if ($hasIndex)
                        <div class="fi-help-toolbar-index">
                            <button type="button" class="fi-help-arrow" data-help-column="index" aria-expanded="true" aria-controls="fi-help-index" data-name="{{ __('filament-help::help.article.name_index') }}" title="{{ __('filament-help::help.article.close', ['name' => __('filament-help::help.article.name_index')]) }}" aria-label="{{ __('filament-help::help.article.close', ['name' => __('filament-help::help.article.name_index')]) }}">
                                @include('filament-help::doc-icon', ['name' => 'chevrons-left', 'class' => 'is-open'])
                                @include('filament-help::doc-icon', ['name' => 'chevrons-right', 'class' => 'is-closed'])
                            </button>
                        </div>
                    @endif

                    <div class="fi-help-toolbar-main">
                        @if (! $lesson)
                            <div class="fi-help-actions">
                                <button type="button" class="fi-help-act" data-help-act="link">
                                    <span data-help-icon="idle">@include('filament-help::doc-icon', ['name' => 'link'])</span>
                                    <span data-help-icon="done" hidden>@include('filament-help::doc-icon', ['name' => 'check'])</span>
                                    <span class="fi-help-act-label" data-label>{{ __('filament-help::help.article.copy_link') }}</span>
                                </button>
                                <button type="button" class="fi-help-act" data-help-act="share">
                                    <span data-help-icon="idle">@include('filament-help::doc-icon', ['name' => 'share'])</span>
                                    <span data-help-icon="done" hidden>@include('filament-help::doc-icon', ['name' => 'check'])</span>
                                    <span class="fi-help-act-label" data-label>{{ __('filament-help::help.article.share') }}</span>
                                </button>
                                <div class="fi-help-menu-wrap">
                                    <button type="button" class="fi-help-act" data-help-act="download" aria-haspopup="menu" aria-expanded="false">
                                        <span data-help-icon="idle">@include('filament-help::doc-icon', ['name' => 'download'])</span>
                                        <span data-help-icon="done" hidden>@include('filament-help::doc-icon', ['name' => 'check'])</span>
                                        <span class="fi-help-act-label" data-label>{{ __('filament-help::help.article.download') }}</span>
                                        @include('filament-help::doc-icon', ['name' => 'chevron-down', 'class' => 'fi-help-act-caret'])
                                    </button>
                                    <div class="fi-help-menu" role="menu" data-help-menu hidden>
                                        <button type="button" role="menuitem" class="fi-help-menu-item" data-help-opt="pdf">
                                            @include('filament-help::doc-icon', ['name' => 'file-text'])
                                            <span><span class="fi-help-menu-title">{{ __('filament-help::help.article.pdf') }}</span><span class="fi-help-menu-help">{{ __('filament-help::help.article.pdf_help') }}</span></span>
                                        </button>
                                        @if ($isPublic)
                                            <button type="button" role="menuitem" class="fi-help-menu-item" data-help-opt="markdown">
                                                @include('filament-help::doc-icon', ['name' => 'file-down'])
                                                <span><span class="fi-help-menu-title">{{ __('filament-help::help.article.markdown') }}</span><span class="fi-help-menu-help">{{ __('filament-help::help.article.markdown_help') }}</span></span>
                                            </button>
                                            <button type="button" role="menuitem" class="fi-help-menu-item" data-help-opt="text">
                                                @include('filament-help::doc-icon', ['name' => 'clipboard-copy'])
                                                <span><span class="fi-help-menu-title">{{ __('filament-help::help.article.copy_text') }}</span><span class="fi-help-menu-help">{{ __('filament-help::help.article.copy_text_help') }}</span></span>
                                            </button>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @endif

                        <span class="fi-help-toolbar-aside">
                            <button type="button" class="fi-help-arrow" data-help-column="aside" aria-expanded="true" aria-controls="fi-help-aside" data-name="{{ $asideName }}" title="{{ __('filament-help::help.article.close', ['name' => $asideName]) }}" aria-label="{{ __('filament-help::help.article.close', ['name' => $asideName]) }}">
                                @include('filament-help::doc-icon', ['name' => 'chevrons-right', 'class' => 'is-open'])
                                @include('filament-help::doc-icon', ['name' => 'chevrons-left', 'class' => 'is-closed'])
                            </button>
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <div class="fi-help-grid fi-help-body">
            @if ($hasIndex)
                <aside id="fi-help-index" class="fi-help-index">
                    <div class="fi-help-sticky fi-help-index-in">
                        <span class="fi-help-col-title fi-help-index-title">{{ __('filament-help::help.article.index') }}</span>
                        <nav aria-label="{{ __('filament-help::help.article.index_of', ['product' => $product]) }}" class="fi-help-tree">
                            <ul>
                                @foreach ($branch as $node)
                                    @include('filament-help::pages.tree-node', ['node' => $node, 'path' => $article->path, 'page' => $this])
                                @endforeach
                            </ul>
                        </nav>
                    </div>
                </aside>
            @endif

            <article class="fi-help-article">
                {{-- Only in the PDF and on paper: where the article comes from. --}}
                <p class="fi-help-print-origin">{{ \Filament\Facades\Filament::getBrandName() }} · {{ request()->getHttpHost() }}{{ request()->getPathInfo() }}</p>

                @if ($lesson)
                    @include('filament-help::pages.lesson-player', ['lesson' => $lesson, 'data' => $data])

                    <p class="fi-help-meta fi-help-meta-lesson">
                        {{ __('filament-help::help.article.lesson_of', ['n' => $lessonNumber, 'm' => count($data['items'])]) }}
                        @if ($lesson->course) &middot; {{ $lesson->course['title'] }} @endif
                        @if ($lesson->duration) &middot; {{ $lesson->duration }} @endif
                        @if ($article->acesso === 'conta') <span class="fi-help-account">{{ __('filament-help::help.article.with_account') }}</span> @endif
                    </p>
                    <h1 class="fi-help-title fi-help-title-lesson">{{ $article->title }}</h1>
                @else
                    <h1 class="fi-help-title">{{ $article->title }}</h1>
                    <p class="fi-help-meta">
                        {{ $this->getMeta() }}
                        @if ($article->acesso === 'conta') <span class="fi-help-account">{{ __('filament-help::help.article.with_account') }}</span> @endif
                    </p>
                @endif

                @if (filled($article->aviso))
                    <div role="note" class="fi-help-notice">
                        @include('filament-help::doc-icon', ['name' => 'info'])
                        <span>{{ $article->aviso }}</span>
                    </div>
                @endif

                <div class="fi-help-typeset">{{ $rendered['html'] }}</div>

                @if ($neighbours['previous'] || $neighbours['next'])
                    <nav class="fi-help-neighbours" aria-label="{{ __($lesson ? 'filament-help::help.article.neighbours_lesson' : 'filament-help::help.article.neighbours') }}">
                        @if ($neighbours['previous'])
                            <a href="{{ $neighbours['previous']['url'] }}" @if ($neighbours['previous']['external']) target="_blank" rel="noopener" @else wire:navigate @endif>
                                <span class="fi-help-neighbour-label">{{ __('filament-help::help.article.previous') }}</span>
                                <span class="fi-help-neighbour-title">{{ $neighbours['previous']['title'] }}</span>
                            </a>
                        @else
                            <span></span>
                        @endif
                        @if ($neighbours['next'])
                            <a class="is-next" href="{{ $neighbours['next']['url'] }}" @if ($neighbours['next']['external']) target="_blank" rel="noopener" @else wire:navigate @endif>
                                <span class="fi-help-neighbour-label">{{ __('filament-help::help.article.next') }}</span>
                                <span class="fi-help-neighbour-title">{{ $neighbours['next']['title'] }}</span>
                            </a>
                        @endif
                    </nav>
                @endif
            </article>

            <aside id="fi-help-aside" class="fi-help-aside">
                <div class="fi-help-sticky fi-help-aside-in">
                    @if ($lesson)
                        @include('filament-help::pages.lesson-path', ['lesson' => $lesson, 'data' => $data])
                    @else
                        @if (count($rendered['toc']))
                            <nav aria-label="{{ __('filament-help::help.article.on_this_page') }}" class="fi-help-toc" data-help-toc>
                                <span class="fi-help-col-title">{{ __('filament-help::help.article.on_this_page') }}</span>
                                <div class="fi-help-toc-list" data-help-toc-list>
                                    @foreach ($rendered['toc'] as $item)
                                        <a href="#{{ $item['id'] }}" data-level="{{ $item['level'] }}" data-id="{{ $item['id'] }}">{{ $item['text'] }}</a>
                                    @endforeach
                                </div>
                            </nav>
                        @endif

                        <div class="fi-help-vote" data-help-vote>
                            <span class="fi-help-vote-title">{{ __('filament-help::help.article.useful') }}</span>
                            <div class="fi-help-vote-row" data-help-vote-state="question">
                                <button type="button" data-help-vote-value="1">{{ __('filament-help::help.article.yes') }}</button>
                                <button type="button" data-help-vote-value="0">{{ __('filament-help::help.article.no') }}</button>
                            </div>
                            <form class="fi-help-vote-form" data-help-vote-state="comment" hidden>
                                <label for="fi-help-vote-comment">{{ __('filament-help::help.article.missing') }}</label>
                                <textarea id="fi-help-vote-comment" rows="3" maxlength="1000"></textarea>
                                <button type="submit" class="fi-help-vote-send">{{ __('filament-help::help.article.send') }}</button>
                            </form>
                            <p class="fi-help-vote-note" data-help-vote-state="thanks" hidden>
                                <span data-help-vote-thanks="1" hidden>{{ __('filament-help::help.article.thanks_yes') }}</span>
                                <span data-help-vote-thanks="0" hidden>{{ __('filament-help::help.article.thanks_no') }}</span>
                            </p>
                            <p class="fi-help-vote-note" data-help-vote-state="error" hidden>{{ __('filament-help::help.article.vote_failed') }}</p>
                        </div>
                    @endif
                </div>
            </aside>
        </div>
    </div>
</x-filament-panels::page>
