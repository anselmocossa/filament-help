@php
    $current = $path;
@endphp
@if ($node['type'] === 'separator')
    <li class="fi-help-tree-separator">{{ $node['title'] }}</li>
@elseif ($node['type'] === 'page')
    @php $link = $page->nodeLink($node) @endphp
    <li>
        <a
            class="fi-help-tree-link @if ($node['path'] === $current) is-current @endif"
            href="{{ $link['url'] }}"
            @if ($node['path'] === $current) aria-current="page" @endif
            @if ($link['external']) target="_blank" rel="noopener" @else wire:navigate @endif
        >{{ $node['title'] }}</a>
    </li>
@else
    @php
        $active = \Filament\Help\Support\Tree::contains($node, $current);
        $own = ($node['index']['path'] ?? null) === $current;
    @endphp
    <li data-help-folder data-open="{{ $active ? 'true' : 'false' }}">
        @if ($node['index'])
            @php $link = $page->nodeLink($node['index']) @endphp
            <div class="fi-help-tree-folder @if ($own) is-current @elseif ($active) is-active @endif">
                <button type="button" class="fi-help-tree-toggle" data-help-toggle aria-expanded="{{ $active ? 'true' : 'false' }}" aria-label="{{ __($active ? 'filament-help::help.article.close' : 'filament-help::help.article.open', ['name' => $node['title']]) }}" data-label-open="{{ __('filament-help::help.article.open', ['name' => $node['title']]) }}" data-label-close="{{ __('filament-help::help.article.close', ['name' => $node['title']]) }}">
                    @include('filament-help::doc-icon', ['name' => 'chevron-down', 'class' => 'is-open'])
                    @include('filament-help::doc-icon', ['name' => 'chevron-right', 'class' => 'is-closed'])
                </button>
                <a
                    href="{{ $link['url'] }}"
                    class="fi-help-tree-folder-link"
                    @if ($own) aria-current="page" @endif
                    @if ($link['external']) target="_blank" rel="noopener" @else wire:navigate @endif
                >{{ $node['title'] }}</a>
            </div>
        @else
            <button type="button" class="fi-help-tree-folder fi-help-tree-folder-button @if ($active) is-active @endif" data-help-toggle aria-expanded="{{ $active ? 'true' : 'false' }}">
                @include('filament-help::doc-icon', ['name' => 'chevron-down', 'class' => 'is-open'])
                @include('filament-help::doc-icon', ['name' => 'chevron-right', 'class' => 'is-closed'])
                {{ $node['title'] }}
            </button>
        @endif
        <ul class="fi-help-tree-children" @if (! $active) hidden @endif>
            @foreach ($node['children'] as $child)
                @include('filament-help::pages.tree-node', ['node' => $child, 'path' => $current, 'page' => $page])
            @endforeach
        </ul>
    </li>
@endif
