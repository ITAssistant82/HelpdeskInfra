<?php

namespace App\Filament\Resources\GuideResource\Pages;

use App\Filament\Resources\GuideResource;
use App\Support\FormTemplates\FormTemplateData;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;

class CreateGuide extends CreateRecord
{
    protected static string $resource = GuideResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data = FormTemplateData::forStorage($data);
        $data['created_by'] = Auth::id();

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
