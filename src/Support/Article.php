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
     * @param  array<int, string>  $roles  roles the article is for; empty means every role
     */
    public function __construct(
        public readonly string $path,
        public readonly string $title,
        public readonly string $description = '',
        public readonly string $body = '',
        public readonly ?string $module = null,
        public readonly string $access = 'public',
        public readonly ?string $updated = null,
        public readonly array $screens = [],
        public readonly array $hotspots = [],
        public readonly array $roles = [],
        public readonly string $notice = '',
    ) {}

    public function isPublic(): bool
    {
        return $this->access === 'public';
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
            'module' => $this->module,
            'access' => $this->access,
            'updated' => $this->updated,
            'screens' => $this->screens,
            'hotspots' => $this->hotspots,
            'roles' => $this->roles,
            'notice' => $this->notice,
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
            module: $data['module'] ?? null,
            access: $data['access'] ?? 'public',
            updated: $data['updated'] ?? null,
            screens: $data['screens'] ?? [],
            hotspots: $data['hotspots'] ?? [],
            roles: $data['roles'] ?? [],
            notice: $data['notice'] ?? '',
        );
    }
}
