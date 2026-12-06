<?php

namespace Filament\Help\Support;

/**
 * A guided tour: the steps of one screen, read from a file with `type: tour`.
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
        public readonly string $access = 'public',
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
            'access' => $this->access,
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
            access: $data['access'] ?? 'public',
        );
    }
}
