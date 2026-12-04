<?php

namespace Filament\Help\Support;

/**
 * One help article read from a .md file.
 */
class Article
{
    /**
     * @param  array<int, string>  $screens
     * @param  array<string, string>  $hotspots
     */
    public function __construct(
        public readonly string $path,
        public readonly string $title,
        public readonly string $description = '',
        public readonly string $body = '',
        public readonly ?string $modulo = null,
        public readonly string $acesso = 'publico',
        public readonly ?string $updated = null,
        public readonly array $screens = [],
        public readonly array $hotspots = [],
    ) {}

    public function isPublic(): bool
    {
        return $this->acesso === 'publico';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'path' => $this->path,
            'title' => $this->title,
            'description' => $this->description,
            'body' => $this->body,
            'modulo' => $this->modulo,
            'acesso' => $this->acesso,
            'updated' => $this->updated,
            'screens' => $this->screens,
            'hotspots' => $this->hotspots,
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
            description: $data['description'] ?? '',
            body: $data['body'] ?? '',
            modulo: $data['modulo'] ?? null,
            acesso: $data['acesso'] ?? 'publico',
            updated: $data['updated'] ?? null,
            screens: $data['screens'] ?? [],
            hotspots: $data['hotspots'] ?? [],
        );
    }
}
