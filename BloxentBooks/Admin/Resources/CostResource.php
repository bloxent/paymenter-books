<?php

namespace Paymenter\Extensions\Others\BloxentBooks\Admin\Resources;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Paymenter\Extensions\Others\BloxentBooks\Fields;
use Paymenter\Extensions\Others\BloxentBooks\Models\Cost;
use Paymenter\Extensions\Others\BloxentBooks\Models\Kind;
use Paymenter\Extensions\Others\BloxentBooks\Money;
use Paymenter\Extensions\Others\BloxentBooks\State;

class CostResource extends Resource
{
    protected static ?string $model = Cost::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-shopping-bag-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Books';

    protected static ?string $modelLabel = 'cost';

    protected static ?string $slug = 'bloxent-books-costs';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            ...Fields::both(),
            Fields::day('paid_on', 'Paid on')->required()->default(fn () => now()),
            TextInput::make('months')->label('It is for so many months')->integer()->minValue(1)->maxValue(36)->default(1)->required()->helperText('A year paid at once: 12. The profit then counts a part of it each month.'),
            TextInput::make('number')->label('Number of the bill')->maxLength(36),
            FileUpload::make('file')->label('The bill itself')->disk('local')->directory('bxbooks')->visibility('private')->fetchFileInformation(false)->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])->maxSize(5120)->helperText('PDF, JPG or PNG, up to 5 MB. Nobody but your team can open it.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        $may = fn (): bool => (bool) auth()->user()?->hasPermission('admin.bxbooks.update');

        return $table->modifyQueryUsing(fn (Builder $query) => $query->with('kind'))->defaultSort('paid_on', 'desc')->emptyStateHeading('No costs yet')->emptyStateDescription('Write down what you pay, then “Profit” says what is left. What comes again each month belongs under “Every month”.')
            ->columns([
                TextColumn::make('paid_on')->label('Paid on')->date('j M Y')->sortable()->description(fn (Cost $record): ?string => $record->months > 1 ? "for $record->months months" : null),
                TextColumn::make('what')->label('What')->searchable(['what', 'who', 'number'])->wrap()->description(fn (Cost $record): ?string => $record->who),
                TextColumn::make('kind.name')->label('Kind')->placeholder('None'),
                TextColumn::make('node')->label('For')->state(fn (Cost $record): string => $record->node ?? ($record->products ? (count($record->products) === 1 ? 'One product' : count($record->products).' products') : 'The whole shop')),
                TextColumn::make('amount')->label('Sum')->state(fn (Cost $record): string => number_format($record->amount, 2).' '.$record->currency)->sortable()->alignEnd()->description(fn (Cost $record): ?string => $record->tax_rate > 0 ? number_format($record->tax(), 2).' tax inside' : null),
            ])
            ->filters([
                SelectFilter::make('kind_id')->label('Kind')->options(fn (): array => Kind::orderBy('name')->pluck('name', 'id')->all()),
                SelectFilter::make('node')->label('Node')->options(fn (): array => array_combine($all = Money::nodes(), $all)),
                Filter::make('bare')->label('The bill is missing')->query(fn (Builder $query) => $query->whereNull('file')),
            ])
            ->recordActions([
                Action::make('paper')->label('Open the bill')->icon('ri-file-text-line')->color('gray')->visible(fn (Cost $record): bool => $record->file !== null && Storage::disk('local')->exists($record->file))->url(fn (Cost $record): string => route('bxbooks.paper', $record->id), true),
                EditAction::make()->visible(fn (Cost $record): bool => $may() && ! State::isClosed($record->paid_on))->using(fn (Cost $record, array $data): Cost => Fields::keep($record, $data)),
                DeleteAction::make()->visible(fn (Cost $record): bool => $may() && ! State::isClosed($record->paid_on)),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => CostResource\Pages\ManageCosts::route('/')];
    }
}
