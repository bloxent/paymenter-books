<?php

namespace Paymenter\Extensions\Others\BloxentBooks\Admin\Resources\CostResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Paymenter\Extensions\Others\BloxentBooks\Admin\Resources\CostResource;
use Paymenter\Extensions\Others\BloxentBooks\Fields;

class ManageCosts extends ManageRecords
{
    protected static string $resource = CostResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New cost')->using(fn (array $data) => Fields::keep(new (CostResource::getModel()), $data))];
    }
}
