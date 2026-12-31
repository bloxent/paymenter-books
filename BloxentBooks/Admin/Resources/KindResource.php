<?php

namespace Paymenter\Extensions\Others\BloxentBooks\Admin\Resources;

use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Paymenter\Extensions\Others\BloxentBooks\Models\Kind;
use Paymenter\Extensions\Others\BloxentBooks\Office;

class KindResource extends Resource
{
    protected static ?string $model = Kind::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-price-tag-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Books';

    protected static ?string $modelLabel = 'kind';

    protected static ?string $slug = 'bloxent-books-kinds';

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(80),
            TextInput::make('account')->label('Account number')->regex('/^\d{4,9}$/')->helperText('Only for a DATEV file. Your tax adviser knows it.'),
            Select::make('category')->label('Category in Lexware Office')->options(fn (): array => rescue(fn (): array => Office::categories('outgo'), [], false))->searchable()->native(false)->visible(fn (): bool => Office::on()),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->paginated(false)->defaultSort('name')->columns([
            TextColumn::make('name')->label('Kind'),
            TextColumn::make('account')->label('Account number')->placeholder('None'),
            TextColumn::make('category')->label('In Lexware Office')->placeholder('None')->formatStateUsing(fn (string $state): string => rescue(fn (): array => Office::categories('outgo'), [], false)[$state] ?? 'Chosen')->visible(fn (): bool => Office::on()),
        ])->recordActions([EditAction::make(), DeleteAction::make()->modalDescription('Its costs stay, without a kind.')]);
    }

    public static function getPages(): array
    {
        return ['index' => KindResource\Pages\ManageKinds::route('/')];
    }
}
