<?php

namespace Paymenter\Extensions\Others\BloxentBooks;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** The few things the books remember about themselves. */
class State
{
    /** Account numbers of the two charts most tax advisers in Germany use. Everything can be changed. */
    public const array CHARTS = [
        '03' => ['money' => '1200', 'fees' => '4970', 'other' => '4900', 'sales' => ['19' => '8400', '7' => '8300', '0' => '8200']],
        '04' => ['money' => '1800', 'fees' => '6855', 'other' => '6300', 'sales' => ['19' => '4400', '7' => '4300', '0' => '4200']],
    ];

    public static function get(string $name, mixed $else = null): mixed
    {
        $is = DB::table('ext_bxbooks_state')->where('name', $name)->value('value');

        return $is === null ? $else : json_decode($is, true);
    }

    public static function set(string $name, mixed $value): void
    {
        DB::table('ext_bxbooks_state')->updateOrInsert(['name' => $name], ['value' => json_encode($value)]);
    }

    public static function isClosed(CarbonInterface|string $day): bool
    {
        return ($until = self::get('closed')) !== null && Carbon::parse($day)->toDateString() <= $until;
    }

    /** The numbers of the tax adviser. @return array<string, mixed> */
    public static function accounts(): array
    {
        $is = (array) self::get('accounts', []);
        $chart = isset(self::CHARTS[$is['chart'] ?? '']) ? $is['chart'] : '03';

        return array_filter($is, fn ($one): bool => $one !== null && $one !== '' && $one !== []) + ['chart' => $chart, 'length' => 4, 'ways' => []] + self::CHARTS[$chart];
    }
}
