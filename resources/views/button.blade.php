<x-filament::icon-button
    icon="heroicon-o-question-mark-circle"
    icon-size="lg"
    color="gray"
    :label="__('filament-help::help.button')"
    class="fi-help-trigger"
    data-help-trigger
    data-help="{{ $tag ?? 'app.topbar.help' }}"
    aria-haspopup="dialog"
    aria-expanded="false"
/>
