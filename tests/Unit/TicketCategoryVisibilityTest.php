<?php

use App\Models\TicketCategory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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
        '2026_05_20_000002_create_ticket_categories_table.php',
        '2026_09_07_000002_add_soft_deletes_to_ticket_categories_table.php',
        '2026_09_07_000003_create_ticket_types_table.php',
        '2026_09_08_000001_add_it_only_to_ticket_types_table.php',
    ] as $migration) {
        (require database_path('migrations/'.$migration))->up();
    }

    DB::table('ticket_types')->insert([
        ['name' => 'Internal Work', 'is_active' => true, 'it_only' => true, 'sort_order' => 3],
        ['name' => 'Retired Internal Work', 'is_active' => false, 'it_only' => true, 'sort_order' => 4],
    ]);
    DB::table('ticket_categories')->insert(array_map(fn (array $category): array => array_replace([
        'id' => null,
        'type' => 'Internal Work',
        'main_category' => 'Internal',
        'sub_category' => '',
        'description' => 'Existing instructions must remain intact.',
        'is_active' => true,
        'needs_approval' => true,
        'assigned_team' => 'security_soc',
        'created_at' => '2026-06-01 08:00:00',
        'updated_at' => '2026-11-15 16:30:00',
        'deleted_at' => null,
    ], $category), [
        ['id' => 1, 'sub_category' => 'Active private category'],
        ['id' => 2, 'sub_category' => 'Inactive private category', 'is_active' => false],
        ['id' => 3, 'sub_category' => 'Deleted private category', 'deleted_at' => '2026-11-20 10:00:00'],
        ['id' => 4, 'type' => 'Incident', 'main_category' => 'Public', 'sub_category' => 'Active public category', 'needs_approval' => false, 'assigned_team' => 'helpdesk_l1'],
        ['id' => 5, 'type' => 'Incident', 'main_category' => 'Public', 'sub_category' => 'Deleted public category', 'deleted_at' => '2026-11-21 11:00:00'],
        ['id' => 6, 'type' => 'Unconfigured Legacy Type', 'main_category' => 'Legacy', 'sub_category' => 'Unconfigured type category', 'description' => null, 'assigned_team' => null],
        ['id' => 7, 'type' => 'Retired Internal Work', 'sub_category' => 'Category on an inactive private type'],
    ]));
});

afterEach(fn () => DB::disconnect('sqlite'));

it('backfills category visibility from old private types including deleted categories without changing existing data', function () {
    $original = DB::table('ticket_categories')->orderBy('id')->get()
        ->map(fn (object $category): array => (array) $category)->all();

    expect(Schema::hasColumn('ticket_categories', 'it_only'))->toBeFalse();

    (require database_path('migrations/2026_12_07_000002_add_it_only_to_ticket_categories_table.php'))->up();

    $migrated = DB::table('ticket_categories')->orderBy('id')->get();
    $originalFields = $migrated->map(function (object $category): array {
        $attributes = (array) $category;
        unset($attributes['it_only']);

        return $attributes;
    })->all();

    expect($originalFields)->toBe($original)
        ->and($migrated->mapWithKeys(fn (object $category): array => [$category->id => (bool) $category->it_only])->all())->toBe([
            1 => true,
            2 => true,
            3 => true,
            4 => false,
            5 => false,
            6 => false,
            7 => true,
        ])
        ->and(TicketCategory::withTrashed()->findOrFail(3)->it_only)->toBeTrue()
        ->and(TicketCategory::findOrFail(4)->it_only)->toBeFalse();

    $newCategoryId = DB::table('ticket_categories')->insertGetId([
        'type' => 'Internal Work',
        'main_category' => 'New category',
        'sub_category' => 'Uses the explicit category setting',
    ]);

    expect(TicketCategory::findOrFail($newCategoryId)->it_only)->toBeFalse();
});
