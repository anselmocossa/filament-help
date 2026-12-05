<?php

namespace Filament\Help\Support;

/**
 * A guided tour: the steps of one screen, read from a file with `tipo: visita`.
 */
class Tour
{
    /**
     * @param  array<int, array{target: string, title: string, text: string, always?: bool}>  $steps
     */
    public function __construct(
        public readonly string $path,
        public readonly string $title,
        public readonly string $screen,
        public readonly array $steps = [],
        public readonly string $acesso = 'publico',
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'path' => $this->path,
            'title' => $this->title,
            'screen' => $this->screen,
            'steps' => $this->steps,
            'acesso' => $this->acesso,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): static
    {
        return new static(
            path: $data['path'],
            title: $data['title'],
            screen: $data['screen'],
            steps: $data['steps'] ?? [],
            acesso: $data['acesso'] ?? 'publico',
        );
    }
}
