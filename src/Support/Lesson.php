<?php

namespace Filament\Help\Support;

/**
 * A video lesson ("aula") read from a .md file with `formato: aula`. It is an Article, so the page,
 * articleUrl() and visibleUsing() treat it like one.
 */
class Lesson extends Article
{
    /**
     * @param  array<int, string>  $screens
     * @param  array<string, string>  $hotspots
     * @param  array{id: string, title: string, description: string, lessons: array<int, array{path: string, title: string, duration: ?string}>}|null  $course
     */
    public function __construct(
        string $path,
        string $title,
        string $description = '',
        string $body = '',
        ?string $modulo = null,
        string $acesso = 'publico',
        ?string $updated = null,
        array $screens = [],
        array $hotspots = [],
        public readonly ?string $video = null,
        public readonly ?string $duration = null,
        public readonly ?array $course = null,
        public readonly int $position = 0,
        array $funcoes = [],
        string $aviso = '',
    ) {
        parent::__construct($path, $title, $description, $body, $modulo, $acesso, $updated, $screens, $hotspots, $funcoes, $aviso);
    }

    /**
     * The next lesson of the course, if any.
     *
     * @return array{path: string, title: string, duration: ?string}|null
     */
    public function next(): ?array
    {
        return $this->course['lessons'][$this->position + 1] ?? null;
    }

    public function toArray(): array
    {
        return parent::toArray() + [
            'video' => $this->video,
            'duration' => $this->duration,
            'course' => $this->course,
            'position' => $this->position,
        ];
    }

    public static function fromArray(array $data): static
    {
        return new static(
            path: $data['path'],
            title: $data['title'],
            description: $data['description'] ?? '',
            body: $data['body'] ?? '',
            modulo: $data['modulo'] ?? null,
            acesso: $data['acesso'] ?? 'publico',
            updated: $data['updated'] ?? null,
            screens: $data['screens'] ?? [],
            hotspots: $data['hotspots'] ?? [],
            video: $data['video'] ?? null,
            duration: $data['duration'] ?? null,
            course: $data['course'] ?? null,
            position: (int) ($data['position'] ?? 0),
            funcoes: $data['funcoes'] ?? [],
            aviso: $data['aviso'] ?? '',
        );
    }
}
