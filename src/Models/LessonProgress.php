<?php

namespace Filament\Help\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * How far a person has watched a lesson. One row per user and lesson path.
 *
 * @property string $user_id
 * @property string $lesson_path
 * @property int $percentage
 * @property ?Carbon $seen_at
 */
class LessonProgress extends Model
{
    /** From this percentage a lesson counts as seen. */
    public const SEEN_THRESHOLD = 90;

    protected $table = 'filament_help_lesson_progress';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['percentage' => 'integer', 'seen_at' => 'datetime'];
    }

    /**
     * @return array{percentage: int, seen: bool}
     */
    public function toState(): array
    {
        return ['percentage' => (int) $this->percentage, 'seen' => $this->seen_at !== null];
    }

    /**
     * path => state, for the lessons of a user.
     *
     * @param  array<int, string>|null  $paths
     * @return array<string, array{percentage: int, seen: bool}>
     */
    public static function mapFor(string|int|null $userId, ?array $paths = null): array
    {
        if ($userId === null || ($paths !== null && $paths === [])) {
            return [];
        }

        return static::query()
            ->where('user_id', (string) $userId)
            ->when($paths !== null, fn ($query) => $query->whereIn('lesson_path', $paths))
            ->get()
            ->mapWithKeys(fn (self $row): array => [$row->lesson_path => $row->toState()])
            ->all();
    }
}
