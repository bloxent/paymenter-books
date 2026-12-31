<?php

namespace Paymenter\Extensions\Others\BloxentBooks;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Paymenter\Extensions\Others\BloxentBooks\Models\Cost;
use ZipArchive;

/** Files for the tax adviser. */
class Paper
{
    /** The headings of the booking batch, format version 13, as DATEV describes it for developers. */
    private static function heads(): array
    {
        $pairs = fn (string $a, string $b, int $many): array => array_merge(...array_map(fn (int $n): array => ["$a $n", "$b $n"], range(1, $many)));

        return ['Umsatz (ohne Soll/Haben-Kz)', 'Soll/Haben-Kennzeichen', 'WKZ Umsatz', 'Kurs', 'Basis-Umsatz', 'WKZ Basis-Umsatz', 'Konto', 'Gegenkonto (ohne BU-Schlüssel)', 'BU-Schlüssel', 'Belegdatum', 'Belegfeld 1', 'Belegfeld 2', 'Skonto', 'Buchungstext', 'Postensperre', 'Diverse Adressnummer', 'Geschäftspartnerbank', 'Sachverhalt', 'Zinssperre', 'Beleglink',
            ...$pairs('Beleginfo - Art', 'Beleginfo - Inhalt', 8), 'KOST1 - Kostenstelle', 'KOST2 - Kostenstelle', 'KOST-Menge', 'EU-Mitgliedstaat u. UStID (Bestimmung)', 'EU-Steuersatz (Bestimmung)', 'Abw. Versteuerungsart', 'Sachverhalt L+L', 'Funktionsergänzung L+L', 'BU 49 Hauptfunktiontyp', 'BU 49 Hauptfunktionsnummer', 'BU 49 Funktionsergänzung',
            ...$pairs('Zusatzinformation - Art', 'Zusatzinformation - Inhalt', 20), 'Stück', 'Gewicht', 'Zahlweise', 'Forderungsart', 'Veranlagungsjahr', 'Zugeordnete Fälligkeit', 'Skontotyp', 'Auftragsnummer', 'Buchungstyp', 'USt-Schlüssel (Anzahlungen)', 'EU-Mitgliedstaat (Anzahlungen)', 'Sachverhalt L+L (Anzahlungen)', 'EU-Steuersatz (Anzahlungen)', 'Erlöskonto (Anzahlungen)', 'Herkunft-Kz', 'Leerfeld', 'KOST-Datum',
            'SEPA-Mandatsreferenz', 'Skontosperre', 'Gesellschaftername', 'Beteiligtennummer', 'Identifikationsnummer', 'Zeichnernummer', 'Postensperre bis', 'Bezeichnung SoBil-Sachverhalt', 'Kennzeichen SoBil-Buchung', 'Festschreibung', 'Leistungsdatum', 'Datum Zuord. Steuerperiode', 'Fälligkeit', 'Generalumkehr', 'Steuersatz', 'Land', 'Abrechnungsreferenz', 'BVV-Position', 'EU-Mitgliedstaat u. UStID (Ursprung)', 'EU-Steuersatz (Ursprung)', 'Abw. Skontokonto'];
    }

    /** One table with everything that moved. */
    public static function table(string $currency, Carbon $from, Carbon $to): string
    {
        $out = fopen('php://temp', 'w+');
        fwrite($out, "\u{FEFF}"); // So that table programs read the letters right.
        $line = fn (array $one) => fputcsv($out, array_map(self::safe(...), $one), ';', '"', '');
        $line(['date', 'what', 'number', 'text', 'gross', 'tax_rate', 'tax', 'net', 'currency', 'country', 'kind', 'node', 'reference']);
        $sum = fn (float $one): string => number_format($one, 2, '.', '');
        $moves = (new Money($currency))->moves($from, $to)->reject(fn (object $one): bool => $one->credit);
        $ways = DB::table('extensions')->pluck('name', 'id');
        $numbers = self::numbers($moves);
        foreach ($moves as $one) {
            $net = round(Money::net($one->gross, $one->rate), 2);
            abs($one->gross) >= 0.005 && $line([substr($one->at, 0, 10), $one->back ? 'given back' : 'income', $numbers[$one->invoice], (string) ($ways[$one->gateway] ?? 'by hand'), $sum($one->gross), $sum($one->rate), $sum($one->gross - $net), $sum($net), $currency, $one->country, '', '', $one->reference]);
            $one->fee > 0 && $line([substr($one->at, 0, 10), 'fee', $numbers[$one->invoice], (string) ($ways[$one->gateway] ?? ''), $sum(-$one->fee), '0.00', '0.00', $sum(-$one->fee), $currency, '', 'Fees of the ways to pay', '', $one->reference]);
        }
        foreach (self::costs($currency, $from, $to) as $one) {
            $line([$one->paid_on->toDateString(), 'cost', (string) $one->number, trim("$one->who: $one->what", ': '), $sum(-$one->amount), $sum($one->tax_rate), $sum(-$one->tax()), $sum($one->tax() - $one->amount), $currency, '', (string) $one->kind?->name, (string) $one->node, '']);
        }
        rewind($out);

        return stream_get_contents($out);
    }

    /**
     * A booking batch for DATEV. Every movement is booked against the account of the money.
     *
     * @return array{file: string, notes: list<string>}
     */
    public static function datev(Carbon $from, Carbon $to): array
    {
        $is = State::accounts();
        foreach (['adviser' => 'number of the tax adviser', 'client' => 'number of the client'] as $key => $name) {
            empty($is[$key]) && throw new Refused("The $name is missing. Write it under “Account numbers”.");
        }
        $month = (int) ($is['begins'] ?? 1);
        $year = $from->copy()->startOfMonth()->month($month);
        $year > $from && $year->subYear();
        $to->copy()->startOfDay() >= $year->copy()->addYear() && throw new Refused('One file is for one business year. Choose a time inside of one.');
        $count = count($heads = self::heads());
        $rows = $notes = [];
        $book = function (float $sum, string $side, string $account, string $against, string $at, string $number, string $text, string $key = '', string $place = '') use (&$rows, $count): void {
            if (abs($sum) < 0.005) {
                return;
            }
            $row = array_fill(0, $count, '');
            $q = fn (string $one): string => '"'.str_replace('"', '""', $one).'"';
            $day = Carbon::parse($at);
            [$row[0], $row[1], $row[2], $row[6], $row[7], $row[8], $row[9], $row[10], $row[13]] = [number_format(abs($sum), 2, ',', ''), $q($side), '"EUR"', $account, $against, $key === '' ? '' : $q($key), $day->format('dm'), $q(mb_substr((string) preg_replace('/[^A-Za-z0-9_$&%*+\-\/]/', '', $number), 0, 36)), $q(mb_substr((string) preg_replace('/\s+/', ' ', $text), 0, 60))];
            $place !== '' && $row[36] = $q(mb_substr((string) preg_replace('/[^\w ]/u', ' ', $place), 0, 36));
            $row[113] = '0';
            $rows[] = implode(';', $row);
        };
        $moves = (new Money('EUR'))->moves($from, $to)->reject(fn (object $one): bool => $one->credit);
        $numbers = self::numbers($moves);
        $people = DB::table('invoices as i')->join('users as u', 'u.id', '=', 'i.user_id')->whereIn('i.id', $moves->pluck('invoice')->unique())->selectRaw("i.id, trim(concat(coalesce(u.first_name, ''), ' ', coalesce(u.last_name, ''))) as name")->pluck('name', 'id');
        foreach ($moves as $one) {
            $money = (string) ($is['ways'][$one->gateway ?? 0] ?? $is['money']);
            $rate = self::rate($one->rate);
            $sales = (string) ($is['sales'][$rate] ?? '');
            if ($sales === '') {
                $notes["sales $rate"] = "There is no account for sales with $rate % tax. They stand on the account for 0 %: tell your tax adviser, or add one.";
                $sales = (string) $is['sales']['0'];
            }
            $foreign = ! in_array($one->country, ['', 'DE', 'all'], true) && $one->rate > 0;
            $foreign && $notes['abroad'] = 'Some sales have the tax of another country. Your tax adviser has to book those as sales abroad; the page “Profit” shows them by country.';
            $book($one->gross, $one->gross > 0 ? 'S' : 'H', $money, $sales, $one->at, $numbers[$one->invoice], trim(($one->back ? 'Erstattung ' : '').($people[$one->invoice] ?? '')) ?: 'Kunde');
            $book($one->fee, 'S', (string) $is['fees'], $money, $one->at, $numbers[$one->invoice], 'Zahlungsgebühr');
        }
        foreach (self::costs('EUR', $from, $to) as $one) {
            $rate = self::rate($one->tax_rate);
            $key = ['19' => '0009', '7' => '0008', '0' => ''][$rate] ?? null;
            $key === null && $notes["cost $rate"] = "Costs with $rate % tax have no key of their own in the file. Your tax adviser has to look at them.";
            $account = (string) ($one->kind?->account ?: $is['other']);
            $one->kind?->account || $notes['kind'.$one->kind_id] = 'The kind “'.($one->kind?->name ?? 'without a kind').'” has no account number. Its costs stand on '.$is['other'].'.';
            $book($one->amount, $one->amount > 0 ? 'S' : 'H', $account, (string) $is['money'], $one->paid_on->toDateString(), (string) $one->number, trim("$one->who $one->what"), Money::$back ? (string) $key : '', (string) $one->node);
        }
        count($rows) > 99_999 && throw new Refused('These are more than 99,999 bookings, more than one file may have. Choose a shorter time.');
        $rows || throw new Refused('There is nothing in euros in this time.');
        $head = ['"EXTF"', '700', '21', '"Buchungsstapel"', '13', now()->format('YmdHisv'), '', '"RE"', '"Bloxent"', '""', (int) $is['adviser'], (int) $is['client'], $year->format('Ymd'), (int) $is['length'], $from->format('Ymd'), $to->format('Ymd'), '"Shop '.$from->format('d.m.Y').'"', '""', '1', '0', '0', '"EUR"', '', '""', '', '', '"'.$is['chart'].'"', '', '', '""', '""'];

        return ['file' => self::west(implode(';', $head)."\r\n".implode(';', $heads)."\r\n".implode("\r\n", $rows)."\r\n"), 'notes' => array_values($notes)];
    }

    /** Everything in one file: the table, the batch if there is one, and the papers of the costs. Returns the path. */
    public static function all(string $currency, Carbon $from, Carbon $to): string
    {
        $path = tempnam(sys_get_temp_dir(), 'bxb');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('movements.csv', self::table($currency, $from, $to));
        foreach (self::costs($currency, $from, $to) as $one) {
            if ($one->file && Storage::disk('local')->exists($one->file)) {
                $zip->addFile(Storage::disk('local')->path($one->file), 'papers/'.self::name($one));
            }
        }
        $zip->close();

        return $path;
    }

    public static function name(Cost $one): string
    {
        return $one->paid_on->toDateString().'-'.$one->id.'-'.(trim((string) preg_replace('/[^\p{L}\p{N}]+/u', '-', "$one->who $one->what"), '-') ?: 'paper').'.'.pathinfo((string) $one->file, PATHINFO_EXTENSION);
    }

    private static function costs(string $currency, Carbon $from, Carbon $to)
    {
        return Cost::with('kind')->where('currency', $currency)->whereBetween('paid_on', [$from->toDateString(), $to->toDateString()])->orderBy('paid_on')->orderBy('id')->get();
    }

    /** @return array<int, string> */
    private static function numbers($moves): array
    {
        $all = [];
        foreach ($moves->pluck('invoice')->unique()->chunk(1000) as $some) {
            $all += DB::table('invoices')->whereIn('id', $some)->pluck('number', 'id')->map(fn (?string $number, int $id): string => $number ?: (string) $id)->all();
        }

        return $all;
    }

    private static function rate(float $rate): string
    {
        return rtrim(rtrim(number_format($rate, 2, '.', ''), '0'), '.') ?: '0';
    }

    /** DATEV reads the letters of western Windows. What is not among them is written as near as possible. */
    private static function west(string $text): string
    {
        return implode('', array_map(function (string $one): string {
            $is = strlen($one) === 1 ? $one : mb_convert_encoding($one, 'Windows-1252', 'UTF-8');

            if ($is !== '?' || $one === '?') {
                return $is;
            }

            return preg_replace('/[^\x20-\x7e]/', '', (string) (transliterator_transliterate('Any-Latin; Latin-ASCII', $one) ?: '')) ?: '?';
        }, mb_str_split($text)));
    }

    /** A field that begins like a formula is one for table programs, and customers choose their names. */
    private static function safe(string $field): string
    {
        return preg_match('/^[=+@\t\r]|^-(?![\d.]+$)/', $field) ? "'$field" : $field;
    }
}
