<?php

namespace Paymenter\Extensions\Others\BloxentBooks\Admin\Resources;

use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Paymenter\Extensions\Others\BloxentBooks\Fields;
use Paymenter\Extensions\Others\BloxentBooks\Models\Repeat;

class RepeatResource extends Resource
{
    public const array EVERY = [1 => 'Every month', 3 => 'Every 3 months', 6 => 'Every 6 months', 12 => 'Every year', 24 => 'Every 2 years'];

    protected static ?string $model = Repeat::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-repeat-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Books';

    protected static ?string $navigationLabel = 'Every month';

    protected static ?string $modelLabel = 'cost that comes again';

    protected static ?string $pluralModelLabel = 'Every month';

    protected static ?string $slug = 'bloxent-books-repeats';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            ...Fields::both(),
            Select::make('every')->label('How often')->options(self::EVERY)->default(1)->required()->selectablePlaceholder(false)->native(false),
            Fields::day('starts_on', 'For the first time')->required()->default(fn () => now())->helperText('Days that are over are written down at once.'),
            Fields::day('ends_on', 'For the last time')->afterOrEqual('starts_on')->helperText('Empty: until you delete it.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with('kind'))->defaultSort('next_on')->paginated(false)->emptyStateHeading('Nothing comes again yet')->emptyStateDescription('The rent of a node, a licence, a wage: write it once, and it stands under “Costs” each time by itself.')
            ->columns([
                TextColumn::make('what')->label('What')->wrap()->description(fn (Repeat $record): ?string => $record->who),
                TextColumn::make('every')->label('How often')->state(fn (Repeat $record): string => self::EVERY[$record->every] ?? "Every $record->every months"),
                TextColumn::make('for')->label('For')->state(fn (Repeat $record): string => $record->node ?? ($record->products ? count($record->products).' products' : 'The whole shop')),
                TextColumn::make('next_on')->label('Next')->date('j M Y')->placeholder('Over'),
                TextColumn::make('amount')->label('Sum')->alignEnd()->state(fn (Repeat $record): string => number_format($record->amount, 2).' '.$record->currency)->description(fn (Repeat $record): ?string => $record->every > 1 ? number_format($record->monthly(), 2).' a month' : null),
            ])
            ->recordActions([EditAction::make()->after(fn () => Repeat::run()), DeleteAction::make()->modalDescription('What was already written down stays under “Costs”.')]);
    }

    public static function getPages(): array
    {
        return ['index' => RepeatResource\Pages\ManageRepeats::route('/')];
    }
}
