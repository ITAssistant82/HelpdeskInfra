<?php

use App\Exports\TicketsExport;
use App\Imports\TicketsImport;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    config([
        'database.default' => 'sqlite',
        'database.connections.sqlite.database' => ':memory:',
        'cache.default' => 'array',
        'tickets.notification_email' => null,
    ]);
    DB::purge('sqlite');
    Notification::fake();
    Carbon::setTestNow(Carbon::parse('2026-12-07 09:00:00', 'Asia/Jakarta'));
    $this->ticketExportDirectory = storage_path('framework/testing/ticket-export-'.Str::uuid());
    File::ensureDirectoryExists($this->ticketExportDirectory);
    config(['excel.temporary_files.local_path' => $this->ticketExportDirectory.'/excel-temp']);

    foreach ([
        '0001_01_01_000000_create_users_table.php',
        '2026_05_07_074158_create_permission_tables.php',
        '2026_05_20_000002_create_ticket_categories_table.php',
        '2026_05_20_000003_create_tickets_table.php',
        '2026_05_20_000004_create_ticket_comments_table.php',
        '2026_05_20_000005_create_ticket_activities_table.php',
        '2026_05_20_000006_create_category_approvers_table.php',
        '2026_05_20_000007_create_ticket_approvals_table.php',
        '2026_06_08_081000_create_ticket_attachments_table.php',
        '2026_06_11_041158_create_ticket_layers_table.php',
        '2026_06_11_043356_add_team_key_and_current_layer_to_tickets_table.php',
        '2026_06_11_050001_add_current_layer_entered_at_to_tickets_table.php',
        '2026_06_30_000001_create_ticket_helpers_table.php',
        '2026_08_04_000001_create_ticket_escalation_exclusions_table.php',
        '2026_09_07_000002_add_soft_deletes_to_ticket_categories_table.php',
        '2026_09_07_000003_create_ticket_types_table.php',
        '2026_09_08_000001_add_it_only_to_ticket_types_table.php',
        '2026_09_08_000002_add_color_to_ticket_types_table.php',
        '2026_12_02_000001_add_ticket_response_tracking.php',
        '2026_12_07_000002_add_it_only_to_ticket_categories_table.php',
        '2026_12_07_000003_add_work_category_to_tickets_table.php',
    ] as $migration) {
        (require database_path('migrations/'.$migration))->up();
    }

    DB::table('users')->insert([
        ['id' => 1, 'name' => 'Requester Export', 'email' => 'requester-export@example.test', 'password' => 'unused'],
        ['id' => 2, 'name' => 'Technician Export', 'email' => 'technician-export@example.test', 'password' => 'unused'],
    ]);
    DB::table('roles')->insert([
        ['id' => 1, 'name' => 'user', 'guard_name' => 'web'],
        ['id' => 2, 'name' => 'admin', 'guard_name' => 'web'],
    ]);
    DB::table('model_has_roles')->insert([
        ['model_id' => 1, 'model_type' => User::class, 'role_id' => 1],
        ['model_id' => 2, 'model_type' => User::class, 'role_id' => 2],
    ]);
    DB::table('ticket_categories')->insert([
        ['id' => 1, 'type' => 'Incident', 'main_category' => 'Network', 'sub_category' => 'VPN West', 'assigned_team' => 'helpdesk_l1'],
        ['id' => 2, 'type' => 'Incident', 'main_category' => 'Network', 'sub_category' => 'VPN East', 'assigned_team' => 'helpdesk_l1'],
        ['id' => 3, 'type' => 'Incident', 'main_category' => 'Hardware', 'sub_category' => 'Hardware', 'assigned_team' => 'helpdesk_l1'],
    ]);
    DB::table('ticket_layers')->insert([
        'name' => 'Helpdesk L1', 'role_name' => 'helpdesk_l1', 'level' => 1, 'team_key' => 'helpdesk',
    ]);
    $this->actingAs(User::findOrFail(2));
});

afterEach(function () {
    Carbon::setTestNow();
    DB::disconnect('sqlite');
    $testingDirectory = realpath(storage_path('framework/testing'));
    $exportDirectory = realpath($this->ticketExportDirectory);

    if ($testingDirectory && $exportDirectory && str_starts_with($exportDirectory, $testingDirectory.DIRECTORY_SEPARATOR)) {
        File::deleteDirectory($exportDirectory);
    }
});

function ticketLegacyExportHeadings(): array
{
    return [
        'Nomor Tiket', 'Tipe', 'Deskripsi', 'Kategori Utama', 'Pemohon', 'Email Pemohon',
        'Unit / Departemen', 'Lokasi', 'Dampak', 'Urgensi', 'Prioritas', 'Status',
        'Teknisi', 'Grup Penugasan', 'Dibuat Pada', 'Respons Pertama', 'Deadline SLA',
        'SLA Tercapai', 'Diselesaikan Pada', 'Ditutup Pada', 'Catatan Solusi', 'Catatan Penutupan',
    ];
}

function ticketExportHeadings(): array
{
    return [
        'Nomor Tiket', 'Tipe', 'Deskripsi', 'Kategori', 'Pemohon', 'Email Pemohon',
        'Unit / Departemen', 'Lokasi', 'Dampak', 'Urgensi', 'Catatan Solusi', 'Prioritas',
        'Teknisi', 'Grup Penugasan', 'Dibuat Pada', 'Respons Pertama', 'Deadline SLA',
        'SLA Tercapai', 'Diselesaikan Pada', 'Ditutup Pada',
    ];
}

function ticketLegacyWorkExportHeadings(): array
{
    return [...ticketLegacyExportHeadings(), 'Kategori Pekerjaan'];
}

function ticketLegacyDetailedExportHeadings(): array
{
    $headings = ticketLegacyExportHeadings();
    array_splice($headings, 2, 0, ['Judul']);
    array_splice($headings, 5, 0, ['Subkategori']);

    return $headings;
}

function ticketLegacyExportRow(array $attributes = []): array
{
    return array_replace(array_combine(ticketLegacyWorkExportHeadings(), [
        null, 'Incident', 'Laptop tidak dapat digunakan.', 'Hardware', 'Requester Export', 'requester-export@example.test',
        'Finance & Accounting', 'BSD', 'Medium', 'Low', 'Low', 'New',
        null, 'helpdesk_l1', null, null, null, null, null, null, null, null, null,
    ]), $attributes);
}

function ticketExportRow(array $attributes = []): array
{
    $row = ticketLegacyExportRow();
    $row['Kategori'] = $row['Kategori Utama'];
    unset($row['Kategori Utama'], $row['Kategori Pekerjaan'], $row['Catatan Penutupan'], $row['Status']);

    return array_replace($row, $attributes);
}

function makeTicketExportFixture(array $attributes = []): Ticket
{
    $id = DB::table('tickets')->insertGetId(array_replace([
        'ticket_number' => 'EXPORT-'.Str::uuid(),
        'type' => 'Incident',
        'category_id' => 1,
        'title' => 'Original saved title',
        'description' => 'Original saved description.',
        'location' => 'BSD',
        'requester_id' => 1,
        'requester_unit' => 'Finance & Accounting',
        'impact' => 'Medium',
        'urgency' => 'Low',
        'priority' => 'Low',
        'status' => 'New',
        'assigned_group' => 'helpdesk_l1',
        'team_key' => 'helpdesk',
        'current_layer' => 1,
        'current_layer_entered_at' => '2026-12-01 08:00:00',
        'created_at' => '2026-12-01 08:01:02',
        'updated_at' => '2026-12-01 08:01:02',
    ], $attributes));

    return Ticket::findOrFail($id);
}

function writeTicketImportWorkbook(string $path, array $headings, array $rows): void
{
    $spreadsheet = new Spreadsheet;
    $values = array_map(fn (array $row): array => array_map(fn (string $heading): mixed => $row[$heading] ?? null, $headings), $rows);
    $spreadsheet->getActiveSheet()->fromArray([$headings, ...$values], null, 'A1', true);
    (new Xlsx($spreadsheet))->save($path);
    $spreadsheet->disconnectWorksheets();
}

it('exports exactly 20 aligned columns with solution notes immediately after urgency and no status', function () {
    DB::table('ticket_categories')->where('id', 1)->update(['sub_category' => 'OMITTED_SUBCATEGORY_SENTINEL']);
    $ticket = makeTicketExportFixture([
        'ticket_number' => 'EXPORT-0001',
        'title' => 'OMITTED_TITLE_SENTINEL',
        'description' => 'DESCRIPTION_SENTINEL',
        'requester_unit' => 'UNIT_SENTINEL',
        'impact' => 'High',
        'urgency' => 'Medium',
        'priority' => 'High',
        'status' => 'Closed',
        'assigned_to' => 2,
        'first_response_at' => '2026-12-01 08:11:12',
        'sla_deadline' => '2026-12-02 17:00:00',
        'sla_achieved' => true,
        'solved_at' => '2026-12-01 10:20:30',
        'closed_at' => '2026-12-01 11:22:33',
        'resolution_note' => 'SOLUTION_SENTINEL',
        'closure_note' => 'CLOSURE_SENTINEL',
        'work_category' => 'Printer',
    ]);
    $expected = [
        'EXPORT-0001', 'Incident', 'DESCRIPTION_SENTINEL', 'Printer', 'Requester Export', 'requester-export@example.test',
        'UNIT_SENTINEL', 'BSD', 'High', 'Moderate', 'SOLUTION_SENTINEL', 'Major', 'Technician Export', 'helpdesk_l1',
        '2026-12-01 08:01:02', '2026-12-01 08:11:12', '2026-12-02 17:00:00', 'Ya',
        '2026-12-01 10:20:30', '2026-12-01 11:22:33',
    ];
    $export = new TicketsExport;

    expect($export->headings())->toBe(ticketExportHeadings())
        ->and($export->map($ticket))->toBe($expected);

    $path = $this->ticketExportDirectory.'/export.xlsx';
    file_put_contents($path, Excel::raw($export, ExcelFormat::XLSX));
    $workbook = IOFactory::load($path);
    $sheet = $workbook->getActiveSheet();
    $rows = $sheet->toArray(null, false, false, false);

    expect($sheet->getHighestColumn())->toBe('T')
        ->and($sheet->getHighestRow())->toBe(2)
        ->and($rows[0])->toBe(ticketExportHeadings())
        ->and($rows[1])->toBe($expected)
        ->and($rows[0])->not->toContain('Status', 'Judul', 'Subkategori', 'Kategori Utama', 'Kategori Pekerjaan', 'Catatan Penutupan')
        ->and($rows[1])->not->toContain('Closed', 'OMITTED_TITLE_SENTINEL', 'OMITTED_SUBCATEGORY_SENTINEL', 'CLOSURE_SENTINEL');
    $workbook->disconnectWorksheets();
});

it('roundtrips an actual 20-column XLSX preserving absent statuses classifications titles routing and notes', function () {
    $first = makeTicketExportFixture(['title' => 'Saved title for the western VPN', 'category_id' => 1, 'status' => 'Closed', 'work_category' => 'Printer', 'closure_note' => 'Saved western closure note', 'resolution_note' => 'Saved western solution']);
    $second = makeTicketExportFixture(['title' => 'Saved title for the eastern VPN', 'category_id' => 2, 'status' => 'Pending Vendor', 'work_category' => 'Network & Eskalasi', 'closure_note' => 'Saved eastern closure note', 'resolution_note' => 'Saved eastern solution']);
    $path = $this->ticketExportDirectory.'/roundtrip.xlsx';
    file_put_contents($path, Excel::raw(new TicketsExport, ExcelFormat::XLSX));
    $import = new TicketsImport;

    Excel::import($import, $path, null, ExcelFormat::XLSX);

    expect(Ticket::query()->count())->toBe(2)
        ->and($import->created)->toBe(0)
        ->and($import->updated)->toBe(2)
        ->and($first->fresh()->category_id)->toBe(1)
        ->and($first->fresh()->title)->toBe('Saved title for the western VPN')
        ->and($first->fresh()->status)->toBe('Closed')
        ->and($first->fresh()->work_category)->toBe('Printer')
        ->and($first->fresh()->closure_note)->toBe('Saved western closure note')
        ->and($first->fresh()->resolution_note)->toBe('Saved western solution')
        ->and($first->fresh()->assigned_group)->toBe('helpdesk_l1')
        ->and($first->fresh()->team_key)->toBe('helpdesk')
        ->and($first->fresh()->current_layer)->toBe(1)
        ->and($second->fresh()->category_id)->toBe(2)
        ->and($second->fresh()->title)->toBe('Saved title for the eastern VPN')
        ->and($second->fresh()->status)->toBe('Pending Vendor')
        ->and($second->fresh()->work_category)->toBe('Network & Eskalasi')
        ->and($second->fresh()->closure_note)->toBe('Saved eastern closure note')
        ->and($second->fresh()->resolution_note)->toBe('Saved eastern solution')
        ->and($second->fresh()->assigned_group)->toBe('helpdesk_l1')
        ->and($second->fresh()->team_key)->toBe('helpdesk')
        ->and($second->fresh()->current_layer)->toBe(1);
});

it('exports the operational main category when a legacy work category is blank', function (string $status, ?string $workCategory) {
    $ticket = makeTicketExportFixture(['status' => $status, 'work_category' => $workCategory]);

    expect((new TicketsExport)->map($ticket)[3])->toBe('Network');
})->with([
    'open null' => ['New', null],
    'open empty' => ['New', ''],
    'open whitespace' => ['New', '   '],
    'legacy Closed null' => ['Closed', null],
    'legacy Closed empty' => ['Closed', ''],
    'legacy Closed whitespace' => ['Closed', '   '],
]);

it('preserves a null work classification when the unchanged exported operational name is also a valid work category', function (string $status, bool $close, ?string $expectedWorkCategory) {
    DB::table('ticket_categories')->insert(['id' => 4, 'type' => 'Incident', 'main_category' => 'Printer', 'sub_category' => 'Printer', 'assigned_team' => 'helpdesk_l1']);
    $ticket = makeTicketExportFixture(['category_id' => 4, 'status' => $status, 'work_category' => null, 'closure_note' => 'Keep the saved note.']);
    $path = $this->ticketExportDirectory.'/printer-fallback.xlsx';
    file_put_contents($path, Excel::raw(new TicketsExport, ExcelFormat::XLSX));

    if ($close) {
        $workbook = IOFactory::load($path);
        $workbook->getActiveSheet()->setCellValue('U1', 'Status');
        $workbook->getActiveSheet()->setCellValue('U2', 'Closed');
        (new Xlsx($workbook))->save($path);
        $workbook->disconnectWorksheets();
    }

    Excel::import(new TicketsImport, $path, null, ExcelFormat::XLSX);

    expect($ticket->fresh()->work_category)->toBe($expectedWorkCategory)
        ->and($ticket->fresh()->category_id)->toBe(4)
        ->and($ticket->fresh()->title)->toBe('Original saved title')
        ->and($ticket->fresh()->closure_note)->toBe('Keep the saved note.')
        ->and($ticket->fresh()->assigned_group)->toBe('helpdesk_l1')
        ->and($ticket->fresh()->status)->toBe($close ? 'Closed' : $status);
})->with([
    'unchanged open ticket' => ['New', false, null],
    'unchanged legacy Closed ticket' => ['Closed', false, null],
    'explicit transition to Closed' => ['Solved', true, 'Printer'],
]);

it('imports a new unified classified row only when its operational category resolves uniquely', function (bool $hasOperationalMatch) {
    if ($hasOperationalMatch) {
        DB::table('ticket_categories')->insert(['id' => 4, 'type' => 'Incident', 'main_category' => 'Printer', 'sub_category' => 'Printer', 'assigned_team' => 'helpdesk_l1']);
    }

    $path = $this->ticketExportDirectory.'/unified-new.xlsx';
    writeTicketImportWorkbook($path, [...ticketExportHeadings(), 'Status'], [ticketExportRow(['Kategori' => 'Printer', 'Status' => 'Closed'])]);
    $errors = [];

    try {
        Excel::import(new TicketsImport, $path, null, ExcelFormat::XLSX);
    } catch (ValidationException $exception) {
        $errors = $exception->errors();
    }

    if ($hasOperationalMatch) {
        $ticket = Ticket::query()->sole();
        expect($errors)->toBe([])
            ->and($ticket->category_id)->toBe(4)
            ->and($ticket->work_category)->toBe('Printer')
            ->and($ticket->title)->toBe('Laptop tidak dapat digunakan.');
    } else {
        expect($errors)->toHaveKey('file')
            ->and(implode(' ', $errors['file']))->toContain('Baris 2')
            ->and(Ticket::query()->count())->toBe(0);
    }
})->with(['unique flat category' => [true], 'no operational match' => [false]]);

it('imports a new 20-column row without a status as New with the selected urgency and solution note', function (string $label, string $urgency) {
    $path = $this->ticketExportDirectory.'/new-without-status.xlsx';
    writeTicketImportWorkbook($path, ticketExportHeadings(), [ticketExportRow([
        'Urgensi' => $label,
        'Catatan Solusi' => 'Imported solution after urgency.',
    ])]);
    $import = new TicketsImport;

    Excel::import($import, $path, null, ExcelFormat::XLSX);

    $ticket = Ticket::query()->sole();

    expect($import->created)->toBe(1)
        ->and($ticket->status)->toBe('New')
        ->and($ticket->urgency)->toBe($urgency)
        ->and($ticket->priority)->toBe(Ticket::calculatePriority('Medium', $urgency))
        ->and($ticket->resolution_note)->toBe('Imported solution after urgency.')
        ->and($ticket->category_id)->toBe(3);
})->with([
    'Minor' => ['Minor', 'Low'],
    'Moderate' => ['Moderate', 'Medium'],
    'Major' => ['Major', 'High'],
]);

it('exports urgency and priority labels while preserving stored values when importing the actual workbook', function (string $urgency, string $label, string $priorityLabel) {
    $priority = Ticket::calculatePriority('Medium', $urgency);
    $ticket = makeTicketExportFixture(['urgency' => $urgency, 'priority' => $priority, 'status' => 'In Progress']);
    $path = $this->ticketExportDirectory.'/urgency-roundtrip.xlsx';
    file_put_contents($path, Excel::raw(new TicketsExport, ExcelFormat::XLSX));
    $workbook = IOFactory::load($path);

    expect($workbook->getActiveSheet()->getCell('J2')->getValue())->toBe($label)
        ->and($workbook->getActiveSheet()->getCell('L2')->getValue())->toBe($priorityLabel);
    $workbook->disconnectWorksheets();

    Excel::import(new TicketsImport, $path, null, ExcelFormat::XLSX);

    expect($ticket->fresh()->urgency)->toBe($urgency)
        ->and($ticket->fresh()->priority)->toBe($priority)
        ->and($ticket->fresh()->status)->toBe('In Progress');
})->with([
    'Minor' => ['Low', 'Minor', 'Minor'],
    'Moderate' => ['Medium', 'Moderate', 'Moderate'],
    'Major' => ['High', 'Major', 'Moderate'],
    'legacy Critical' => ['Critical', 'Major', 'Major'],
]);

it('imports a new uniquely classified legacy 22-column row and generates its missing title from the description', function () {
    $path = $this->ticketExportDirectory.'/new-format.xlsx';
    writeTicketImportWorkbook($path, ticketLegacyExportHeadings(), [ticketLegacyExportRow([
        'Deskripsi' => "  Laptop\tbermasalah\nsetelah pembaruan.  ",
    ])]);
    $import = new TicketsImport;

    Excel::import($import, $path, null, ExcelFormat::XLSX);

    $ticket = Ticket::query()->sole();

    expect($import->created)->toBe(1)
        ->and($ticket->category_id)->toBe(3)
        ->and($ticket->title)->toBe('Laptop bermasalah setelah pembaruan.')
        ->and($ticket->description)->toBe("Laptop\tbermasalah\nsetelah pembaruan.")
        ->and($ticket->requester_id)->toBe(1)
        ->and($ticket->work_category)->toBeNull();
});

it('continues importing legacy 24-column workbooks with explicit titles and subcategories', function () {
    $headings = ticketLegacyDetailedExportHeadings();
    $path = $this->ticketExportDirectory.'/legacy-format.xlsx';
    writeTicketImportWorkbook($path, $headings, [ticketLegacyExportRow([
        'Judul' => 'Explicit legacy title',
        'Kategori Utama' => 'Network',
        'Subkategori' => 'VPN East',
    ])]);
    $import = new TicketsImport;

    Excel::import($import, $path, null, ExcelFormat::XLSX);

    $ticket = Ticket::query()->sole();

    expect($import->created)->toBe(1)
        ->and($ticket->category_id)->toBe(2)
        ->and($ticket->title)->toBe('Explicit legacy title')
        ->and($ticket->work_category)->toBeNull();
});

it('preserves an existing Closed tickets work category when a legacy workbook omits the optional column', function (bool $withLegacyDetails) {
    $ticket = makeTicketExportFixture(['status' => 'Closed', 'work_category' => 'Printer']);
    $headings = ticketLegacyExportHeadings();

    if ($withLegacyDetails) {
        array_splice($headings, 2, 0, ['Judul']);
        array_splice($headings, 5, 0, ['Subkategori']);
    }

    $path = $this->ticketExportDirectory.'/legacy-update.xlsx';
    writeTicketImportWorkbook($path, $headings, [ticketLegacyExportRow([
        'Nomor Tiket' => $ticket->ticket_number,
        'Deskripsi' => 'Updated description from a legacy workbook.',
        'Kategori Utama' => 'Network',
        'Status' => 'Closed',
        'Judul' => 'Original saved title',
        'Subkategori' => 'VPN West',
    ])]);
    $import = new TicketsImport;

    Excel::import($import, $path, null, ExcelFormat::XLSX);

    expect($import->updated)->toBe(1)
        ->and($ticket->fresh()->work_category)->toBe('Printer')
        ->and($ticket->fresh()->category_id)->toBe(1)
        ->and($ticket->fresh()->title)->toBe('Original saved title')
        ->and($ticket->fresh()->description)->toBe('Updated description from a legacy workbook.');
})->with(['legacy 22 columns' => [false], 'legacy 24 columns' => [true]]);

it('imports each allowed work category for a new Closed ticket', function (string $workCategory) {
    $path = $this->ticketExportDirectory.'/classified-closed.xlsx';
    writeTicketImportWorkbook($path, ticketLegacyWorkExportHeadings(), [ticketLegacyExportRow([
        'Status' => 'Closed',
        'Kategori Pekerjaan' => $workCategory,
    ])]);
    $import = new TicketsImport;

    Excel::import($import, $path, null, ExcelFormat::XLSX);

    $ticket = Ticket::query()->sole();

    expect($import->created)->toBe(1)
        ->and($ticket->status)->toBe('Closed')
        ->and($ticket->work_category)->toBe($workCategory)
        ->and($ticket->title)->toBe('Laptop tidak dapat digunakan.')
        ->and($ticket->category_id)->toBe(3);
})->with([
    'Helpdesk & User Support',
    'Email / Account Management',
    'Troubleshoot / Migrasi Sistem',
    'Server & Infrastruktur',
    'SOC / Keamanan Informasi',
    'Printer',
    'Network & Eskalasi',
    'Koordinasi, Project & Reporting',
]);

it('rejects invalid imported work categories on an otherwise valid open ticket', function (string $workCategory) {
    $path = $this->ticketExportDirectory.'/invalid-work-category.xlsx';
    writeTicketImportWorkbook($path, ticketLegacyWorkExportHeadings(), [ticketLegacyExportRow(['Kategori Pekerjaan' => $workCategory])]);
    $errors = [];

    try {
        Excel::import(new TicketsImport, $path, null, ExcelFormat::XLSX);
    } catch (ValidationException $exception) {
        $errors = $exception->errors();
    }

    expect($errors)->toHaveKey('file')
        ->and(implode(' ', $errors['file']))->toContain('Baris 2')
        ->and(Ticket::query()->count())->toBe(0);
})->with(['unknown category' => ['Unlisted category'], 'incorrect case' => ['printer']]);

it('rejects an explicitly blank work category for an existing classified Closed ticket without changing it', function (?string $blankCategory) {
    $ticket = makeTicketExportFixture(['category_id' => 3, 'status' => 'Closed', 'work_category' => 'Printer']);
    $before = $ticket->getAttributes();
    $path = $this->ticketExportDirectory.'/blank-closed-category.xlsx';
    writeTicketImportWorkbook($path, ticketLegacyWorkExportHeadings(), [ticketLegacyExportRow([
        'Nomor Tiket' => $ticket->ticket_number,
        'Deskripsi' => 'This description must not be saved.',
        'Status' => 'Closed',
        'Kategori Pekerjaan' => $blankCategory,
    ])]);
    $errors = [];

    try {
        Excel::import(new TicketsImport, $path, null, ExcelFormat::XLSX);
    } catch (ValidationException $exception) {
        $errors = $exception->errors();
    }

    expect($errors)->toHaveKey('file')
        ->and(implode(' ', $errors['file']))->toContain('Baris 2')
        ->and($ticket->fresh()->getAttributes())->toBe($before)
        ->and(DB::table('ticket_activities')->count())->toBe(0);
})->with(['empty cell' => [null], 'whitespace cell' => ['   ']]);

it('rejects new Closed rows without a work category in either the current or legacy workbook formats', function (string $format) {
    $headings = match ($format) {
        'current' => [...ticketExportHeadings(), 'Status'],
        'legacy 23' => ticketLegacyWorkExportHeadings(),
        'legacy 24' => ticketLegacyDetailedExportHeadings(),
        default => ticketLegacyExportHeadings(),
    };

    $path = $this->ticketExportDirectory.'/missing-closed-category.xlsx';
    $row = $format === 'current' ? ticketExportRow() : ticketLegacyExportRow();
    writeTicketImportWorkbook($path, $headings, [array_replace($row, [
        'Status' => 'Closed',
        'Judul' => 'Legacy Closed ticket',
        'Subkategori' => 'Hardware',
    ])]);
    $errors = [];

    try {
        Excel::import(new TicketsImport, $path, null, ExcelFormat::XLSX);
    } catch (ValidationException $exception) {
        $errors = $exception->errors();
    }

    expect($errors)->toHaveKey('file')
        ->and(implode(' ', $errors['file']))->toContain('Baris 2')
        ->and(Ticket::query()->count())->toBe(0);
})->with(['current', 'legacy 22', 'legacy 23', 'legacy 24']);

it('allows an explicitly blank work category to clear classification on an open ticket', function () {
    $ticket = makeTicketExportFixture(['category_id' => 3, 'work_category' => 'Printer']);
    $path = $this->ticketExportDirectory.'/clear-open-category.xlsx';
    writeTicketImportWorkbook($path, ticketLegacyWorkExportHeadings(), [ticketLegacyExportRow([
        'Nomor Tiket' => $ticket->ticket_number,
        'Kategori Pekerjaan' => null,
    ])]);

    Excel::import(new TicketsImport, $path, null, ExcelFormat::XLSX);

    expect($ticket->fresh()->status)->toBe('New')
        ->and($ticket->fresh()->work_category)->toBeNull()
        ->and($ticket->fresh()->title)->toBe('Original saved title')
        ->and($ticket->fresh()->category_id)->toBe(3);
});

it('rejects ambiguous new or changed classifications and rolls back the entire workbook transaction', function (bool $existing) {
    $ticket = $existing ? makeTicketExportFixture(['category_id' => 3]) : null;
    $before = DB::table('tickets')->orderBy('id')->get()->map(fn (object $record): array => (array) $record)->all();
    $path = $this->ticketExportDirectory.'/ambiguous.xlsx';
    writeTicketImportWorkbook($path, ticketLegacyWorkExportHeadings(), [
        ticketLegacyExportRow(['Deskripsi' => 'This otherwise valid first row must be rolled back.']),
        ticketLegacyExportRow(['Nomor Tiket' => $ticket?->ticket_number, 'Kategori Utama' => 'Network']),
    ]);
    $errors = [];

    try {
        Excel::import(new TicketsImport, $path, null, ExcelFormat::XLSX);
    } catch (ValidationException $exception) {
        $errors = $exception->errors();
    }

    expect($errors)->toHaveKey('file')
        ->and(implode(' ', $errors['file']))->toContain('Baris 3', 'lebih dari satu rincian')
        ->and(DB::table('tickets')->orderBy('id')->get()->map(fn (object $record): array => (array) $record)->all())->toBe($before)
        ->and(DB::table('ticket_activities')->count())->toBe(0);
})->with(['new ticket' => [false], 'existing ticket with changed category' => [true]]);
