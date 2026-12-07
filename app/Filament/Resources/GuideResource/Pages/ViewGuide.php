<?php

namespace App\Filament\Resources\GuideResource\Pages;

use App\Filament\Resources\GuideResource;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;

class ViewGuide extends ViewRecord
{
    protected static string $resource = GuideResource::class;

    protected string $view = 'filament.resources.guide-resource.pages.view-guide';

    public function getTitle(): string|Htmlable
    {
        return $this->getRecord()->title;
    }

    protected function hasBreadcrumbs(): bool
    {
        return false;
    }

    protected function getHeaderActions(): array
    {
        return [Actions\EditAction::make()->label('Ubah Template')->visible(fn (): bool => GuideResource::canEdit($this->getRecord()))];
    }
}
