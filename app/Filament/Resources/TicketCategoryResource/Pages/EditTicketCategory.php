<?php

namespace App\Filament\Resources\TicketCategoryResource\Pages;

use App\Filament\Resources\TicketCategoryResource;
use App\Support\Tickets\TicketCategoryManagement;
use App\Support\Tickets\TicketCategorySelection;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditTicketCategory extends EditRecord
{
    protected static string $resource = TicketCategoryResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['category_name'] = TicketCategorySelection::label($this->getRecord());
        unset($data['type'], $data['main_category'], $data['sub_category']);

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return TicketCategoryManagement::apply($data, $this->getRecord());
    }

    protected function getHeaderActions(): array
    {
        return [Actions\DeleteAction::make()];
    }
}
