<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TicketCategoryResource\Pages;
use App\Models\TicketCategory;
use App\Support\Tickets\TicketCategorySelection;
use Filament\Actions;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class TicketCategoryResource extends Resource
{
    protected static ?string $model = TicketCategory::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-tag';

    protected static ?string $navigationLabel = 'Kategori Tiket';

    protected static string|\UnitEnum|null $navigationGroup = 'Ticketing';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'sub_category';

    public static function canAccess(): bool
    {
        return Auth::user()?->isStaff() ?? false;
    }

    public static function canViewAny(): bool
    {
        return static::canAccess();
    }

    public static function canCreate(): bool
    {
        return Auth::user()?->can('create_ticket_category') ?? false;
    }

    public static function canEdit(Model $record): bool
    {
        return Auth::user()?->can('view_any_ticket_category') ?? false;
    }

    public static function canDelete(Model $record): bool
    {
        return Auth::user()?->can('view_any_ticket_category') ?? false;
    }

    public static function getCreateAuthorizationResponse(): Response
    {
        return static::canCreate() ? Response::allow() : Response::deny();
    }

    public static function getEditAuthorizationResponse(Model $record): Response
    {
        return static::canEdit($record) ? Response::allow() : Response::deny();
    }

    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        return static::canDelete($record) ? Response::allow() : Response::deny();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->schema([
            Forms\Components\TextInput::make('category_name')
                ->label('Nama Kategori')
                ->required()
                ->trim()
                ->maxLength(fn (?TicketCategory $record): int => max(255, $record ? Str::length(TicketCategorySelection::label($record)) : 0))
                ->columnSpanFull(),
            Forms\Components\Textarea::make('description')->label('Deskripsi')->columnSpanFull(),
            Forms\Components\Toggle::make('is_active')->label('Aktif')->default(true),
            Forms\Components\Toggle::make('it_only')
                ->label('Khusus IT')
                ->helperText('Aktifkan agar kategori hanya dapat dipilih tim IT dan tidak muncul untuk pengguna biasa.')
                ->default(false),
            Forms\Components\Toggle::make('needs_approval')->label('Butuh Persetujuan?')->helperText('Tiket dengan kategori ini otomatis memerlukan approval'),
            Forms\Components\Select::make('assigned_team')->label('Tim Penanganan')->options(['helpdesk_l1' => 'Helpdesk L1', 'it_infra_l1' => 'IT Infra L1', 'it_infra_l2' => 'IT Infrastructure L2', 'network_team' => 'Network Team', 'm365_team' => 'M365 Team', 'security_soc' => 'Security SOC'])->nullable(),
        ]);
    }

    public static function getRecordTitle(?Model $record): ?string
    {
        return $record instanceof TicketCategory ? TicketCategorySelection::label($record) : null;
    }

    public static function table(Table $table): Table
    {
        $table->defaultSort(fn (Builder $query): Builder => TicketCategorySelection::orderForDisplay($query));

        return $table->columns([Tables\Columns\TextColumn::make('category_name')
            ->label('Kategori')
            ->state(fn (TicketCategory $record): string => TicketCategorySelection::label($record))
            ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(fn (Builder $query): Builder => $query
                ->where('main_category', 'like', "%{$search}%")
                ->orWhere('sub_category', 'like', "%{$search}%")))
            ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('main_category', $direction)->orderBy('sub_category', $direction)),
            Tables\Columns\IconColumn::make('is_active')->label('Aktif')->boolean(),
            Tables\Columns\IconColumn::make('it_only')->label('Khusus IT')->boolean(),
            Tables\Columns\IconColumn::make('needs_approval')->label('Approval')->boolean()->trueIcon('heroicon-o-check-badge')->falseIcon('heroicon-o-x-mark'), Tables\Columns\TextColumn::make('assigned_team')->label('Tim')->formatStateUsing(fn ($state) => match ($state) {
                'helpdesk_l1' => 'Helpdesk L1', 'it_infra_l1' => 'IT Infra L1', 'it_infra_l2' => 'IT Infra L2', 'network_team' => 'Network', 'm365_team' => 'M365', 'security_soc' => 'Security', default => $state ?? '-',
            }), ])->filters([
                Tables\Filters\SelectFilter::make('id')
                    ->label('Kategori')
                    ->options(fn (): array => TicketCategorySelection::orderForDisplay(TicketCategory::query())->get()
                        ->mapWithKeys(fn (TicketCategory $category): array => [$category->id => TicketCategorySelection::label($category)])->all())
                    ->searchable(),
                Tables\Filters\TernaryFilter::make('is_active')->label('Status')->placeholder('Semua')->trueLabel('Aktif')->falseLabel('Nonaktif'),
                Tables\Filters\TernaryFilter::make('it_only')->label('Khusus IT')->placeholder('Semua kategori')->trueLabel('Khusus IT')->falseLabel('Untuk pengguna umum'),
            ])->actions([Actions\EditAction::make()])->bulkActions([Actions\BulkActionGroup::make([Actions\DeleteBulkAction::make()])]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getWidgets(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListTicketCategories::route('/'), 'create' => Pages\CreateTicketCategory::route('/create'), 'edit' => Pages\EditTicketCategory::route('/{record}/edit')];
    }
}
