<?php

namespace Paymenter\Extensions\Others\BloxentBooks\Models;

use App\Models\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Others\BloxentBooks\State;

/** A cost that comes again: the rent of a node, a licence, a wage. */
class Repeat extends Model
{
    protected $table = 'ext_bxbooks_repeats';

    protected $guarded = [];

    protected $casts = ['starts_on' => 'date', 'next_on' => 'date', 'ends_on' => 'date', 'amount' => 'float', 'tax_rate' => 'float', 'every' => 'integer', 'made' => 'integer', 'products' => 'array'];

    protected static function booted(): void
    {
        // Another beginning or another length starts the count anew, from today on, so that nothing is written twice.
        static::saving(function (Repeat $one): void {
            if (! $one->exists || $one->isDirty(['starts_on', 'every'])) {
                $last = $one->exists ? Cost::where('repeat_id', $one->id)->max('paid_on') : null;
                for ($n = 0; $last && $one->day($n)->toDateString() <= substr((string) $last, 0, 10); $n++);
                $one->made = $n;
                $one->next_on = $one->day($n);
            }
        });
    }

    public function kind(): BelongsTo
    {
        return $this->belongsTo(Kind::class);
    }

    /** Counted from the first day, so that the 31st does not become the 28th for ever. */
    public function day(int $n): Carbon
    {
        return Carbon::parse($this->starts_on)->addMonthsNoOverflow($n * max(1, (int) $this->every));
    }

    /** What it costs in one month, with tax. */
    public function monthly(): float
    {
        return round($this->amount / max(1, $this->every), 2);
    }

    /** Writes down everything that is due. Closed months are left out, but the count goes on. */
    public static function run(): int
    {
        $many = 0;
        foreach (self::whereNotNull('next_on')->whereDate('next_on', '<=', now())->pluck('id') as $id) {
            $many += DB::transaction(function () use ($id): int {
                $one = self::lockForUpdate()->find($id);
                for ($wrote = 0; $one && $one->next_on && $one->next_on <= now(); $one->made++, $one->next_on = $one->day($one->made)) {
                    if ($one->ends_on && $one->next_on > $one->ends_on) {
                        break;
                    }
                    if (! State::isClosed($one->next_on)) {
                        $cost = Cost::firstOrCreate(['repeat_id' => $one->id, 'paid_on' => $one->next_on->toDateString()], $one->only(['what', 'who', 'kind_id', 'amount', 'currency', 'tax_rate', 'node', 'products']) + ['months' => min(36, $one->every)]);
                        $wrote += (int) $cost->wasRecentlyCreated;
                    }
                }
                if ($one && $one->ends_on && $one->next_on > $one->ends_on) {
                    $one->next_on = null;
                }
                $one?->saveQuietly();

                return $wrote;
            });
        }

        return $many;
    }
}
