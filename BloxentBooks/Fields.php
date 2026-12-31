<?php

namespace Paymenter\Extensions\Others\BloxentBooks;

use App\Models\Currency;
use App\Models\Product;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Exceptions\Halt;
use Paymenter\Extensions\Others\BloxentBooks\Models\Cost;
use Paymenter\Extensions\Others\BloxentBooks\Models\Kind;

/** The fields a cost and a cost that comes again have in common. */
class Fields
{
    public static function both(): array
    {
        return [
            TextInput::make('what')->label('What it is')->placeholder('Node a, dedicated server')->required()->maxLength(160),
            TextInput::make('who')->label('Paid to')->maxLength(120)->datalist(fn (): array => Cost::whereNotNull('who')->distinct()->orderBy('who')->limit(200)->pluck('who')->all()),
            TextInput::make('amount')->label('Sum, with tax')->numeric()->required()->minValue(-9999999)->maxValue(9999999)->step(0.01)->notIn(['0', '0.00', 0])->helperText('Money that came back: with a minus.'),
            Select::make('currency')->label('Money')->options(fn (): array => Currency::pluck('name', 'code')->all())->default(fn (): string => (string) config('settings.default_currency'))->required()->selectablePlaceholder(false)->native(false)->helperText('Paid in another one? Write what it cost you in this one.'),
            TextInput::make('tax_rate')->label('Tax inside, in percent')->numeric()->minValue(0)->maxValue(50)->step(0.01)->default(0)->required()->datalist(['0', '7', '19', '20', '21']),
            Select::make('kind_id')->label('Kind')->options(fn (): array => Kind::orderBy('name')->pluck('name', 'id')->all())->native(false),
            Select::make('node')->label('For this node')->options(fn (?string $state): array => array_combine($all = array_values(array_unique([...Money::nodes(), ...array_filter([$state])])), $all))->searchable()->native(false)->live()->placeholder('Not for one node')
                ->createOptionForm([TextInput::make('name')->label('Name of the node')->required()->maxLength(80)->helperText('As it is called in the panel.')])->createOptionUsing(fn (array $data): string => trim($data['name']))->createOptionModalHeading('Another node')
                ->helperText('Its products share this cost, by what they bring in.'),
            Select::make('products')->label('Or only for these products')->options(fn (): array => Product::orderBy('name')->pluck('name', 'id')->all())->multiple()->native(false)->searchable()->disabled(fn (Get $get): bool => filled($get('node')))->dehydrated()->dehydrateStateUsing(fn (?array $state, Get $get): ?array => filled($get('node')) || ! $state ? null : array_map(intval(...), array_values($state)))
                ->helperText('Both empty: for the whole shop.'),
        ];
    }

    public static function day(string $name, string $label): DatePicker
    {
        return DatePicker::make($name)->label($label)->native(false)->displayFormat('j M Y')->minDate('2000-01-01')->maxDate('2099-12-31');
    }

    /** Saves a cost, or says in words why this is not possible. */
    public static function keep(Cost $cost, array $data): Cost
    {
        try {
            $cost->fill($data)->save();
        } catch (Refused $e) {
            Notification::make()->title($e->getMessage())->body('Choose a later day, or open the time again under “For the tax adviser”.')->warning()->send();
            throw new Halt;
        }

        return $cost;
    }
}
