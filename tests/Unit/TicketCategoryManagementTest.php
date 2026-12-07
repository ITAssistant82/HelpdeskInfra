<?php

use App\Filament\Resources\TicketCategoryResource;
use App\Filament\Resources\TicketCategoryResource\Pages\CreateTicketCategory;
use App\Filament\Resources\TicketCategoryResource\Pages\EditTicketCategory;
use App\Filament\Resources\TicketCategoryResource\Pages\ListTicketCategories;
use App\Filament\Resources\TicketCategoryResource\Widgets\TicketTypesTable;
use App\Models\TicketCategory;
use App\Models\User;
use App\Support\Tickets\TicketCategoryManagement;
use App\Support\Tickets\TicketCategorySelection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    config([
        'database.default' => 'sqlite',
        'database.connections.sqlite.database' => ':memory:',
        'cache.default' => 'array',
    ]);
    DB::purge('sqlite');

    foreach ([
        '0001_01_01_000000_create_users_table.php',
        '2026_05_07_074158_create_permission_tables.php',
        '2026_05_20_000002_create_ticket_categories_table.php',
        '2026_05_20_000006_create_category_approvers_table.php',
        '2026_09_07_000002_add_soft_deletes_to_ticket_categories_table.php',
        '2026_09_07_000003_create_ticket_types_table.php',
        '2026_09_08_000001_add_it_only_to_ticket_types_table.php',
        '2026_09_08_000002_add_color_to_ticket_types_table.php',
        '2026_12_07_000002_add_it_only_to_ticket_categories_table.php',
    ] as $migration) {
        (require database_path('migrations/'.$migration))->up();
    }

    DB::table('users')->insert([
        ['id' => 1, 'name' => 'Requester', 'email' => 'management-requester@example.test', 'password' => 'unused'],
        ['id' => 2, 'name' => 'Category manager', 'email' => 'management-admin@example.test', 'password' => 'unused'],
        ['id' => 3, 'name' => 'Staff without category permissions', 'email' => 'management-staff@example.test', 'password' => 'unused'],
    ]);
    DB::table('roles')->insert([
        ['id' => 1, 'name' => 'user', 'guard_name' => 'web'],
        ['id' => 2, 'name' => 'admin', 'guard_name' => 'web'],
        ['id' => 3, 'name' => 'helpdesk_l1', 'guard_name' => 'web'],
    ]);
    foreach ([1 => 1, 2 => 2, 3 => 3] as $userId => $roleId) {
        DB::table('model_has_roles')->insert(['model_id' => $userId, 'model_type' => User::class, 'role_id' => $roleId]);
    }
    DB::table('permissions')->insert([
        ['id' => 1, 'name' => 'create_ticket_category', 'guard_name' => 'web'],
        ['id' => 2, 'name' => 'view_any_ticket_category', 'guard_name' => 'web'],
    ]);
    DB::table('role_has_permissions')->insert([
        ['role_id' => 2, 'permission_id' => 1],
        ['role_id' => 2, 'permission_id' => 2],
    ]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    DB::table('ticket_types')->insert([
        'name' => 'Internal Work',
        'is_active' => true,
        'it_only' => true,
        'sort_order' => 0,
    ]);
    DB::table('ticket_categories')->insert([
        ['id' => 1, 'type' => 'Service Request', 'main_category' => 'Network', 'sub_category' => 'VPN', 'is_active' => true, 'assigned_team' => 'network_team'],
        ['id' => 2, 'type' => 'Incident', 'main_category' => 'Email', 'sub_category' => 'Email', 'is_active' => true, 'assigned_team' => 'm365_team'],
        ['id' => 3, 'type' => 'Service Request', 'main_category' => 'Shared', 'sub_category' => 'Shared', 'is_active' => true, 'assigned_team' => 'helpdesk_l1'],
    ]);
});

afterEach(fn () => DB::disconnect('sqlite'));

function categoryManagementCreateData(array $attributes = []): array
{
    return array_replace([
        'category_name' => 'Hardware',
        'description' => 'Perangkat dan kebutuhan pendukung.',
        'is_active' => true,
        'it_only' => false,
        'needs_approval' => false,
        'assigned_team' => 'helpdesk_l1',
    ], $attributes);
}

it('shows a single category name on the category master form while retaining its operational fields', function () {
    $page = Livewire::actingAs(User::findOrFail(2))->test(CreateTicketCategory::class)
        ->assertFormFieldIsVisible('category_name')
        ->assertFormFieldDoesNotExist('type')
        ->assertFormFieldDoesNotExist('main_category')
        ->assertFormFieldDoesNotExist('sub_category')
        ->assertFormFieldIsVisible('description')
        ->assertFormFieldIsVisible('is_active')
        ->assertFormFieldIsVisible('it_only')
        ->assertFormFieldIsVisible('needs_approval')
        ->assertFormFieldIsVisible('assigned_team');

    $field = $page->instance()->form->getFlatFields(withHidden: false)['category_name'];
    expect($field->getLabel())->toBe('Nama Kategori');
});

it('creates a category from one name and derives a public Incident type while retaining operational settings', function () {
    DB::table('ticket_types')->where('name', 'Service Request')->update(['sort_order' => 0]);

    Livewire::actingAs(User::findOrFail(2))->test(CreateTicketCategory::class)
        ->fillForm(categoryManagementCreateData([
            'category_name' => '  Perangkat Baru  ',
            'is_active' => false,
            'it_only' => true,
            'needs_approval' => true,
            'assigned_team' => 'm365_team',
        ]))
        ->set('data.type', 'Internal Work')
        ->set('data.main_category', 'Forged parent')
        ->set('data.sub_category', 'Forged child')
        ->call('create')
        ->assertHasNoFormErrors();

    $category = TicketCategory::query()->where('id', '>', 3)->sole();

    expect($category->type)->toBe('Incident')
        ->and($category->main_category)->toBe('Perangkat Baru')
        ->and($category->sub_category)->toBe('Perangkat Baru')
        ->and($category->description)->toBe('Perangkat dan kebutuhan pendukung.')
        ->and($category->is_active)->toBeFalse()
        ->and($category->it_only)->toBeTrue()
        ->and($category->needs_approval)->toBeTrue()
        ->and($category->assigned_team)->toBe('m365_team');
});

it('falls back to an active public type when Incident cannot be used for a new category', function (string $reason) {
    if ($reason === 'missing') {
        DB::table('ticket_types')->where('name', 'Incident')->delete();
    } else {
        DB::table('ticket_types')->where('name', 'Incident')->update([
            $reason === 'inactive' ? 'is_active' : 'it_only' => $reason !== 'inactive',
        ]);
    }

    Livewire::actingAs(User::findOrFail(2))->test(CreateTicketCategory::class)
        ->fillForm(categoryManagementCreateData())
        ->call('create')
        ->assertHasNoFormErrors();

    expect(TicketCategory::query()->where('id', '>', 3)->sole()->type)->toBe('Service Request');
})->with(['inactive Incident' => ['inactive'], 'IT-only Incident' => ['it_only'], 'missing Incident' => ['missing']]);

it('rejects a new category with a visible name error when there is no active public type', function () {
    DB::table('ticket_types')->where('it_only', false)->update(['is_active' => false]);

    Livewire::actingAs(User::findOrFail(2))->test(CreateTicketCategory::class)
        ->fillForm(categoryManagementCreateData())
        ->call('create')
        ->assertHasFormErrors(['category_name']);

    expect(TicketCategory::query()->count())->toBe(3);
});

it('rejects blank and overlong category names before saving', function (?string $name) {
    Livewire::actingAs(User::findOrFail(2))->test(CreateTicketCategory::class)
        ->fillForm(categoryManagementCreateData(['category_name' => $name]))
        ->call('create')
        ->assertHasFormErrors(['category_name']);

    expect(TicketCategory::query()->count())->toBe(3);
})->with(['missing' => [null], 'empty' => [''], 'whitespace' => [" \t\n "], 'too long' => [str_repeat('a', 256)]]);

it('fills the combined legacy name and preserves its original type and category pair on unrelated edits', function () {
    $legacy = TicketCategory::findOrFail(1);
    DB::table('ticket_types')->where('name', 'Service Request')->update(['is_active' => false]);

    Livewire::actingAs(User::findOrFail(2))->test(EditTicketCategory::class, ['record' => $legacy->getKey()])
        ->assertFormSet(['category_name' => TicketCategorySelection::label($legacy)])
        ->assertFormFieldDoesNotExist('type')
        ->assertFormFieldDoesNotExist('main_category')
        ->assertFormFieldDoesNotExist('sub_category')
        ->fillForm(['description' => 'Updated instructions for this existing category.'])
        ->set('data.type', 'Incident')
        ->set('data.main_category', 'Forged parent')
        ->set('data.sub_category', 'Forged child')
        ->call('save')
        ->assertHasNoFormErrors();

    $legacy->refresh();

    expect($legacy->type)->toBe('Service Request')
        ->and($legacy->main_category)->toBe('Network')
        ->and($legacy->sub_category)->toBe('VPN')
        ->and($legacy->description)->toBe('Updated instructions for this existing category.');
});

it('renames a category using one name while always preserving its original type', function () {
    $legacy = TicketCategory::findOrFail(1);

    Livewire::actingAs(User::findOrFail(2))->test(EditTicketCategory::class, ['record' => $legacy->getKey()])
        ->fillForm(['category_name' => '  Akses Jaringan  '])
        ->set('data.type', 'Incident')
        ->call('save')
        ->assertHasNoFormErrors();

    $legacy->refresh();

    expect($legacy->type)->toBe('Service Request')
        ->and($legacy->main_category)->toBe('Akses Jaringan')
        ->and($legacy->sub_category)->toBe('Akses Jaringan');
});

it('persists the category IT-only setting independently of its existing type and name', function (bool $before, bool $after) {
    DB::table('ticket_categories')->where('id', 1)->update(['it_only' => $before]);

    Livewire::actingAs(User::findOrFail(2))->test(EditTicketCategory::class, ['record' => 1])
        ->assertFormSet(['it_only' => $before])
        ->fillForm(['it_only' => $after])
        ->call('save')
        ->assertHasNoFormErrors();

    $category = TicketCategory::findOrFail(1);

    expect($category->it_only)->toBe($after)
        ->and($category->type)->toBe('Service Request')
        ->and($category->main_category)->toBe('Network')
        ->and($category->sub_category)->toBe('VPN');
})->with(['make private' => [false, true], 'make public' => [true, false]]);

it('rejects duplicate category tuples through the visible category name on create and rename', function (bool $editing) {
    if ($editing) {
        $page = Livewire::actingAs(User::findOrFail(2))->test(EditTicketCategory::class, ['record' => 1])
            ->fillForm(['category_name' => 'Shared']);
    } else {
        $page = Livewire::actingAs(User::findOrFail(2))->test(CreateTicketCategory::class)
            ->fillForm(categoryManagementCreateData(['category_name' => '  Email  ']));
    }

    $page->call($editing ? 'save' : 'create')->assertHasFormErrors(['category_name']);

    expect(TicketCategory::query()->count())->toBe(3)
        ->and(TicketCategory::findOrFail(1)->main_category)->toBe('Network');
})->with(['create duplicate' => [false], 'rename duplicate' => [true]]);

it('rejects case-insensitive legacy combined names across types including deleted categories', function (bool $deleted) {
    $legacy = TicketCategory::findOrFail(1);

    if ($deleted) {
        DB::table('ticket_categories')->where('id', 1)->update(['deleted_at' => now()]);
    }

    Livewire::actingAs(User::findOrFail(2))->test(CreateTicketCategory::class)
        ->fillForm(categoryManagementCreateData(['category_name' => mb_strtolower(TicketCategorySelection::label($legacy))]))
        ->call('create')
        ->assertHasFormErrors(['category_name']);

    expect(TicketCategory::withTrashed()->count())->toBe(3);
})->with(['existing legacy name' => [false], 'deleted legacy name' => [true]]);

it('allows unrelated edits to an unchanged historical category name duplicated across types', function () {
    DB::table('ticket_categories')->insert([
        'id' => 4,
        'type' => 'Service Request',
        'main_category' => 'Email',
        'sub_category' => 'Email',
    ]);

    Livewire::actingAs(User::findOrFail(2))->test(EditTicketCategory::class, ['record' => 2])
        ->assertFormSet(['category_name' => 'Email'])
        ->fillForm(['description' => 'Only the existing instructions changed.'])
        ->call('save')
        ->assertHasNoFormErrors();

    $category = TicketCategory::findOrFail(2);

    expect($category->type)->toBe('Incident')
        ->and($category->main_category)->toBe('Email')
        ->and($category->sub_category)->toBe('Email')
        ->and($category->description)->toBe('Only the existing instructions changed.');
});

it('normalizes category names on the server independently of posted internal fields', function () {
    $this->actingAs(User::findOrFail(2));

    $data = TicketCategoryManagement::apply([
        'category_name' => '  Keamanan  ',
        'type' => 'Internal Work',
        'main_category' => 'Forged parent',
        'sub_category' => 'Forged child',
        'it_only' => true,
        'description' => 'Keep this description.',
    ]);

    expect($data['type'])->toBe('Incident')
        ->and($data['main_category'])->toBe('Keamanan')
        ->and($data['sub_category'])->toBe('Keamanan')
        ->and($data['it_only'])->toBeTrue()
        ->and($data['description'])->toBe('Keep this description.')
        ->and($data)->not->toHaveKey('category_name');
});

it('rejects duplicate names and unavailable default types on the server with category name errors', function (bool $disablePublicTypes) {
    $this->actingAs(User::findOrFail(2));

    if ($disablePublicTypes) {
        DB::table('ticket_types')->where('it_only', false)->update(['is_active' => false]);
    }
    $errors = [];

    try {
        TicketCategoryManagement::apply(['category_name' => $disablePublicTypes ? 'New category' : 'Email']);
    } catch (ValidationException $exception) {
        $errors = $exception->errors();
    }

    expect($errors)->toHaveKey('data.category_name');
})->with(['duplicate tuple' => [false], 'no public type' => [true]]);

it('removes separate type management from the category list', function () {
    $page = Livewire::actingAs(User::findOrFail(2))->test(ListTicketCategories::class)
        ->assertActionDoesNotExist('createTicketType')
        ->assertTableColumnDoesNotExist('type')
        ->assertDontSee('Tambah Tipe Tiket');

    expect($page->instance()->getTable()->getFilter('type'))->toBeNull()
        ->and($page->instance()->getVisibleHeaderWidgets())->not->toContain(TicketTypesTable::class)
        ->and(TicketCategoryResource::getWidgets())->not->toContain(TicketTypesTable::class);
});

it('shows and filters the IT-only setting directly on the category list', function () {
    DB::table('ticket_categories')->where('id', 1)->update(['it_only' => true]);
    $private = TicketCategory::findOrFail(1);
    $public = TicketCategory::findOrFail(2);

    $page = Livewire::actingAs(User::findOrFail(2))->test(ListTicketCategories::class)
        ->assertTableColumnExists('it_only')
        ->assertTableFilterExists('it_only')
        ->assertTableColumnStateSet('it_only', true, $private)
        ->assertTableColumnStateSet('it_only', false, $public);

    $page->filterTable('it_only', true)
        ->assertCanSeeTableRecords([$private])
        ->assertCanNotSeeTableRecords([$public]);

    $page->filterTable('it_only', false)
        ->assertCanSeeTableRecords([$public])
        ->assertCanNotSeeTableRecords([$private]);
});

it('keeps category management permissions unchanged', function (int $userId, bool $canView, bool $canManage) {
    $this->actingAs(User::findOrFail($userId));
    $category = TicketCategory::findOrFail(1);

    expect(TicketCategoryResource::canViewAny())->toBe($canView)
        ->and(TicketCategoryResource::canCreate())->toBe($canManage)
        ->and(TicketCategoryResource::canEdit($category))->toBe($canManage)
        ->and(TicketCategoryResource::canDelete($category))->toBe($canManage);
})->with([
    'requester' => [1, false, false],
    'staff without permissions' => [3, true, false],
    'manager with permissions' => [2, true, true],
]);
