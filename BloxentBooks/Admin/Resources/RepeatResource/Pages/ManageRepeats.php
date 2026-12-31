<?php

namespace Paymenter\Extensions\Others\BloxentBooks\Admin\Resources\RepeatResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Paymenter\Extensions\Others\BloxentBooks\Admin\Resources\RepeatResource;
use Paymenter\Extensions\Others\BloxentBooks\Models\Repeat;

class ManageRepeats extends ManageRecords
{
    protected static string $resource = RepeatResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New')->after(fn () => Repeat::run())];
    }
}
