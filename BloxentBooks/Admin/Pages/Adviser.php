<?php

namespace Paymenter\Extensions\Others\BloxentBooks\Admin\Pages;

use App\Models\Gateway;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Support\Exceptions\Halt;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Others\BloxentBooks\Fields;
use Paymenter\Extensions\Others\BloxentBooks\Models\Cost;
use Paymenter\Extensions\Others\BloxentBooks\Models\Sent;
use Paymenter\Extensions\Others\BloxentBooks\Money;
use Paymenter\Extensions\Others\BloxentBooks\Office;
use Paymenter\Extensions\Others\BloxentBooks\Paper;
use Paymenter\Extensions\Others\BloxentBooks\Refused;
use Paymenter\Extensions\Others\BloxentBooks\State;

/** Files, closed months and the line to the bookkeeping program. */
class Adviser extends Page
{
    protected string $view = 'bxbooks::adviser';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-folder-transfer-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Books';

    protected static ?string $title = 'For the tax adviser';

    protected static ?string $slug = 'bloxent-books-adviser';

    protected static ?int $navigationSort = 5;

    public string $from = '';

    public string $to = '';

    public string $in = '';

    /** @var list<string> */
    public array $notes = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission('admin.bxbooks.view');
    }

    public static function may(): bool
    {
        return (bool) auth()->user()?->hasPermission('admin.bxbooks.update');
    }

    public function mount(): void
    {
        [$from, $to] = Profit::span('last');
        [$this->from, $this->to, $this->in] = [$from->toDateString(), $to->toDateString(), Money::currencies()[0]];
    }

    /** @return array{Carbon, Carbon} */
    private function span(): array
    {
        $this->notes = [];
        $this->validate(['from' => 'required|date_format:Y-m-d|after:2000-01-01', 'to' => 'required|date_format:Y-m-d|after_or_equal:from|before:2100-01-01', 'in' => 'required|in:'.implode(',', Money::currencies())], ['to.after_or_equal' => 'The end is before the beginning.'], ['from' => 'first day', 'to' => 'last day']);

        return [Carbon::parse($this->from)->startOfDay(), Carbon::parse($this->to)->endOfDay()];
    }

    public function table()
    {
        [$from, $to] = $this->span();
        $file = Paper::table($this->in, $from, $to);

        return response()->streamDownload(fn () => print $file, "books-$this->in-$this->from-$this->to.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function everything()
    {
        [$from, $to] = $this->span();

        return response()->download(Paper::all($this->in, $from, $to), "books-$this->in-$this->from-$this->to.zip")->deleteFileAfterSend();
    }

    public function datev()
    {
        [$from, $to] = $this->span();
        try {
            ['file' => $file, 'notes' => $this->notes] = Paper::datev($from, $to);
        } catch (Refused $e) {
            Notification::make()->title($e->getMessage())->warning()->send();

            return null;
        }

        return response()->streamDownload(fn () => print $file, "EXTF_Buchungsstapel_{$from->format('Ymd')}_{$to->format('Ymd')}.csv", ['Content-Type' => 'text/csv; charset=windows-1252']);
    }

    public function accountsAction(): Action
    {
        return Action::make('accounts')->label('Account numbers')->color('gray')->visible(fn (): bool => self::may())->modalDescription('Ask your tax adviser for these. Fields you leave empty follow the usual numbers of the chart.')->modalSubmitActionLabel('Save')
            ->fillForm(function (): array {
                $is = (array) State::get('accounts', []);

                return $is + ['chart' => '03', 'length' => 4, 'begins' => 1];
            })
            ->schema([
                Section::make()->columns(2)->contained(false)->schema([
                    TextInput::make('adviser')->label('Number of the tax adviser')->integer()->minValue(1001)->maxValue(9999999)->required(), TextInput::make('client')->label('Number of the client')->integer()->minValue(1)->maxValue(99999)->required(),
                    Select::make('chart')->label('Chart of accounts')->options(['03' => 'SKR03', '04' => 'SKR04'])->required()->selectablePlaceholder(false)->native(false), Select::make('length')->label('Length of account numbers')->options(array_combine(range(4, 8), range(4, 8)))->required()->selectablePlaceholder(false)->native(false),
                    Select::make('begins')->label('The business year begins in')->options(collect(range(1, 12))->mapWithKeys(fn (int $one): array => [$one => Carbon::create(2026, $one)->format('F')])->all())->required()->selectablePlaceholder(false)->native(false),
                    ...array_map(fn (string $name, string $label): TextInput => TextInput::make($name)->label($label)->regex('/^\d{4,9}$/'), ['money', 'fees', 'other'], ['Money, if no other is written below', 'Fees of the ways to pay', 'Costs without a number of their own']),
                ]),
                Section::make('Sales, by tax')->columns(3)->schema(array_map(fn (string $rate): TextInput => TextInput::make("sales.$rate")->label("$rate %")->regex('/^\d{4,9}$/'), ['19', '7', '0'])),
                Section::make('Money, by way to pay')->columns(2)->schema(fn (): array => [TextInput::make('ways.0')->label('By hand')->regex('/^\d{4,9}$/'), ...Gateway::orderBy('name')->get()->map(fn (Gateway $one): TextInput => TextInput::make("ways.$one->id")->label($one->name)->regex('/^\d{4,9}$/'))->all()]),
            ])
            ->action(function (array $data): void {
                abort_unless(self::may(), 403);
                foreach (['sales', 'ways'] as $one) {
                    $data[$one] = array_filter((array) ($data[$one] ?? []), filled(...));
                }
                $data['sales'] += State::CHARTS[$data['chart']]['sales'];
                State::set('accounts', $data);
                Notification::make()->title('Saved')->success()->send();
            });
    }

    public function closeAction(): Action
    {
        return Action::make('close')->label('Close a time')->color('gray')->visible(fn (): bool => self::may())->modalDescription('When your tax adviser has the files, close the time. Nobody can add, change or delete a cost in it until you open it again.')->modalSubmitActionLabel('Close it')
            ->schema([Fields::day('until', 'Up to and with this day')->required()->default(fn () => State::get('closed') ?? now()->subMonthNoOverflow()->endOfMonth())->maxDate(now())])
            ->action(function (array $data): void {
                abort_unless(self::may(), 403);
                State::set('closed', Carbon::parse($data['until'])->toDateString());
                Notification::make()->title('Closed')->success()->send();
            });
    }

    public function openAction(): Action
    {
        return Action::make('open')->label('Open again')->link()->visible(fn (): bool => self::may() && State::get('closed') !== null)->requiresConfirmation()->modalHeading('Open the closed time again?')->modalDescription('Costs in it can be changed then. What your tax adviser already has may no longer fit.')->modalSubmitActionLabel('Open it')
            ->action(function (): void {
                abort_unless(self::may(), 403);
                State::set('closed', null);
            });
    }

    public function connectAction(): Action
    {
        return Action::make('connect')->label(fn (): string => Office::on() ? 'Settings' : 'Connect')->color(fn (): string => Office::on() ? 'gray' : 'primary')->visible(fn (): bool => self::may())->modalHeading('Lexware Office')->modalDescription('Make a key for the public API in the settings of Lexware Office. Paid bills in euros go there with their PDF, each once.')->modalSubmitActionLabel('Save')
            ->fillForm(fn (): array => ['key' => null] + (array) State::get('lexware', []) + ['since' => now()->startOfMonth()->toDateString(), 'sales' => true, 'costs' => true, 'papers' => true])
            ->schema([
                TextInput::make('key')->label('Key')->password()->revealable()->autocomplete('off')->maxLength(300)->required(fn (): bool => ! Office::on())->placeholder(fn (): ?string => Office::on() ? 'Stays as it is' : null)->live(onBlur: true),
                Select::make('category')->label('Sales belong to')->required()->native(false)->searchable()->options(fn (callable $get): array => filled($get('key')) || Office::on() ? rescue(fn (): array => Office::categories('income', $get('key') ?: null), [], false) : [])->helperText('The list comes from Lexware as soon as the key is there.'),
                Fields::day('since', 'Beginning with bills of')->required(),
                Toggle::make('sales')->label('Send paid bills'), Toggle::make('papers')->label('With their PDF'), Toggle::make('costs')->label('Send costs, with their files'),
            ])
            ->action(function (array $data): void {
                abort_unless(self::may(), 403);
                try {
                    $name = Office::who(filled($data['key'] ?? null) ? trim($data['key']) : null);
                } catch (\Throwable $e) {
                    Notification::make()->title($e instanceof Refused ? $e->getMessage() : 'Lexware does not answer.')->danger()->send();
                    throw new Halt;
                }
                Office::connect($data);
                Notification::make()->title("Connected with $name")->success()->send();
            });
    }

    public function partAction(): Action
    {
        return Action::make('part')->label('Disconnect')->link()->color('danger')->visible(fn (): bool => self::may() && Office::on())->requiresConfirmation()->modalDescription('The key is deleted here. What is already in Lexware stays there, and this shop remembers what it sent.')->modalSubmitActionLabel('Disconnect')
            ->action(function (): void {
                abort_unless(self::may(), 403);
                State::set('lexware', ['key' => null] + (array) State::get('lexware', []));
            });
    }

    public function again(int $id): void
    {
        abort_unless(self::may(), 403);
        Sent::where('state', 'refused')->whereKey($id)->update(['state' => 'asked', 'said' => null, 'next_at' => null, 'tries' => 0]);
    }

    protected function getViewData(): array
    {
        $refused = Sent::where('state', 'refused')->latest('id')->limit(30)->get();
        $bills = DB::table('invoices')->whereIn('id', $refused->where('what', 'bill')->pluck('of'))->pluck('number', 'id');
        $costs = Cost::findMany($refused->where('what', 'cost')->pluck('of'))->pluck('what', 'id');

        return ['currencies' => Money::currencies(), 'closed' => State::get('closed'), 'on' => Office::on(), 'said' => State::get('lexware_said'), 'there' => Sent::where('state', 'there')->count(), 'ready' => ! empty(State::get('accounts')['adviser']),
            'refused' => $refused->map(fn (Sent $one): array => ['id' => $one->id, 'name' => $one->what === 'bill' ? 'Bill '.($bills[$one->of] ?? $one->of) : (string) ($costs[$one->of] ?? 'A deleted cost'), 'said' => $one->said])->all()];
    }
}
