<?php

namespace Paymenter\Extensions\Others\BloxentBooks;

use App\Models\Credit;
use App\Models\Invoice;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Paymenter\Extensions\Others\BloxentBooks\Models\Cost;
use Paymenter\Extensions\Others\BloxentBooks\Models\Sent;

/** Lexware Office: paid bills and costs go there by themselves, each once. */
class Office
{
    private const string BASE = 'https://api.lexware.io/v1';

    /** The rates the bookkeeping there takes. */
    private const array RATES = [0.0, 5.0, 7.0, 16.0, 19.0];

    private const int TRIES = 8;

    public static function on(): bool
    {
        return ! empty(State::get('lexware')['key']);
    }

    /** @param array{key?: ?string, since: string, category: string, sales: bool, costs: bool, papers: bool} $new */
    public static function connect(array $new): void
    {
        $old = (array) State::get('lexware', []);
        $new['key'] = empty($new['key']) ? ($old['key'] ?? null) : Crypt::encryptString(trim($new['key']));
        State::set('lexware', $new);
    }

    private static function http(?string $key = null): PendingRequest
    {
        $key ??= rescue(fn (): string => Crypt::decryptString((string) (State::get('lexware')['key'] ?? '')), '', false);
        // Two questions in a second are allowed there, for all programs of this shop together.
        Sleep::for(600)->milliseconds();

        return Http::baseUrl(self::BASE)->withToken($key)->acceptJson()->connectTimeout(8)->timeout(35)->withoutRedirecting();
    }

    /** Who this key belongs to. */
    public static function who(?string $key = null): string
    {
        $is = self::http($key)->get('/profile');
        $is->successful() || throw new Refused($is->status() === 401 ? 'Lexware does not know this key.' : 'Lexware answers with '.$is->status().'.');

        return (string) $is->json('companyName');
    }

    /** The categories there, by their id. @return array<string, string> */
    public static function categories(string $type, ?string $key = null): array
    {
        $all = Cache::remember('bxbooks.categories.'.hash('sha256', $key ?? json_encode(State::get('lexware')['key'] ?? '')), 3600, function () use ($key): array {
            $is = self::http($key)->get('/posting-categories');
            $is->successful() || throw new Refused('Lexware answers with '.$is->status().'.');

            return (array) $is->json();
        });

        // Those that want a contact of their own do not fit the collective one.
        return collect($all)->where('type', $type)->reject(fn (array $one): bool => (bool) ($one['contactRequired'] ?? false))->sortBy(['groupName', 'name'])->mapWithKeys(fn (array $one): array => [$one['id'] => $one['groupName'].': '.$one['name']])->all();
    }

    /** What still has to go there. */
    private static function open(string $what): array
    {
        $is = State::get('lexware');
        $since = Carbon::parse($is['since'])->toDateString();
        $done = fn ($q, string $id) => $q->selectRaw('1')->from('ext_bxbooks_sent as s')->where('s.what', $what)->whereColumn('s.of', $id)->where(fn ($q) => $q->where('s.state', 'refused')->orWhere('s.next_at', '>', now())->orWhere(fn ($q) => $q->where('s.state', 'there')->where('s.paper', true)));

        return ($what === 'bill'
            ? DB::table('invoices as i')->where('i.status', Invoice::STATUS_PAID)->where('i.currency_code', 'EUR')->whereNotNull('i.number')->whereDate('i.created_at', '>=', $since)->whereNotExists(fn ($q) => $done($q, 'i.id'))
                // Loading credit is no sale yet. The sale is the bill that is paid with it.
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('invoice_items as t')->whereColumn('t.invoice_id', 'i.id')->where('t.reference_type', Credit::class))->orderBy('i.id')->limit(40)->pluck('i.id')
            : DB::table('ext_bxbooks_costs as c')->where('c.currency', 'EUR')->where('c.amount', '>', 0)->whereDate('c.paid_on', '>=', $since)->whereNotExists(fn ($q) => $done($q, 'c.id'))->orderBy('c.id')->limit(40)->pluck('c.id'))->all();
    }

    /** A few each time, for the clock of the shop. */
    public static function run(): int
    {
        $many = 0;
        $is = State::get('lexware');
        if (! self::on()) {
            return 0;
        }
        try {
            foreach (array_keys(array_filter(['bill' => $is['sales'] ?? false, 'cost' => $is['costs'] ?? false])) as $what) {
                foreach (self::open($what) as $id) {
                    $many += (int) self::send($what, $id);
                }
            }
            State::set('lexware_said', null);
        } catch (Refused $e) {
            // The key, the line or too many questions: nothing about one bill. Everything waits for the next time.
            State::set('lexware_said', ['at' => now()->toDateTimeString(), 'word' => mb_substr($e->getMessage(), 0, 200)]);
        }

        return $many;
    }

    /** One bill or cost. True when it is there now. */
    public static function send(string $what, int $id): bool
    {
        $row = Sent::firstOrNew(['what' => $what, 'of' => $id]);
        $of = $what === 'bill' ? Invoice::with(['items', 'user', 'snapshot'])->find($id) : Cost::with('kind')->find($id);
        if (! $of || $row->state === 'refused') {
            return false;
        }
        if ($row->state !== 'there') {
            try {
                $body = $what === 'bill' ? self::bill($of) : self::cost($of);
            } catch (Refused $e) {
                $row->fill(['state' => 'refused', 'said' => $e->getMessage()])->save();

                return false;
            }
            $far = null;
            if ($row->state === 'asked') {
                // Nobody knows whether it arrived the last time. So first look, then send.
                $list = self::good(fn (): Response => self::http()->get('/voucherlist', ['voucherType' => $body['type'], 'voucherStatus' => 'any', 'voucherNumber' => $body['voucherNumber'], 'size' => 100]));
                $far = collect((array) $list->json('content'))->first(fn (array $one): bool => ($one['voucherNumber'] ?? '') === $body['voucherNumber'] && abs((float) ($one['totalAmount'] ?? 0) - $body['totalGrossAmount']) < 0.005 && str_starts_with((string) ($one['voucherDate'] ?? ''), $body['voucherDate']))['id'] ?? null;
            }
            if ($far === null) {
                $row->fill(['state' => 'asked', 'tries' => $row->tries + 1, 'next_at' => now()->addMinutes(5 * 2 ** min(7, $row->tries))])->save();
                $is = self::good(fn (): Response => self::http()->post('/vouchers', $body), [400, 406, 409, 422]);
                if (! $is->successful()) {
                    $row->fill(['state' => 'refused', 'said' => self::words($is)])->save();

                    return false;
                }
                $far = $is->json('id');
            }
            $row->fill(['state' => 'there', 'far' => $far, 'said' => null, 'next_at' => null, 'tries' => 0])->save();
        }
        // The paper follows on its own. The same file twice is known there by its content.
        [$file, $name] = $what === 'bill' ? [(State::get('lexware')['papers'] ?? true) ? fn (): string => $of->pdf->output() : null, 'bill-'.$of->id.'.pdf'] : [$of->file && Storage::disk('local')->exists($of->file) ? fn (): string => Storage::disk('local')->get($of->file) : null, 'paper-'.$of->id.'.'.pathinfo((string) $of->file, PATHINFO_EXTENSION)];
        if ($file && $row->far) {
            $row->fill(['tries' => $row->tries + 1, 'next_at' => now()->addMinutes(5 * 2 ** min(7, $row->tries))])->save();
            $is = self::good(fn (): Response => self::http()->attach('file', $file(), $name)->post("/vouchers/$row->far/files"), [400, 404, 406, 409, 413, 415, 422, 500]);
            if (! $is->successful() && $row->tries < self::TRIES) {
                return true;
            }
            $row->said = $is->successful() ? null : 'The paper was not taken: '.self::words($is);
        }
        $row->fill(['paper' => true, 'next_at' => null])->save();

        return true;
    }

    /** An answer, or a word why there is none. @param list<int> $also answers about this one thing */
    private static function good(callable $ask, array $also = []): Response
    {
        try {
            $is = $ask();
        } catch (ConnectionException) {
            throw new Refused('Lexware does not answer.');
        }
        if ($is->successful() || in_array($is->status(), $also, true)) {
            return $is;
        }
        throw new Refused(match ($is->status()) {
            401, 403 => 'Lexware does not take the key any more.', 429 => 'Too many questions at once. It goes on by itself.', default => 'Lexware answers with '.$is->status().'.'
        });
    }

    private static function words(Response $is): string
    {
        $all = collect((array) $is->json('IssueList'))->map(fn ($one): string => trim(($one['i18nKey'] ?? '').' '.($one['source'] ?? '')))->filter()->implode(', ');

        return mb_substr($all ?: ((string) $is->json('message') ?: 'Lexware answers with '.$is->status().'.'), 0, 300);
    }

    private static function rate(float $rate): float
    {
        return in_array(round($rate, 2), self::RATES, true) ? round($rate, 2) : throw new Refused('Lexware does not take '.rtrim(rtrim(number_format($rate, 2, '.', ''), '0'), '.').' % tax through this way. Enter it there by hand.');
    }

    private static function bill(Invoice $of): array
    {
        $gross = round((float) $of->total, 2);
        $gross > 0 || throw new Refused('A bill over nothing does not have to go there.');
        $tax = $of->snapshot || config('settings.tax_enabled') ? $of->tax : null;
        $rate = self::rate((float) ($tax ? $tax->rate : 0));
        ($tax && $rate > 0 && ! in_array((string) $tax->country, ['DE', 'all', ''], true)) && throw new Refused('This bill has the tax of another country. Enter it there by hand.');

        return self::voucher('salesinvoice', (string) $of->number, $of->created_at->toDateString(), $gross, $rate, (string) State::get('lexware')['category'], trim($of->user_name.', '.$of->items->pluck('description')->filter()->take(5)->implode(', '), ', ')) + ['shippingDate' => $of->created_at->toDateString()];
    }

    private static function cost(Cost $of): array
    {
        $of->kind?->category || throw new Refused('Its kind has no category of Lexware. Choose one under “Kinds”, then send it again.');

        return self::voucher('purchaseinvoice', (string) ($of->number ?: "K-$of->id"), $of->paid_on->toDateString(), round($of->amount, 2), self::rate($of->tax_rate), $of->kind->category, trim("$of->who: $of->what", ': '));
    }

    private static function voucher(string $type, string $number, string $day, float $gross, float $rate, string $category, string $remark): array
    {
        $tax = round($gross - $gross / (1 + $rate / 100), 2);

        return ['type' => $type, 'voucherStatus' => 'open', 'voucherNumber' => $number, 'voucherDate' => $day, 'dueDate' => $day, 'totalGrossAmount' => $gross, 'totalTaxAmount' => $tax, 'taxType' => 'gross', 'useCollectiveContact' => true, 'remark' => mb_substr($remark, 0, 200), 'voucherItems' => [['amount' => $gross, 'taxAmount' => $tax, 'taxRatePercent' => $rate, 'categoryId' => $category]], 'version' => 0];
    }
}
