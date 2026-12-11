<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TicketResource\Pages;
use App\Filament\Resources\TicketResource\RelationManagers;
use App\Filament\Support\TicketResponseDisplay;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketLayer;
use App\Models\User;
use App\Notifications\TicketNotification;
use App\Support\Tickets\TicketCategorySelection;
use App\Support\Tickets\TicketClosure;
use App\Support\Tickets\TicketUrgency;
use Filament\Actions;
use Filament\Forms;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Schemas;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class TicketResource extends Resource
{
    private const OTHER_REQUESTER_UNIT = '__other__';

    protected static ?string $model = Ticket::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static ?string $navigationLabel = 'Tickets';

    protected static string|\UnitEnum|null $navigationGroup = 'Ticketing';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'title';

    public static function canViewAny(): bool
    {
        $user = Auth::user();
        if (! $user) {
            return false;
        }

        return $user->hasAnyRole(['super_admin', 'admin', 'user', 'helpdesk_l1', 'it_infra_l1', 'it_infra_l2', 'it_infra_l3', 'network_team', 'm365_team', 'security_soc', 'approver']);
    }

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    public static function canManageImportsAndExports(): bool
    {
        return Auth::user()?->isITStaff() ?? false;
    }

    public static function canView(Model $record): bool
    {
        return static::canEdit($record);
    }

    public static function canEdit(Model $record): bool
    {
        $user = Auth::user();
        if (! $user) {
            return false;
        }

        if ($user->hasRole('super_admin')) {
            return true;
        }

        if (! $record) {
            return false;
        }

        if ($user->isStaff()) {
            return ($record->assigned_to === null
                    && $record->escalationExcludedUsers()->whereKey($user->id)->doesntExist())
                || $record->assigned_to === $user->id
                || $record->helpers()->whereKey($user->id)->exists();
        }

        return $record->requester_id === $user->id;
    }

    public static function canDelete(Model $record): bool
    {
        return Auth::user()?->isStaff() ?? false;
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
        $isStaff = Auth::user()?->isStaff() ?? false;
        $creating = $schema->getOperation() === 'create';

        return $schema->columns(1)->schema([
            TicketResponseDisplay::summarySection(),
            TicketResponseDisplay::timelineSection(),
            ...($isStaff ? static::staffForm($creating) : static::userForm($creating)),
        ]);
    }

    protected static function requesterUnitFields(bool $creating): array
    {
        if (! $creating) {
            return [Forms\Components\TextInput::make('requester_unit')->label('Unit / Departemen')];
        }

        $units = config('tickets.requester_units');
        $options = array_combine($units, $units) + [self::OTHER_REQUESTER_UNIT => 'Lain-lain'];

        return [Schemas\Components\Group::make([
            Forms\Components\Select::make('requester_unit')
                ->label('Unit / Departemen')
                ->placeholder('Pilih Unit / Departemen')
                ->helperText('Jika unit tidak ada di daftar, pilih Lain-lain.')
                ->options($options)
                ->optionsLimit(count($options))
                ->searchable()
                ->live()
                ->hidden(fn (Get $get): bool => $get('requester_unit') === self::OTHER_REQUESTER_UNIT)
                ->dehydratedWhenHidden()
                ->required()
                ->validationMessages(['required' => 'Unit / Departemen wajib diisi.'])
                ->dehydrateStateUsing(fn (?string $state, Get $get): ?string => $state === self::OTHER_REQUESTER_UNIT
                    ? Str::trim((string) $get('requester_unit_custom'))
                    : $state),
            Forms\Components\TextInput::make('requester_unit_custom')
                ->label('Unit / Departemen')
                ->placeholder('Ketik nama unit atau departemen')
                ->visible(fn (Get $get): bool => $get('requester_unit') === self::OTHER_REQUESTER_UNIT)
                ->autofocus()
                ->hintAction(Actions\Action::make('chooseRequesterUnit')
                    ->label('Kembali ke daftar')
                    ->link()
                    ->action(fn (Set $set) => $set('requester_unit', null)))
                ->required()
                ->rules(['string'])
                ->maxLength(255)
                ->trim()
                ->saved(false)
                ->validationMessages(['required' => 'Unit / Departemen wajib diisi.']),
        ])->columns(1)];
    }

    protected static function categoryField(bool $staff = false): Forms\Components\Select
    {
        $field = Forms\Components\Select::make('category_id')
            ->label('Kategori')
            ->placeholder('Pilih kategori tiket')
            ->options(fn (?Ticket $record): array => TicketCategorySelection::options($record))
            ->searchable()
            ->required()
            ->live()
            ->columnSpanFull();

        if ($staff) {
            $field->afterStateUpdated(fn ($state, $set) => static::updateAssignedGroup($state, $set));
        }

        return $field;
    }

    public static function workCategoryField(): Forms\Components\Select
    {
        return Forms\Components\Select::make('work_category')
            ->label('Kategori Pekerjaan')
            ->placeholder('Pilih kategori pekerjaan')
            ->options(TicketClosure::options())
            ->in(array_keys(TicketClosure::options()))
            ->validationMessages([
                'required' => 'Pilih kategori pekerjaan sebelum menutup tiket.',
                'in' => 'Pilih kategori pekerjaan yang tersedia.',
            ])
            ->searchable()
            ->columnSpanFull();
    }

    public static function urgencyField(): Forms\Components\Select
    {
        return Forms\Components\Select::make('urgency')
            ->label('Urgensi')
            ->options(TicketUrgency::options())
            ->in(array_keys(TicketUrgency::options()))
            ->formatStateUsing(fn (?string $state): ?string => TicketUrgency::formValue($state))
            ->dehydrateStateUsing(fn (?string $state, ?Ticket $record): ?string => TicketUrgency::fromForm($state, $record?->urgency))
            ->required();
    }

    public static function priorityFilter(): Tables\Filters\SelectFilter
    {
        return Tables\Filters\SelectFilter::make('priority')
            ->label('Prioritas')
            ->options(TicketUrgency::options())
            ->query(function (Builder $query, array $data): Builder {
                $priority = $data['value'] ?? null;

                if (! is_string($priority) || ! array_key_exists($priority, TicketUrgency::options())) {
                    return $query;
                }

                return $query->whereIn('priority', $priority === 'High' ? ['High', 'Critical'] : [$priority]);
            });
    }

    protected static function userForm(bool $creating): array
    {
        return [Schemas\Components\Section::make('Informasi Tiket')->columns(2)->schema([static::categoryField(), ...($creating ? [] : [Forms\Components\TextInput::make('title')->label('Judul')->required()->columnSpanFull()]), Forms\Components\Textarea::make('description')->label('Deskripsi')->required()->trim()->rules(['string'])->columnSpanFull()->rows(5)->validationMessages(['required' => 'Deskripsi masalah wajib diisi.']), ]), Schemas\Components\Section::make('Detail')->columns(2)->schema([Forms\Components\Select::make('location')->label('Lokasi')->options(['BSD' => 'BSD', 'Cilandak' => 'Cilandak', 'Remote' => 'Remote', 'Cloud' => 'Cloud'])->required(), ...static::requesterUnitFields($creating)]), Schemas\Components\Section::make('Lampiran')->schema([Forms\Components\Placeholder::make('attachments_existing')->label('')->content(fn ($record) => new HtmlString(view('components.ticket-attachments', ['attachments' => $record?->attachments ?? collect()])->render()))->visible(fn ($operation, $record) => ($operation === 'edit' || $operation === 'view') && $record), Forms\Components\FileUpload::make('new_attachments')->label('Upload File')->disk('public')->directory('ticket-attachments')->multiple()->visible(fn ($operation) => $operation !== 'view')->columnSpanFull()]), ];
    }

    protected static function staffForm(bool $creating): array
    {
        return [Schemas\Components\Section::make('Informasi Tiket')->columns(2)->schema([Forms\Components\TextInput::make('ticket_number')->label('Nomor Tiket')->disabled()->dehydrated(false)->visible(fn ($operation) => $operation === 'edit'), static::categoryField(staff: true), ...($creating ? [] : [Forms\Components\TextInput::make('title')->label('Judul')->required()->columnSpanFull()]), Forms\Components\Textarea::make('description')->label('Deskripsi')->required()->trim()->rules(['string'])->columnSpanFull()->rows(5)->validationMessages(['required' => 'Deskripsi masalah wajib diisi.']), ]),         Schemas\Components\Section::make('Pemohon')->columns(2)->schema([Forms\Components\Select::make('requester_id')->label('Pemohon')->relationship('requester', 'name')->default(Auth::id())->disabled()->required(), Forms\Components\Select::make('location')->label('Lokasi')->options(['BSD' => 'BSD', 'Cilandak' => 'Cilandak', 'Remote' => 'Remote', 'Cloud' => 'Cloud'])->required(), ...static::requesterUnitFields($creating)]), Schemas\Components\Section::make('Prioritas & Penugasan')->columns(2)->schema([static::urgencyField(), Forms\Components\Select::make('assigned_to')->label('Ditugaskan Ke')->options(fn ($record, $get) => static::getAssignableUsers(
            $record?->team_key ?? TicketLayer::query()->where('role_name', $get('assigned_group'))->value('team_key'),
            $record?->assigned_group ?? $get('assigned_group'),
        ))->searchable()->nullable()->live(), Forms\Components\Select::make('status')->label('Status')->options(['New' => 'New', 'Assigned' => 'Assigned', 'In Progress' => 'In Progress', 'Pending User' => 'Pending User', 'Pending Approval' => 'Pending Approval', 'Pending Vendor' => 'Pending Vendor', 'Pending Procurement' => 'Pending Procurement', 'Escalated' => 'Escalated', 'Solved' => 'Solved', 'Closed' => 'Closed', 'Reopened' => 'Reopened', 'Rejected/Out of Scope' => 'Rejected/Out of Scope'])->default('New')->required(), ]), Schemas\Components\Section::make('SLA')->columns(2)->schema([Forms\Components\DateTimePicker::make('first_response_at')->label('Respon Pertama'), Forms\Components\DateTimePicker::make('sla_deadline')->label('Deadline SLA'), Forms\Components\Toggle::make('sla_achieved')->label('SLA Tercapai')]), Schemas\Components\Section::make('Approval')->columns(2)->visible(fn () => false)->schema([Forms\Components\Placeholder::make('progres_persetujuan')->label('Progres Persetujuan')->columnSpanFull()->visible(fn ($operation, $record) => $operation === 'view' && $record && $record->needs_approval)->content(fn ($record) => new HtmlString(view('components.approval-progress', ['approvals' => $record->ticketApprovals])->render()))]), Schemas\Components\Section::make('Penyelesaian')->columns(2)->schema([Forms\Components\DateTimePicker::make('solved_at')->label('Selesai Pada'), Forms\Components\DateTimePicker::make('closed_at')->label('Ditutup Pada'), Forms\Components\Textarea::make('resolution_note')->label('Catatan Solusi')->rows(3), static::workCategoryField()
                    ->visible(! $creating)
                    ->required(fn (Get $get, ?Ticket $record): bool => $get('status') === 'Closed' && ($record?->status !== 'Closed' || filled($record?->work_category))),
                Forms\Components\Textarea::make('closure_note')->label('Catatan Penutupan')->rows(3)->disabled()->dehydrated(false)->visible(fn (?Ticket $record): bool => filled($record?->closure_note))]), Schemas\Components\Section::make('Lampiran')->schema([Forms\Components\Placeholder::make('attachments_existing')->label('')->content(fn ($record) => new HtmlString(view('components.ticket-attachments', ['attachments' => $record?->attachments ?? collect()])->render()))->visible(fn ($operation, $record) => ($operation === 'edit' || $operation === 'view') && $record), Forms\Components\FileUpload::make('new_attachments')->label('Tambah File')->disk('public')->directory('ticket-attachments')->multiple()->visible(fn ($operation) => $operation !== 'view')]), Schemas\Components\Section::make('Lainnya')->columns(2)->schema([DatePicker::make('due_date')->label('Tenggat Waktu'), Forms\Components\TextInput::make('cost_center')->label('Cost Center'), Forms\Components\TextInput::make('vendor_name')->label('Vendor'), Forms\Components\TextInput::make('device_asset')->label('Perangkat / Aset'), Forms\Components\TextInput::make('application_service')->label('Aplikasi / Layanan')]), ];
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema;
    }

    protected static function updateAssignedGroup($categoryId, $set): void
    {
        if (! $categoryId) {
            return;
        }
        $category = TicketCategory::query()->find($categoryId);
        if ($category && $category->assigned_team) {
            $set('assigned_group', $category->assigned_team);
        }
    }

    public static function table(Table $table): Table
    {
        $isStaff = Auth::user()?->isStaff() ?? false;

        return $table->poll('30s')->columns([Tables\Columns\TextColumn::make('ticket_number')->searchable()->sortable()->html()->formatStateUsing(fn ($record) => $record?->isOutsideWorkingHours() ? $record->ticket_number.' <span class="text-xs font-medium text-warning-600 bg-warning-100 rounded px-1 py-0.5">Out of Hours</span>' : $record->ticket_number),  Tables\Columns\TextColumn::make('title')->searchable()->limit(40), Tables\Columns\TextColumn::make('category.main_category')
            ->label('Kategori')
            ->state(fn (Ticket $record): string => $record->category ? TicketCategorySelection::label($record->category) : '-')
            ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas('category', fn (Builder $categoryQuery): Builder => $categoryQuery
                ->where(fn (Builder $categoryQuery): Builder => $categoryQuery->where('main_category', 'like', "%{$search}%")->orWhere('sub_category', 'like', "%{$search}%")))), TicketResponseDisplay::techniciansColumn()->visible(! $isStaff), Tables\Columns\TextColumn::make('priority')->state(fn (Ticket $record): ?string => $record->urgency ? Ticket::calculatePriority($record->impact ?? 'Medium', $record->urgency) : null)->formatStateUsing(fn (?string $state): ?string => TicketUrgency::label($state))->placeholder('-')->badge()->color(fn ($state) => match ($state) {
            'Critical' => 'danger', 'High' => 'warning', 'Medium' => 'info', 'Low' => 'gray', default => 'gray',
        })->visible($isStaff), Tables\Columns\TextColumn::make('status')->badge()->color(fn ($state) => match ($state) {
            'New' => 'info', 'Assigned' => 'primary', 'In Progress' => 'warning', 'Pending User', 'Pending Vendor', 'Pending Procurement' => 'gray', 'Pending Approval' => 'warning', 'Escalated' => 'danger', 'Solved' => 'success', 'Closed' => 'success', 'Reopened' => 'warning', 'Rejected/Out of Scope' => 'danger', default => 'gray',
        }), Tables\Columns\TextColumn::make('outside_working_hours')->label('Jam Kerja')->badge()->state(fn ($record) => $record?->isOutsideWorkingHours() ? 'Di Luar Jam Kerja' : '')->color(fn ($state) => $state === 'Di Luar Jam Kerja' ? 'warning' : '')->formatStateUsing(fn ($state) => $state)->visible(fn ($record) => $record ? $record->isOutsideWorkingHours() : false), Tables\Columns\TextColumn::make('helpers_summon')->label('Summon')->badge()->state(fn ($record) => $record?->helpers?->pluck('name')->toArray() ?? [])->color('info')->visible(fn ($record) => $record?->helpers?->isNotEmpty() ?? false), Tables\Columns\TextColumn::make('created_at')->dateTime('d/m/Y H:i')->sortable(), TicketResponseDisplay::followUpColumn(), Tables\Columns\TextColumn::make('sla_deadline')->label('SLA Deadline')->dateTime('d/m/Y H:i')->sortable()->visible($isStaff), Tables\Columns\TextColumn::make('sla_status')->label('SLA')->badge()->state(fn ($record) => $record->slastatus())->color(fn ($state) => match ($state) {
            'overdue' => 'danger', 'warning' => 'warning', 'on_track' => 'success', 'achieved' => 'success', default => 'gray',
        })->formatStateUsing(fn ($state) => match ($state) {
            'overdue' => 'Overdue', 'warning' => 'Due Soon', 'on_track' => 'On Track', 'achieved' => 'Achieved', default => '-',
        })->visible($isStaff),         ])->filters([Tables\Filters\SelectFilter::make('status')->options(['New' => 'New', 'Assigned' => 'Assigned', 'In Progress' => 'In Progress', 'Pending User' => 'Pending User', 'Pending Approval' => 'Pending Approval', 'Pending Vendor' => 'Pending Vendor', 'Pending Procurement' => 'Pending Procurement', 'Escalated' => 'Escalated', 'Solved' => 'Solved', 'Closed' => 'Closed', 'Reopened' => 'Reopened']), Tables\Filters\SelectFilter::make('category_id')->label('Kategori')->options(fn (): array => TicketCategorySelection::options()), static::priorityFilter(), Tables\Filters\TrashedFilter::make(), Tables\Filters\Filter::make('created_date')->form([DatePicker::make('created_from')->label('Dari Tanggal'), DatePicker::make('created_until')->label('Sampai Tanggal')])->query(function (Builder $query, array $data) {
            return $query->when($data['created_from'], fn ($q, $date) => $q->whereDate('created_at', '>=', $date))->when($data['created_until'], fn ($q, $date) => $q->whereDate('created_at', '<=', $date));
        })])->actions(static::getTableActions())->bulkActions([Actions\BulkActionGroup::make([Actions\DeleteBulkAction::make()->visible($isStaff), Actions\ForceDeleteBulkAction::make()->visible($isStaff), Actions\RestoreBulkAction::make()->visible($isStaff)])])->recordUrl(fn ($record) => static::canEdit($record) ? TicketResource::getUrl('edit', [$record]) : TicketResource::getUrl('view', [$record]))->defaultSort('created_at', 'desc');
    }

    protected static function getTableActions(): array
    {
        $isStaff = Auth::user()?->isStaff() ?? false;
        $isOwner = fn ($record) => $record && $record->requester_id === Auth::id();
        $actions = [
            Actions\Action::make('comments')
                ->label('Chat')
                ->icon('heroicon-o-chat-bubble-left-ellipsis')
                ->color('gray')
                ->modalHeading(fn ($record) => 'Chat - '.$record->ticket_number)
                ->modalWidth('2xl')
                ->formWrapper(false)
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Tutup')
                ->modalContent(fn (Ticket $record): View => view(
                    'filament.resources.ticket-resource.comments-modal',
                    ['ticket' => $record],
                )),
        ];
        if (! $isStaff) {
            return $actions;
        }

        return array_merge($actions, [Actions\EditAction::make(), Actions\ActionGroup::make([Actions\Action::make('assign')->label('Assign')->icon('heroicon-o-user-plus')->color('primary')->visible(fn ($record) => in_array($record->status, ['New', 'Escalated']))->modalHeading(fn ($record) => static::assignModalTitle($record))->modalIcon('heroicon-o-user-plus')->modalSubmitActionLabel('Assign')->form(fn () => [Forms\Components\Select::make('assigned_to')->label('Assign to')->options(fn ($record) => static::getAssignableUsers($record?->team_key, $record?->assigned_group))->searchable()->required()])->action(fn (array $data, $record) => static::handleAssignAction($record, $data['assigned_to'])), Actions\Action::make('take')->label('Take')->icon('heroicon-o-hand-raised')->color('success')->visible(fn ($record) => in_array($record->status, ['New', 'Escalated']))->requiresConfirmation()->modalHeading('Take Ticket')->modalDescription('Are you sure you want to take this ticket? You will be assigned as the handler.')->modalIcon('heroicon-o-hand-raised')->modalSubmitActionLabel('Yes, Take')->action(fn ($record) => static::takeTicket($record)), Actions\Action::make('summon')->label('Summon')->icon('heroicon-o-user-group')->color('info')->visible(fn ($record) => in_array($record->status, ['Assigned', 'In Progress']))->modalHeading('Summon Helper')->modalIcon('heroicon-o-user-group')->modalSubmitActionLabel('Summon')->form(fn () => [Forms\Components\Select::make('user_id')->label('Cari User')->options(fn () => User::whereHas('roles', fn ($q) => $q->where('name', '!=', 'user'))->get()->mapWithKeys(fn ($u) => [$u->id => $u->name.' ('.$u->roles->pluck('name')->implode(', ').')']))->searchable()->required()])->action(function (array $data, $record) {
            $user = User::query()->find($data['user_id']);
            if ($user) {
                $record->addHelper($user);
            }
        }), Actions\Action::make('escalate_layer')->label('Eskalasi')->icon('heroicon-o-arrow-up-circle')->color('danger')->visible(fn () => Auth::user()?->isStaff())->modalHeading('Pilih Layer Tujuan')->modalIcon('heroicon-o-arrow-up-circle')->modalSubmitActionLabel('Eskalasi')->form(fn ($record) => [Forms\Components\Select::make('target_layer')->label('Tujuan Layer')->options(static::getEscalatableLayers($record)->pluck('name', 'id'))->required()])->action(fn (array $data, $record) => static::handleTableEscalate($record, $data['target_layer'], null)), Actions\Action::make('start')->label('Start')->icon('heroicon-o-play')->color('warning')->visible(fn ($record) => $record->status === 'Assigned')->modalHeading('Start Progress')->modalIcon('heroicon-o-play')->modalSubmitActionLabel('Start')->form(fn () => [Forms\Components\Textarea::make('note')->label('Note (optional)')])->action(fn (array $data, $record) => static::startProgress($record, $data['note'] ?? null)), Actions\Action::make('solve')->label('Solve')->icon('heroicon-o-check-circle')->color('success')->visible(fn ($record) => $record->status === 'In Progress')->modalHeading('Solve Ticket')->modalIcon('heroicon-o-check-circle')->modalSubmitActionLabel('Solve')->form(fn () => [Forms\Components\Textarea::make('resolution_note')->label('Resolution Note')->rows(2)->required()])->action(fn (array $data, $record) => static::solveTicket($record, $data['resolution_note'] ?? null)), Actions\Action::make('close')->label('Close')->icon('heroicon-o-x-circle')->color('gray')->visible(fn ($record) => $record->status === 'Solved')->modalHeading('Close Ticket')->modalIcon('heroicon-o-x-circle')->modalSubmitActionLabel('Close')->form(fn (Ticket $record) => [static::workCategoryField()->required()->default($record->work_category)])->action(fn (array $data, $record) => static::closeTicket($record, $data['work_category'] ?? null)), Actions\Action::make('reopen')->label('Reopen')->icon('heroicon-o-arrow-uturn-left')->color('danger')->visible(fn ($record) => in_array($record->status, ['Solved', 'Closed']))->requiresConfirmation()->modalHeading('Reopen Ticket')->modalDescription('Reopen this ticket to continue working on it.')->modalIcon('heroicon-o-arrow-uturn-left')->modalSubmitActionLabel('Yes, Reopen')->action(fn ($record) => static::reopenTicket($record)),  Actions\Action::make('approve')->label('Approve')->icon('heroicon-o-check-badge')->color('success')->visible(fn ($record) => static::canApprove($record))->modalHeading('Approve Ticket')->modalIcon('heroicon-o-check-badge')->modalSubmitActionLabel('Approve')->form(fn () => [Forms\Components\Textarea::make('approval_note')->label('Note')])->action(fn (array $data, $record) => static::approveTicket($record, $data['approval_note'] ?? null)), Actions\Action::make('reject')->label('Reject')->icon('heroicon-o-x-circle')->color('danger')->visible(fn ($record) => static::canApprove($record))->modalHeading('Reject Ticket')->modalIcon('heroicon-o-x-circle')->modalSubmitActionLabel('Reject')->form(fn () => [Forms\Components\Textarea::make('rejection_reason')->label('Rejection Reason')->required()])->action(fn (array $data, $record) => static::rejectTicket($record, $data['rejection_reason'])), Actions\Action::make('pending_user')->label('Pending User')->icon('heroicon-o-clock')->color('gray')->visible(fn ($record) => in_array($record->status, ['Assigned', 'In Progress']))->modalHeading('Set Pending User')->modalIcon('heroicon-o-clock')->modalSubmitActionLabel('Set Pending')->form(fn () => [Forms\Components\TextInput::make('reason')->label('Reason (optional)')])->action(fn (array $data, $record) => static::setPending($record, 'Pending User', $data['reason'] ?? null)), Actions\Action::make('pending_vendor')->label('Pending Vendor')->icon('heroicon-o-clock')->color('gray')->visible(fn ($record) => in_array($record->status, ['Assigned', 'In Progress']))->modalHeading('Set Pending Vendor')->modalIcon('heroicon-o-clock')->modalSubmitActionLabel('Set Pending')->form(fn () => [Forms\Components\TextInput::make('reason')->label('Reason (optional)')])->action(fn (array $data, $record) => static::setPending($record, 'Pending Vendor', $data['reason'] ?? null)), Actions\Action::make('pending_procurement')->label('Pending Procurement')->icon('heroicon-o-clock')->color('gray')->visible(fn ($record) => in_array($record->status, ['Assigned', 'In Progress']))->modalHeading('Set Pending Procurement')->modalIcon('heroicon-o-clock')->modalSubmitActionLabel('Set Pending')->form(fn () => [Forms\Components\TextInput::make('reason')->label('Reason (optional)')])->action(fn (array $data, $record) => static::setPending($record, 'Pending Procurement', $data['reason'] ?? null)), Actions\Action::make('resume')->label('Resume')->icon('heroicon-o-play')->color('warning')->visible(fn ($record) => in_array($record->status, ['Pending User', 'Pending Vendor', 'Pending Procurement']))->requiresConfirmation()->modalHeading('Resume Ticket')->modalDescription('Resume work on this ticket and set it back to "In Progress".')->modalIcon('heroicon-o-play')->modalSubmitActionLabel('Yes, Resume')->action(fn ($record) => static::resumeTicket($record))])]);
    }

    protected static function assignModalTitle($record): string
    {
        return 'Assign Ticket';
    }

    public static function handleAssignAction($record, int $userId): void
    {
        $targetUser = User::query()->find($userId);
        if (! $targetUser || ! $record->team_key || ! $record->current_layer) {
            static::assignTicket($record, $userId);

            return;
        }
        $targetUserRoles = $targetUser->roles->pluck('name');
        $targetLayer = TicketLayer::query()->whereIn('role_name', $targetUserRoles, 'and', false)
            ->where('team_key', $record->team_key)
            ->where('level', '>', $record->current_layer)
            ->orderBy('level', 'asc')
            ->first();
        if ($targetLayer) {
            $record->escalateToLayer($targetLayer);
        } else {
            static::assignTicket($record, $userId);
        }
    }

    protected static function assignTicket($record, int $userId): void
    {
        $record->update(['assigned_to' => $userId, 'status' => 'Assigned', 'first_response_at' => now()]);
    }

    protected static function takeTicket($record): void
    {
        $record->update(['assigned_to' => Auth::id(), 'status' => 'Assigned', 'first_response_at' => now()]);
    }

    protected static function startProgress($record, ?string $note = null): void
    {
        $record->update(['status' => 'In Progress']);
        if ($note) {
            $record->comments()->create(['user_id' => Auth::id(), 'content' => " Start note: { $note}
 ", 'is_internal' => true, ]);
        }
    }

    protected static function solveTicket($record, ?string $resolutionNote): void
    {
        $record->update(['status' => 'Solved', 'solved_at' => now(), 'resolution_note' => $resolutionNote, 'sla_achieved' => $record->sla_deadline ? now()->lte($record->sla_deadline) : null]);
    }

    protected static function closeTicket($record, mixed $workCategory): void
    {
        TicketClosure::close($record, $workCategory);
    }

    protected static function reopenTicket($record): void
    {
        $record->update(['status' => 'Reopened', 'solved_at' => null, 'closed_at' => null, 'sla_achieved' => null]);
    }

    public static function getEscalatableLayers($record): Collection
    {
        return TicketLayer::query()->orderBy('team_key', 'asc')->orderBy('level', 'asc')->get();
    }

    protected static function handleTableEscalate($record, int $targetLayerId, ?string $note): void
    {
        $layer = TicketLayer::query()->find($targetLayerId);
        if (! $layer) {
            return;
        }
        $record->escalateToLayer($layer);
        if ($note) {
            $record->comments()->create(['user_id' => Auth::id(), 'content' => " Eskalasi note: { $note}
 ", 'is_internal' => true, ]);
        }
    }

    protected static function escalateTicket($record, string $group, ?string $note): void
    {
        $layer = TicketLayer::query()->where('role_name', $group)->first();
        $record->update([
            'status' => 'Escalated',
            'assigned_group' => $group,
            'assigned_to' => null,
            'team_key' => $layer?->team_key,
        ]);
        if ($note) {
            $record->comments()->create(['user_id' => Auth::id(), 'content' => " Escalation note: { $note}
 ", 'is_internal' => true, ]);
        }
    }

    protected static function canApprove($record): bool
    {
        if ($record->status !== 'Pending Approval') {
            return false;
        }
        $current = $record->currentApproval();

        return $current && Auth::user()->hasRole($current->role_name) && $current->status === 'pending';
    }

    protected static function approveTicket($record, ?string $note): void
    {
        $current = $record->currentApproval();
        if (! $current) {
            return;
        }
        $current->update(['status' => 'approved', 'approver_id' => Auth::id(), 'note' => $note, 'acted_at' => now()]);
        if ($note) {
            $record->comments()->create(['user_id' => Auth::id(), 'content' => " Approval note: { $note}
 ", 'is_internal' => true, ]);
        }
        $nextSequence = $record->current_approver_sequence + 1;
        $nextApproval = $record->ticketApprovals()->where('sequence_order', $nextSequence)->first();
        if ($nextApproval) {
            $record->update(['current_approver_sequence' => $nextSequence]);
            $notifyUsers = Role::where('name', $nextApproval->role_name)->exists() ? User::whereHas('roles', fn ($q) => $q->where('name', $nextApproval->role_name))->get() : collect();
            Notification::send($notifyUsers, new TicketNotification(ticket: $record, message: " Ticket { $record->ticket_number}
 menunggu persetujuan ", type: 'approval', ));
        } else {
            $record->update(['status' => 'Assigned', 'first_response_at' => now(), 'approved_by' => Auth::id(), 'approved_at' => now()]);
        }
    }

    protected static function rejectTicket($record, string $reason): void
    {
        $current = $record->currentApproval();
        if (! $current) {
            return;
        }
        $current->update(['status' => 'rejected', 'approver_id' => Auth::id(), 'note' => $reason, 'acted_at' => now()]);
        $record->update(['status' => 'Rejected/Out of Scope', 'closure_note' => $reason]);
    }

    protected static function setPending($record, string $pendingStatus, ?string $reason = null): void
    {
        $record->update(['status' => $pendingStatus]);
        if ($reason) {
            $record->comments()->create(['user_id' => Auth::id(), 'content' => " { $pendingStatus}
 reason: { $reason}
 ", 'is_internal' => true, ]);
        }
    }

    protected static function resumeTicket($record): void
    {
        $record->update(['status' => 'In Progress']);
    }

    public static function getRelations(): array
    {
        return [RelationManagers\CommentsRelationManager::class, RelationManagers\ActivitiesRelationManager::class, RelationManagers\SummonsRelationManager::class];
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListTickets::route('/'), 'create' => Pages\CreateTicket::route('/create'), 'view' => Pages\ViewTicket::route('/{record}'), 'edit' => Pages\EditTicket::route('/{record}/edit')];
    }

    public static function getAssignableUsers(?string $teamKey = null, ?string $assignedGroup = null): array
    {
        $roleNames = collect();

        if ($teamKey) {
            $layerRoles = TicketLayer::query()->where('team_key', $teamKey)->pluck('role_name');
            $roleNames = $roleNames->merge($layerRoles);
        } elseif ($assignedGroup) {
            $layerTeamKey = TicketLayer::query()->where('role_name', $assignedGroup)->value('team_key');
            if ($layerTeamKey) {
                $layerRoles = TicketLayer::query()->where('team_key', $layerTeamKey)->pluck('role_name');
                $roleNames = $roleNames->merge($layerRoles);
            }
        }

        $layerMap = TicketLayer::pluck('name', 'role_name');

        $users = User::whereHas('roles', fn ($q) => $q->whereIn('name', $roleNames->toArray()))->get();

        if ($users->isEmpty() || ! $teamKey) {
            $users = User::whereHas('roles', fn ($q) => $q->where('name', '!=', 'user'))->get();
        }

        return $users
            ->mapWithKeys(fn ($u) => [
                $u->id => $u->name.' ('.$u->roles
                    ->map(fn ($r) => $layerMap->get($r->name) ?? ($r->name === 'user' ? null : ucfirst(str_replace('_', ' ', $r->name))))
                    ->filter()->implode(', ').')',
            ])
            ->toArray();
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['category', 'ticketApprovals.approver', 'assignee', 'requester', 'attachments', 'helpers', 'publicHandlingActivities']);
        $user = Auth::user();
        if (! $user) {
            return $query;
        }

        // Only super admins may see every ticket. Other staff can see tickets
        // that are still available to their team, plus tickets assigned to them.
        if ($user->hasRole('super_admin')) {
            return $query;
        }

        if ($user->isStaff()) {
            $userLayers = TicketLayer::query()->whereIn('role_name', $user->roles->pluck('name'), 'and', false)->get();
            $userRoleNames = $user->roles->pluck('name');

            if ($userLayers->isNotEmpty()) {
                $teamKeys = $userLayers->pluck('team_key')->unique()->filter()->values();
                $levels = $userLayers->pluck('level')->unique()->values();

                $query->where(function ($q) use ($teamKeys, $levels, $user, $userRoleNames) {
                    $q->where(function ($q) use ($teamKeys, $levels, $user) {
                        $q->whereIn('team_key', $teamKeys)
                            ->whereNull('assigned_to')
                            ->whereDoesntHave('escalationExcludedUsers', fn ($q) => $q->whereKey($user->id))
                            ->where(function ($q) use ($levels) {
                                $q->whereNull('current_layer')
                                    ->orWhereIn('current_layer', $levels);
                            });
                    })
                        ->orWhere(function ($q) use ($userRoleNames, $user) {
                            $q->whereIn('assigned_group', $userRoleNames)
                                ->whereNull('assigned_to')
                                ->whereDoesntHave('escalationExcludedUsers', fn ($q) => $q->whereKey($user->id));
                        })
                        ->orWhere(function ($q) use ($userRoleNames, $user) {
                            $q->whereNull('team_key')
                                ->whereNull('assigned_to')
                                ->whereDoesntHave('escalationExcludedUsers', fn ($q) => $q->whereKey($user->id))
                                ->whereIn('assigned_group', $userRoleNames);
                        })
                        ->when($userRoleNames->contains('it_infra_l1'), function ($q) {
                            $q->orWhere(function ($q) {
                                $q->whereNull('assigned_to')
                                    ->where(function ($q) {
                                        $q->where('status', 'New')
                                            ->orWhere(function ($q) {
                                                $q->where('status', 'Escalated')
                                                    ->where('team_key', 'it_infra');
                                            });
                                    });
                            });
                        })
                        ->orWhere('assigned_to', $user->id)
                        ->orWhereHas('helpers', fn ($q) => $q->where('user_id', $user->id));
                });
            } else {
                $query->where(function ($q) use ($userRoleNames, $user) {
                    $q->whereIn('assigned_group', $userRoleNames)
                        ->whereNull('assigned_to')
                        ->whereDoesntHave('escalationExcludedUsers', fn ($q) => $q->whereKey($user->id))
                        ->when($userRoleNames->contains('it_infra_l1'), function ($q) {
                            $q->orWhere(function ($q) {
                                $q->whereNull('assigned_to')
                                    ->where(function ($q) {
                                        $q->where('status', 'New')
                                            ->orWhere(function ($q) {
                                                $q->where('status', 'Escalated')
                                                    ->where('team_key', 'it_infra');
                                            });
                                    });
                            });
                        })
                        ->orWhere('assigned_to', $user->id)
                        ->orWhereHas('helpers', fn ($q) => $q->where('user_id', $user->id));
                });
            }
        } else {
            $query->where('requester_id', $user->id);
        }

        return $query;
    }
}
