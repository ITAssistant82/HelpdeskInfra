<?php

namespace App\Filament\Resources\GuideResource\Pages;

use App\Filament\Resources\GuideResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListGuides extends ListRecords
{
    protected static string $resource = GuideResource::class;

    public function getSubheading(): ?string
    {
        return 'Pilih form, unduh file yang dibutuhkan, lalu isi sesuai petunjuk.';
    }

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()->label('Tambah Template Form')->icon('heroicon-o-plus')->url(fn (): string => static::getResource()::getUrl('create'))];
    }
}
