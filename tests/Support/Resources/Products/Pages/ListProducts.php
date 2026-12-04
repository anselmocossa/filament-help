<?php

namespace Filament\Help\Tests\Support\Resources\Products\Pages;

use Filament\Actions\CreateAction;
use Filament\Help\Tests\Support\Resources\Products\ProductResource;
use Filament\Resources\Pages\ListRecords;

class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
