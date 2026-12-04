<?php

namespace Filament\Help\Tests\Support\Resources\Products;

use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Help\Tests\Support\Product;
use Filament\Help\Tests\Support\Resources\Products\Pages\CreateProduct;
use Filament\Help\Tests\Support\Resources\Products\Pages\EditProduct;
use Filament\Help\Tests\Support\Resources\Products\Pages\ListProducts;
use Filament\Help\Tests\Support\Resources\Products\Pages\ViewProduct;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required(),
            TextInput::make('price')->numeric(),
            // Fixed name, and one taken out of the help.
            TextInput::make('sku')->help('store.products.form.code'),
            TextInput::make('internal_note')->help(false),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('name'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name'),
                TextColumn::make('stock'),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('qrcode')->action(fn () => null),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProducts::route('/'),
            'create' => CreateProduct::route('/create'),
            'view' => ViewProduct::route('/{record}'),
            'edit' => EditProduct::route('/{record}/edit'),
        ];
    }
}
