<?php

namespace App\Filament\Resources\TicketCategoryResource\Pages;

use App\Filament\Resources\TicketCategoryResource;
use App\Support\Tickets\TicketCategoryManagement;
use Filament\Resources\Pages\CreateRecord;

class CreateTicketCategory extends CreateRecord
{
    protected static string $resource = TicketCategoryResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return TicketCategoryManagement::apply($data);
    }
}
