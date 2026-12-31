<?php

namespace Paymenter\Extensions\Others\BloxentBooks\Models;

use App\Models\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Paymenter\Extensions\Others\BloxentBooks\Refused;
use Paymenter\Extensions\Others\BloxentBooks\State;

/** Something that was paid. The amount always includes its tax. */
class Cost extends Model
{
    protected $table = 'ext_bxbooks_costs';

    protected $guarded = [];

    protected $casts = ['paid_on' => 'date', 'amount' => 'float', 'tax_rate' => 'float', 'months' => 'integer', 'products' => 'array'];

    /** A month that was closed stays as the tax adviser got it, whoever tries. */
    protected static function booted(): void
    {
        static::saving(function (Cost $cost): void {
            foreach (array_filter([$cost->exists ? $cost->getOriginal('paid_on') : null, $cost->paid_on]) as $day) {
                State::isClosed($day) && throw new Refused('This time is closed.');
            }
        });
        static::deleting(function (Cost $cost): void {
            State::isClosed($cost->paid_on) && throw new Refused('This time is closed.');
        });
        static::deleted(fn (Cost $cost) => $cost->file && Storage::disk('local')->delete($cost->file));
        static::updated(fn (Cost $cost) => $cost->wasChanged('file') && $cost->getOriginal('file') && Storage::disk('local')->delete($cost->getOriginal('file')));
    }

    public function kind(): BelongsTo
    {
        return $this->belongsTo(Kind::class);
    }

    public function repeat(): BelongsTo
    {
        return $this->belongsTo(Repeat::class);
    }

    public function tax(): float
    {
        return round($this->amount - $this->amount / (1 + $this->tax_rate / 100), 2);
    }
}
