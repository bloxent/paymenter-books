<?php

namespace Paymenter\Extensions\Others\BloxentBooks\Admin\Pages;

use App\Models\Currency;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;
use NumberFormatter;
use Paymenter\Extensions\Others\BloxentBooks\Money;

/** What came in, what it cost, and what is left. */
class Profit extends Page
{
    public const array SPANS = ['month' => 'This month', 'last' => 'Last month', 'quarter' => 'This quarter', 'year' => 'This year', 'before' => 'Last year'];

    protected string $view = 'bxbooks::profit';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-scales-3-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Books';

    protected static ?string $title = 'Profit';

    protected static ?string $slug = 'bloxent-books';

    protected static ?int $navigationSort = 1;

    #[Url]
    public string $time = 'month';

    #[Url]
    public string $in = '';

    #[Url]
    public string $by = 'products';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission('admin.bxbooks.view');
    }

    /** @return array{Carbon, Carbon} */
    public static function span(string $time): array
    {
        $now = now();

        return match ($time) {
            'last' => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth()],
            'quarter' => [$now->copy()->startOfQuarter(), $now->copy()->endOfDay()],
            'year' => [$now->copy()->startOfYear(), $now->copy()->endOfDay()],
            'before' => [$now->copy()->subYear()->startOfYear(), $now->copy()->subYear()->endOfYear()],
            default => [$now->copy()->startOfMonth(), $now->copy()->endOfDay()],
        };
    }

    /** In the way the language of the page writes money. */
    public static function money(string $currency): callable
    {
        $write = new NumberFormatter(app()->getLocale(), NumberFormatter::CURRENCY);
        $is = Currency::find($currency);

        return fn (float $sum): string => $write->formatCurrency($sum == 0 ? 0.0 : $sum, $currency) ?: number_format($sum, 2).' '.($is?->code ?? $currency);
    }

    protected function getViewData(): array
    {
        $this->time = isset(self::SPANS[$this->time]) ? $this->time : 'month';
        $this->by = in_array($this->by, ['products', 'nodes', 'tax'], true) ? $this->by : 'products';
        $all = Money::currencies();
        $currency = in_array($this->in, $all, true) ? $this->in : $all[0];
        [$from, $to] = self::span($this->time);

        return ['n' => (new Money($currency))->report($from, $to), 'from' => $from, 'to' => $to, 'currency' => $currency, 'currencies' => $all, 'money' => self::money($currency)];
    }
}
