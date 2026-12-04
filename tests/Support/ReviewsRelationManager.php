<?php

namespace Filament\Help\Tests\Support;

use Filament\Resources\RelationManagers\RelationManager;

class ReviewsRelationManager extends RelationManager
{
    protected static string $relationship = 'reviews';
}
