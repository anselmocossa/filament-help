<?php

namespace Filament\Help\Tests\Support\Resources\Products\Pages;

use Filament\Actions\DeleteAction;
use Filament\Help\Tests\Support\Resources\Products\ProductResource;
use Filament\Resources\Pages\EditRecord;

class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}
