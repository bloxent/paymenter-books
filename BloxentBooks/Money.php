<?php

namespace Paymenter\Extensions\Others\BloxentBooks;

use App\Models\Invoice;
use App\Models\Service;
use App\Models\ServiceUpgrade;
use App\Models\Credit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Paymenter\Extensions\Others\BloxentBooks\Models\Cost;

/** All numbers of one currency, counted on the day the money moved. Two currencies are never added up. */
class Money
{
    /** Whether the tax inside costs comes back from the tax office. */
    public static bool $back = true;

    /** @var array<int, array{rate: float, country: string}> */
    private array $taxes = [];

    public function __construct(private readonly string $currency) {}

    /** @return list<string> */
    public static function currencies(): array
    {
        $sold = DB::table('invoices')->select('currency_code')->groupBy('currency_code')->orderByRaw('count(*) desc')->pluck('currency_code');

        return $sold->merge(DB::table('ext_bxbooks_costs')->distinct()->pluck('currency'))->unique()->values()->all() ?: [(string) config('settings.default_currency')];
    }

    /**
     * Every movement of money in this time. What was given back counts on its own day, as far as that day is known.
     *
     * @return Collection<int, object{transaction: int, invoice: int, at: string, gross: float, fee: float, credit: bool, gateway: ?int, back: bool, reference: string, rate: float, country: string}>
     */
    public function moves(Carbon $from, Carbon $to): Collection
    {
        $known = DB::table('ext_bxbooks_refunds')->selectRaw('transaction_id, sum(amount) as sum')->groupBy('transaction_id');
        $in = $this->transactions()->leftJoinSub($known, 'k', 'k.transaction_id', '=', 't.id')->whereBetween('t.created_at', [$from, $to])
            ->selectRaw('t.id as transaction, t.invoice_id as invoice, t.created_at as at, t.amount - greatest(0, t.refunded_amount - coalesce(k.sum, 0)) as gross, coalesce(t.fee, 0) as fee, t.is_credit_transaction as credit, t.gateway_id as gateway, 0 as back, t.transaction_id as reference')->get();
        $out = $this->transactions()->join('ext_bxbooks_refunds as r', 'r.transaction_id', '=', 't.id')->whereBetween('r.at', [$from, $to])
            ->selectRaw('t.id as transaction, t.invoice_id as invoice, r.at, -r.amount as gross, 0 as fee, t.is_credit_transaction as credit, t.gateway_id as gateway, 1 as back, t.transaction_id as reference')->get();
        $all = $in->concat($out)->sortBy([['at', 'asc'], ['transaction', 'asc'], ['back', 'asc']])->values();
        $this->learn($all->pluck('invoice')->unique()->all());

        return $all->map(function (object $one): object {
            [$one->gross, $one->fee, $one->credit, $one->back, $one->reference] = [round((float) $one->gross, 2), (float) $one->fee, (bool) $one->credit, (bool) $one->back, (string) $one->reference];
            ['rate' => $one->rate, 'country' => $one->country] = $this->taxes[$one->invoice];

            return $one;
        });
    }

    private function transactions()
    {
        return DB::table('invoice_transactions as t')->join('invoices as i', 'i.id', '=', 't.invoice_id')->where('i.currency_code', $this->currency)->where('t.status', 'succeeded');
    }

    /** The tax of each bill, as it was fixed when it was paid; for older ones as the shop would say it today. */
    private function learn(array $bills): void
    {
        foreach (array_chunk(array_diff($bills, array_keys($this->taxes)), 1000) as $some) {
            $fixed = DB::table('invoice_snapshots')->whereIn('invoice_id', $some)->get(['invoice_id', 'tax_name', 'tax_rate', 'tax_country'])->keyBy('invoice_id');
            $open = [];
            foreach ($some as $id) {
                $is = $fixed[$id] ?? null;
                $is ? $this->taxes[$id] = ['rate' => $is->tax_name ? (float) $is->tax_rate : 0.0, 'country' => (string) $is->tax_country] : $open[] = $id;
            }
            foreach ($open ? Invoice::with('user.properties')->findMany($open) : [] as $bill) {
                $tax = config('settings.tax_enabled') ? $bill->tax : null;
                $this->taxes[$bill->id] = ['rate' => (float) ($tax ? $tax->rate : 0), 'country' => (string) ($tax ? $tax->country : '')];
            }
        }
    }

    public static function net(float $gross, float $rate): float
    {
        return $gross / (1 + $rate / 100);
    }

    /** The part of each cost that belongs to this time. A cost for a year is spread over its days. @return Collection<int, array{cost: Cost, sum: float}> */
    public function costs(Carbon $from, Carbon $to): Collection
    {
        return Cost::with('kind')->where('currency', $this->currency)->whereDate('paid_on', '<=', $to)->whereRaw('date_add(paid_on, interval months month) > ?', [$from->toDateString()])->where(fn ($q) => $q->where('months', '>', 1)->orWhereDate('paid_on', '>=', $from))->orderBy('paid_on')->get()
            ->map(function (Cost $one) use ($from, $to): array {
                $sum = self::$back ? self::net($one->amount, $one->tax_rate) : $one->amount;
                if ($one->months > 1) {
                    $first = $one->paid_on->copy()->startOfDay();
                    $end = $first->copy()->addMonthsNoOverflow($one->months);
                    $here = max(0, max($first, $from->copy()->startOfDay())->diffInDays(min($end, $to->copy()->startOfDay()->addDay())));
                    $sum *= $here / max(1, $first->diffInDays($end));
                }

                return ['cost' => $one, 'sum' => $sum];
            });
    }

    /** Which node each service stands on, as far as Bridge and Machines know it. @return array<int, string> */
    public static function places(?array $services = null): array
    {
        $all = [];
        if (Schema::hasTable('ext_bxbridge_links')) {
            foreach (DB::table('ext_bxbridge_links')->whereNotNull('there')->whereNotNull('service_id')->when($services !== null, fn ($q) => $q->whereIn('service_id', $services))->pluck('there', 'service_id') as $id => $there) {
                $node = json_decode((string) $there, true)['node'] ?? null;
                is_string($node) && $node !== '' && $all[$id] = $node;
            }
        }
        if (Schema::hasTable('ext_bxmachines_machines')) {
            $all += DB::table('ext_bxmachines_machines')->whereNotNull('node')->whereNotNull('service_id')->when($services !== null, fn ($q) => $q->whereIn('service_id', $services))->pluck('node', 'service_id')->all();
        }

        return $all;
    }

    /** @return list<string> */
    public static function nodes(): array
    {
        $all = array_unique([...array_values(self::places()), ...DB::table('ext_bxbooks_costs')->whereNotNull('node')->distinct()->pluck('node')->all()]);
        sort($all, SORT_NATURAL | SORT_FLAG_CASE);

        return $all;
    }

    /** @return array<string, mixed> */
    public function report(Carbon $from, Carbon $to): array
    {
        $moves = $this->moves($from, $to);
        $costs = $this->costs($from, $to);
        $sum = ['came' => 0.0, 'tax' => 0.0, 'fees' => 0.0, 'costs' => round($costs->sum('sum'), 2)];
        $months = [];
        for ($at = $from->copy()->startOfMonth(); $at <= $to; $at->addMonth()) {
            $end = min($at->copy()->endOfMonth(), $to);
            $months[$at->format('Y-m')] = ['at' => max($at, $from)->toDateString(), 'net' => 0.0, 'fees' => 0.0, 'costs' => $this->costs(max($at->copy(), $from->copy()), $end)->sum('sum')];
        }
        $bills = [];
        $taxes = [];
        foreach ($moves as $one) {
            $net = self::net($one->gross, $one->rate);
            $bills[$one->invoice]['net'] = ($bills[$one->invoice]['net'] ?? 0) + $net;
            $bills[$one->invoice]['fee'] = ($bills[$one->invoice]['fee'] ?? 0) + $one->fee;
            if ($one->credit) {
                // Credit was income on the day it was loaded. Using it only moves the money to a product.
                $bills[$one->invoice]['used'] = ($bills[$one->invoice]['used'] ?? 0) + $net;

                continue;
            }
            $sum['came'] += $one->gross;
            $sum['tax'] += $one->gross - $net;
            $sum['fees'] += $one->fee;
            $months[substr($one->at, 0, 7)]['net'] += $net;
            $months[substr($one->at, 0, 7)]['fees'] += $one->fee;
            $key = $one->country.'|'.$one->rate;
            $taxes[$key] ??= ['country' => $one->country, 'rate' => $one->rate, 'net' => 0.0, 'tax' => 0.0];
            $taxes[$key]['net'] += $net;
            $taxes[$key]['tax'] += $one->gross - $net;
        }
        $sum['net'] = $sum['came'] - $sum['tax'];
        $sum['left'] = $sum['net'] - $sum['fees'] - $sum['costs'];
        usort($taxes, fn ($a, $b): int => $b['net'] <=> $a['net']);
        $input = $costs->isEmpty() ? 0.0 : (float) Cost::where('currency', $this->currency)->whereBetween('paid_on', [$from->toDateString(), $to->toDateString()])->get()->sum(fn (Cost $one): float => $one->tax());

        return array_map(fn (float $one): float => round($one, 2), $sum) + ['months' => array_values(array_map(fn (array $one): array => ['at' => $one['at'], 'net' => round($one['net'], 2), 'costs' => round($one['fees'] + $one['costs'], 2), 'left' => round($one['net'] - $one['fees'] - $one['costs'], 2)], $months)),
            'taxes' => $taxes, 'input' => round($input, 2), 'kinds' => $costs->groupBy(fn (array $one): string => $one['cost']->kind?->name ?? 'Without a kind')->map(fn ($some): float => round($some->sum('sum'), 2))->sortDesc()->all()] + $this->split($bills, $costs);
    }

    /**
     * What every product and every node brought in and cost.
     *
     * @param  array<int, array{net: float, fee: float, used?: float}>  $bills
     * @param  Collection<int, array{cost: Cost, sum: float}>  $costs
     */
    private function split(array $bills, Collection $costs): array
    {
        $lines = [];
        $services = [];
        foreach (array_chunk(array_keys($bills), 1000) as $some) {
            foreach (DB::table('invoice_items')->whereIn('invoice_id', $some)->get(['invoice_id', 'price', 'quantity', 'reference_type', 'reference_id'])->groupBy('invoice_id') as $bill => $items) {
                $whole = $items->sum(fn (object $one): float => $one->price * $one->quantity);
                foreach ($items as $one) {
                    $part = abs($whole) < 0.005 ? 1 / count($items) : $one->price * $one->quantity / $whole;
                    $lines[] = [$one->reference_type, (int) $one->reference_id, $bills[$bill]['net'] * $part, $bills[$bill]['fee'] * $part];
                    $one->reference_type === Service::class && $services[(int) $one->reference_id] = true;
                }
            }
        }
        $ups = array_unique(array_column(array_filter($lines, fn (array $one): bool => $one[0] === ServiceUpgrade::class), 1));
        $ups = $ups ? DB::table('service_upgrades')->whereIn('id', $ups)->pluck('service_id', 'id')->all() : [];
        $services = array_keys($services + array_flip($ups));
        $product = [];
        foreach (array_chunk($services, 1000) as $some) {
            $product += DB::table('services')->whereIn('id', $some)->pluck('product_id', 'id')->all();
        }
        $places = self::places($services);
        $products = $nodes = $pairs = [];
        $loaded = $other = 0.0;
        $empty = ['net' => 0.0, 'fees' => 0.0, 'costs' => 0.0, 'services' => []];
        foreach ($lines as [$type, $id, $net, $fee]) {
            $service = $type === Service::class ? $id : ($type === ServiceUpgrade::class ? ($ups[$id] ?? 0) : 0);
            if (! $service || ! isset($product[$service])) {
                $type === Credit::class ? $loaded += $net - $fee : $other += $net - $fee;

                continue;
            }
            $of = $product[$service];
            $place = $places[$service] ?? null;
            foreach ([[&$products, $of], [&$nodes, $place]] as [&$list, $key]) {
                if ($key !== null) {
                    $list[$key] ??= $empty;
                    $list[$key]['net'] += $net;
                    $list[$key]['fees'] += $fee;
                    $list[$key]['services'][$service] = true;
                }
            }
            unset($list);
            $place !== null && $pairs[$place][$of] = ($pairs[$place][$of] ?? 0) + $net;
        }
        $shop = 0.0;
        foreach ($costs as ['cost' => $cost, 'sum' => $sum]) {
            if ($cost->node) {
                $nodes[$cost->node] ??= $empty;
                $nodes[$cost->node]['costs'] += $sum;
                $weights = array_filter($pairs[$cost->node] ?? [], fn (float $one): bool => $one > 0);
            } else {
                $weights = array_fill_keys($cost->products ?? [], 1);
                $earned = array_filter(array_map(fn ($id): float => max(0, $products[$id]['net'] ?? 0), array_combine($cost->products ?? [], $cost->products ?? [])));
                $weights = $earned ?: $weights;
            }
            if (! $weights) {
                $shop += $sum;

                continue;
            }
            foreach ($weights as $id => $weight) {
                $products[$id] ??= $empty;
                $products[$id]['costs'] += $sum * $weight / array_sum($weights);
            }
        }
        $names = DB::table('products')->whereIn('id', array_keys($products))->pluck('name', 'id');
        $done = fn (array $one, string $name): array => ['name' => $name, 'net' => round($one['net'] - $one['fees'], 2), 'costs' => round($one['costs'], 2), 'left' => round($one['net'] - $one['fees'] - $one['costs'], 2), 'services' => $many = count($one['services']),
            // So many services like the ones that stand there pay for the node.
            'needs' => $many && $one['costs'] > 0 && ($each = ($one['net'] - $one['fees']) / $many) > 0 ? (int) ceil(round($one['costs'] / $each, 6)) : null];
        $sort = fn (array $all): array => collect($all)->sortByDesc('left')->values()->all();

        return ['products' => $sort(array_map(fn (array $one, int $id): array => $done($one, $names[$id] ?? 'A deleted product'), $products, array_keys($products))), 'nodes' => $sort(array_map(fn (array $one, $name): array => $done($one, (string) $name), $nodes, array_keys($nodes))),
            'credit' => round($loaded - array_sum(array_column($bills, 'used')), 2), 'other' => round($other, 2), 'shop' => round($shop, 2)];
    }
}
