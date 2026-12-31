<?php

namespace Paymenter\Extensions\Others\BloxentBooks\Admin\Resources\KindResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Paymenter\Extensions\Others\BloxentBooks\Admin\Resources\KindResource;

class ManageKinds extends ManageRecords
{
    protected static string $resource = KindResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New kind')];
    }
}
