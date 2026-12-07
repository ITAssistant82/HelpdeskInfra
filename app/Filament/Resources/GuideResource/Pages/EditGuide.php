<?php

namespace App\Filament\Resources\GuideResource\Pages;

use App\Filament\Resources\GuideResource;
use App\Support\FormTemplates\FormTemplateData;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditGuide extends EditRecord
{
    protected static string $resource = GuideResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return FormTemplateData::forForm($data);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return FormTemplateData::forStorage($data);
    }

    protected function getHeaderActions(): array
    {
        return [Actions\DeleteAction::make(), Actions\ForceDeleteAction::make(), Actions\RestoreAction::make()];
    }
}
