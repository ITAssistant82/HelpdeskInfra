<?php

namespace App\Filament\Pages;

use App\Filament\Resources\GuideResource;
use App\Support\ManualGuides\ManualGuideRepository;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use UnitEnum;

class ManualGuide extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-book-open';

    protected static string|UnitEnum|null $navigationGroup = 'Panduan';

    protected static ?string $navigationLabel = 'Manual Guide';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'manual-guide';

    protected static ?string $title = 'Manual Guide';

    protected string $view = 'filament.pages.manual-guide';

    #[Url(as: 'guide', except: 'dasar-penggunaan')]
    public string $guide = 'dasar-penggunaan';

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user && $user->is_active && (
            $user->canAccessPanel(Filament::getPanel('admin'))
            || $user->hasAnyRole(['superuser', 'administrator'])
        );
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    protected function getViewData(): array
    {
        $repository = app(ManualGuideRepository::class);
        $user = Auth::user();
        $activeGuide = $repository->findFor($user, $this->guide);

        abort_unless($activeGuide, 404);

        return [
            'guides' => $repository->allFor($user),
            'activeGuide' => $activeGuide,
            'articlesUrl' => GuideResource::canAccess() ? GuideResource::getUrl('index') : null,
        ];
    }
}
