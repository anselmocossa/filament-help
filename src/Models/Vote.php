<?php

namespace Filament\Help\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * "Was this useful? Yes / No" of a person on an article, with an optional comment. One row per user
 * and article path; voting again replaces the vote.
 *
 * @property string $user_id
 * @property string $article_path
 * @property bool $useful
 * @property ?string $comment
 */
class Vote extends Model
{
    protected $table = 'filament_help_votes';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['useful' => 'boolean'];
    }
}
