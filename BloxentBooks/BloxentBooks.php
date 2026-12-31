<?php

namespace Paymenter\Extensions\Others\BloxentBooks;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Extension;
use App\Helpers\ExtensionHelper;
use App\Models\InvoiceTransaction;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Paymenter\Extensions\Others\BloxentBooks\Admin\Resources\CostResource\Pages\ManageCosts;
use Paymenter\Extensions\Others\BloxentBooks\Admin\Resources\KindResource\Pages\ManageKinds;
use Paymenter\Extensions\Others\BloxentBooks\Admin\Resources\RepeatResource\Pages\ManageRepeats;
use Paymenter\Extensions\Others\BloxentBooks\Models\Cost;
use Paymenter\Extensions\Others\BloxentBooks\Models\Kind;
use Paymenter\Extensions\Others\BloxentBooks\Models\Repeat;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[ExtensionMeta(
    name: 'Books',
    description: 'What your hosting costs and what is left: costs with their bills, profit for each product and each node, files for the tax adviser, DATEV and Lexware Office.',
    version: '1.0.0',
    author: 'Bloxent by Zrzur',
    url: 'https://github.com/bloxent/paymenter-books',
    icon: 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAxMjggMTI4IiBmaWxsPSJub25lIj48cmVjdCB4PSIxNiIgeT0iMTIiIHdpZHRoPSI5NiIgaGVpZ2h0PSIxMDQiIHJ4PSIxNCIgZmlsbD0iIzU3NTE5OSIvPjxwYXRoIGQ9Ik0xNiAyNmExNCAxNCAwIDAgMSAxNC0xNGg4djEwNGgtOGExNCAxNCAwIDAgMS0xNC0xNHoiIGZpbGw9IiM4RTg3RTAiLz48cmVjdCB4PSI1MCIgeT0iNzAiIHdpZHRoPSIxMiIgaGVpZ2h0PSIyOCIgcng9IjQiIGZpbGw9IiNFQUU2RkMiLz48cmVjdCB4PSI2OSIgeT0iNTIiIHdpZHRoPSIxMiIgaGVpZ2h0PSI0NiIgcng9IjQiIGZpbGw9IiNFQUU2RkMiLz48cmVjdCB4PSI4OCIgeT0iMzAiIHdpZHRoPSIxMiIgaGVpZ2h0PSI2OCIgcng9IjQiIGZpbGw9IiNGMkFCNjIiLz48L3N2Zz4='
)]
class BloxentBooks extends Extension
{
    private const string PATH = 'extensions/Others/BloxentBooks/database/migrations';

    public function getConfig($values = []): array
    {
        return [['name' => 'back', 'type' => 'checkbox', 'label' => 'I get the tax inside my costs back', 'default' => true, 'required' => false, 'description' => 'Off for small businesses that do not charge tax. Costs then count with their tax.']];
    }

    public function boot(): void
    {
        Money::$back = filter_var($this->config('back') ?? true, FILTER_VALIDATE_BOOLEAN);
        View::addNamespace('bxbooks', __DIR__.'/resources/views');
        foreach ([Cost::class, Repeat::class, Kind::class] as $one) {
            Gate::policy($one, BooksPolicy::class);
        }
        Event::listen('permissions', fn (): array => ['admin.bxbooks.view' => 'See costs and profit, and download files for the tax adviser', 'admin.bxbooks.update' => 'Write down costs, close months, and connect Lexware Office']);
        FilamentView::registerRenderHook(PanelsRenderHook::PAGE_END, fn () => view('bxbooks::by'), [ManageCosts::class, ManageRepeats::class, ManageKinds::class]);
        // Paymenter only keeps how much was given back, not when.
        Event::listen('eloquent.updated: '.InvoiceTransaction::class, function (InvoiceTransaction $one): void {
            $more = round((float) $one->refunded_amount - (float) $one->getRawOriginal('refunded_amount'), 2);
            $more > 0 && DB::table('ext_bxbooks_refunds')->insert(['transaction_id' => $one->id, 'amount' => $more, 'at' => now()]);
        });
        Route::middleware(['web', 'auth', 'throttle:60,1'])->get('/admin/bloxent-books/paper/{cost}', function (int $cost): StreamedResponse {
            abort_unless(auth()->user()?->hasPermission('admin.bxbooks.view'), 403);
            $cost = Cost::findOrFail($cost);
            abort_unless($cost->file && Storage::disk('local')->exists($cost->file), 404);
            $kind = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'][strtolower(pathinfo($cost->file, PATHINFO_EXTENSION))] ?? null;

            return Storage::disk('local')->response($cost->file, Paper::name($cost), ['Content-Type' => $kind ?? 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox", 'Cache-Control' => 'private, no-store'], $kind ? 'inline' : 'attachment');
        })->name('bxbooks.paper');
        if (app()->runningInConsole()) {
            Schedule::call(fn () => Repeat::run())->name('bxbooks-repeats')->hourlyAt(7)->withoutOverlapping(30)->onOneServer();
            Schedule::call(fn () => Office::run())->name('bxbooks-lexware')->everyFiveMinutes()->withoutOverlapping(15)->onOneServer();
        }
    }

    public function installed(): void
    {
        ExtensionHelper::runMigrations(self::PATH);
    }

    public function upgraded($old = null): void
    {
        ExtensionHelper::runMigrations(self::PATH);
    }

    public function uninstalled(): void
    {
        ExtensionHelper::rollbackMigrations(self::PATH);
        Storage::disk('local')->deleteDirectory('bxbooks');
    }
}
