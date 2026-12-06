<?php

namespace Filament\Help\Support;

/**
 * A video lesson read from a .md file with `format: lesson`. It is an Article, so the page,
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
        ?string $module = null,
        string $access = 'public',
        ?string $updated = null,
        array $screens = [],
        array $hotspots = [],
        public readonly ?string $video = null,
        public readonly ?string $duration = null,
        public readonly ?array $course = null,
        public readonly int $position = 0,
        array $roles = [],
        string $notice = '',
    ) {
        parent::__construct($path, $title, $description, $body, $module, $access, $updated, $screens, $hotspots, $roles, $notice);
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

    public function posterPath(): ?string
    {
        $video = $this->video === null ? null : SafePath::clean($this->video);

        return $video === null ? null : $video.'.poster.jpg';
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
            module: $data['module'] ?? null,
            access: $data['access'] ?? 'public',
            updated: $data['updated'] ?? null,
            screens: $data['screens'] ?? [],
            hotspots: $data['hotspots'] ?? [],
            video: $data['video'] ?? null,
            duration: $data['duration'] ?? null,
            course: $data['course'] ?? null,
            position: (int) ($data['position'] ?? 0),
            roles: $data['roles'] ?? [],
            notice: $data['notice'] ?? '',
        );
    }
}
