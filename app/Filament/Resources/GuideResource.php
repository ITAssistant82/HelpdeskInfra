<?php

namespace App\Filament\Resources;

use App\Filament\Resources\GuideResource\Pages;
use App\Models\Guide;
use App\Rules\FormTemplateUpload;
use App\Support\FormTemplates\FormTemplateData;
use App\Support\FormTemplates\FormTemplateFiles;
use Filament\Actions;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Columns\Layout\View as LayoutView;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class GuideResource extends Resource
{
    protected static ?string $model = Guide::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-arrow-down';

    protected static ?string $navigationLabel = 'Template Form';

    protected static string|\UnitEnum|null $navigationGroup = 'Panduan';

    protected static ?string $navigationParentItem = 'Manual Guide';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'Template Form';

    protected static ?string $pluralModelLabel = 'Template Form';

    protected static ?string $recordTitleAttribute = 'title';

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user && $user->is_active && ($user->isStaff() || $user->hasRole('user'));
    }

    public static function canViewAny(): bool
    {
        return static::canAccess();
    }

    public static function canCreate(): bool
    {
        return Auth::user()?->can('create_guide') ?? false;
    }

    public static function canEdit(Model $record): bool
    {
        return Auth::user()?->can('view_any_guide') ?? false;
    }

    public static function canDelete(Model $record): bool
    {
        return Auth::user()?->can('view_any_guide') ?? false;
    }

    public static function canView(Model $record): bool
    {
        return static::canAccess()
            && (Auth::user()?->isStaff() || $record->is_active);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        if (! Auth::user()?->isStaff()) {
            $query->where('is_active', true);
        }

        return $query;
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
        return $schema->columns(2)->schema([
            Section::make('Informasi Form')
                ->description('Gunakan satu item untuk satu form. Tambahkan beberapa format file bila diperlukan.')
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    Forms\Components\TextInput::make('title')
                        ->label('Nama Form')
                        ->placeholder('Contoh: Form Peminjaman Perangkat')
                        ->required()
                        ->maxLength(255),
                    Forms\Components\Select::make('category')
                        ->label('Kategori')
                        ->options(static::categories())
                        ->placeholder('Pilih kategori')
                        ->nullable(),
                    Forms\Components\RichEditor::make('content')
                        ->label('Keterangan & Petunjuk Pengisian')
                        ->helperText('Jelaskan kegunaan form, bagian yang perlu diisi, dan ke mana form dikirim setelah lengkap.')
                        ->nullable()
                        ->columnSpanFull(),
                ]),
            Section::make('File Unduhan')
                ->description('Unggah dokumen kosong yang siap diisi pengguna.')
                ->columnSpanFull()
                ->schema([
                    Forms\Components\FileUpload::make('attachments')
                        ->label('File Template')
                        ->multiple()
                        ->disk('local')
                        ->directory('form-templates')
                        ->visibility('private')
                        ->acceptedFileTypes(FormTemplateUpload::MIME_TYPES)
                        ->storeFileNamesIn('attachment_names')
                        ->fetchFileInformation(false)
                        ->previewable(false)
                        ->preventFilePathTampering(allowFilePathUsing: function (string $file, ?Guide $record): bool {
                            return $record && in_array($file, FormTemplateData::forForm($record->attributesToArray())['attachments'], true);
                        })
                        ->getUploadedFileUsing(function (string $file, string|array|null $storedFileNames, ?Guide $record): array {
                            $info = $record ? collect(app(FormTemplateFiles::class)->filesFor(Auth::user(), $record))->firstWhere('path', $file) : null;

                            return [
                                'name' => (is_array($storedFileNames) ? ($storedFileNames[$file] ?? null) : $storedFileNames) ?? basename($file),
                                'size' => $info['size'] ?? 0,
                                'type' => null,
                                'url' => $info['url'] ?? null,
                            ];
                        })
                        ->maxSize(12288)
                        ->required(fn (Get $get): bool => (bool) $get('is_active'))
                        ->helperText('PDF, Word (.docx), atau Excel (.xlsx), maksimal 12 MB per file. Nama asli file ditampilkan saat diunduh.'),
                ]),
            Forms\Components\TextInput::make('order')
                ->label('Urutan Tampil')
                ->numeric()
                ->default(0),
            Forms\Components\Toggle::make('is_active')
                ->label('Aktif')
                ->helperText('Form aktif dapat dilihat pengguna. Nonaktifkan untuk menyimpan draf.')
                ->live()
                ->default(true),
        ]);
    }

    public static function categories(): array
    {
        return [
            'Service Request' => 'Permintaan Layanan',
            'Hardware' => 'Perangkat & Aset',
            'Software' => 'Aplikasi & Lisensi',
            'Network' => 'Jaringan',
            'Account' => 'Akun & Akses',
            'Incident' => 'Pelaporan Kendala',
            'General' => 'Umum',
        ];
    }

    public static function table(Table $table): Table
    {
        $isStaff = Auth::user()?->isStaff() ?? false;

        return $table
            ->contentGrid(['md' => 2, 'lg' => 3])
            ->columns([
                Tables\Columns\TextColumn::make('title')->searchable()->sortable()->hidden(),
                Tables\Columns\TextColumn::make('category')->searchable()->hidden(),
                LayoutView::make('filament.resources.guide-resource.components.guide-card'),
            ])
            ->defaultSort('order')
            ->defaultPaginationPageOption(12)
            ->paginated([12, 24, 48, 'all'])
            ->filters([
                Tables\Filters\SelectFilter::make('category')
                    ->label('Kategori')
                    ->options(static::categories())
                    ->placeholder('Semua Kategori'),
            ])
            ->actions([
                Actions\Action::make('view')
                    ->label('Lihat Form')
                    ->icon('heroicon-o-eye')
                    ->button()
                    ->size('sm')
                    ->color('primary')
                    ->url(fn (Guide $record): string => static::getUrl('view', ['record' => $record])),
                Actions\EditAction::make()->label('Ubah')->button()->size('sm')->visible($isStaff),
            ])
            ->bulkActions([
                Actions\BulkActionGroup::make([
                    Actions\DeleteBulkAction::make()->visible($isStaff),
                ]),
            ])
            ->recordUrl(null);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListGuides::route('/'), 'create' => Pages\CreateGuide::route('/create'), 'view' => Pages\ViewGuide::route('/{record}'), 'edit' => Pages\EditGuide::route('/{record}/edit')];
    }
}
