<?php

use App\Filament\Resources\TicketResource\Pages\ListTickets;
use App\Filament\Resources\TicketResource\Pages\ViewTicket;
use App\Filament\Resources\TicketResource\RelationManagers\CommentsRelationManager;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use App\Services\TicketConversation;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    config([
        'database.default' => 'sqlite',
        'database.connections.sqlite.database' => ':memory:',
        'cache.default' => 'array',
    ]);
    DB::purge('sqlite');
    Notification::fake();
    Carbon::setTestNow('2026-12-02 09:00:00');

    foreach ([
        '0001_01_01_000000_create_users_table.php',
        '2026_05_07_074158_create_permission_tables.php',
        '2026_05_20_000002_create_ticket_categories_table.php',
        '2026_05_20_000003_create_tickets_table.php',
        '2026_05_20_000004_create_ticket_comments_table.php',
        '2026_05_20_000005_create_ticket_activities_table.php',
        '2026_06_11_041158_create_ticket_layers_table.php',
        '2026_06_11_043356_add_team_key_and_current_layer_to_tickets_table.php',
        '2026_06_30_000001_create_ticket_helpers_table.php',
        '2026_08_04_000001_create_ticket_escalation_exclusions_table.php',
        '2026_12_02_000001_add_ticket_response_tracking.php',
        '2026_12_07_000003_add_work_category_to_tickets_table.php',
    ] as $migration) {
        (require database_path('migrations/'.$migration))->up();
    }

    foreach ([1 => 'Requester', 2 => 'Technician', 3 => 'Other requester', 4 => 'Other technician'] as $id => $name) {
        DB::table('users')->insert([
            'id' => $id,
            'name' => $name,
            'email' => 'conversation-'.$id.'@example.test',
            'password' => 'unused-test-password',
        ]);
    }
    DB::table('roles')->insert([
        ['id' => 1, 'name' => 'user', 'guard_name' => 'web'],
        ['id' => 2, 'name' => 'admin', 'guard_name' => 'web'],
    ]);
    foreach ([1 => 1, 2 => 2, 3 => 1, 4 => 2] as $userId => $roleId) {
        DB::table('model_has_roles')->insert(['model_id' => $userId, 'model_type' => User::class, 'role_id' => $roleId]);
    }
    DB::table('ticket_categories')->insert([
        'id' => 1,
        'type' => 'Incident',
        'main_category' => 'IT',
        'sub_category' => 'Network',
    ]);
    Auth::setUser(User::findOrFail(1));
});

afterEach(function () {
    Carbon::setTestNow();
    DB::disconnect('sqlite');
});

function makeTicketConversationFixture(array $attributes = []): Ticket
{
    $id = DB::table('tickets')->insertGetId(array_merge([
        'ticket_number' => 'CONVERSATION-'.Str::uuid(),
        'type' => 'Incident',
        'category_id' => 1,
        'title' => 'Network issue',
        'description' => 'Cannot access network',
        'location' => 'BSD',
        'requester_id' => 1,
        'requester_unit' => 'Finance',
        'impact' => 'Medium',
        'status' => 'Pending User',
        'assigned_to' => 2,
        'first_response_at' => now(),
        'sla_deadline' => now()->addDay(),
        'created_at' => now(),
        'updated_at' => now(),
    ], $attributes));

    return Ticket::findOrFail($id);
}

function prepareTicketListChatTables(): void
{
    foreach ([
        '2026_05_20_000007_create_ticket_approvals_table.php',
        '2026_06_08_081000_create_ticket_attachments_table.php',
        '2026_09_07_000002_add_soft_deletes_to_ticket_categories_table.php',
        '2026_09_07_000003_create_ticket_types_table.php',
        '2026_09_08_000001_add_it_only_to_ticket_types_table.php',
        '2026_09_08_000002_add_color_to_ticket_types_table.php',
        '2026_12_07_000002_add_it_only_to_ticket_categories_table.php',
    ] as $migration) {
        (require database_path('migrations/'.$migration))->up();
    }
}

it('forces own-ticket public messages and leaves every ticket field and workflow untouched', function () {
    $ticket = makeTicketConversationFixture();
    $other = makeTicketConversationFixture(['requester_id' => 3]);
    $before = $ticket->getAttributes();

    Carbon::setTestNow('2026-12-02 09:15:00');
    $attributes = TicketConversation::messageAttributes($ticket, [
        'content' => '  Connection is still unavailable.  ',
        'user_id' => 2,
        'ticket_id' => $other->id,
        'is_internal' => true,
        'status' => 'In Progress',
    ]);
    $message = $ticket->comments()->create($attributes);

    expect($message->ticket_id)->toBe($ticket->id);
    expect($message->user_id)->toBe(1);
    expect($message->is_internal)->toBeFalse();
    expect($message->content)->toBe('Connection is still unavailable.');
    expect($ticket->fresh()->getAttributes())->toBe($before);
    expect($other->comments()->count())->toBe(0);
    expect(DB::table('ticket_activities')->count())->toBe(0);
    Notification::assertNothingSent();
});

it('rejects other requesters and inaccessible staff even when a mounted record becomes stale', function () {
    $ticket = makeTicketConversationFixture();
    Auth::setUser(User::findOrFail(3));
    expect(TicketConversation::canParticipate($ticket))->toBeFalse();
    expect(fn () => TicketConversation::messageAttributes($ticket, ['content' => 'Unauthorized']))
        ->toThrow(AuthorizationException::class);

    Auth::setUser(User::findOrFail(4));
    expect(TicketConversation::canParticipate($ticket))->toBeFalse();
    expect(fn () => TicketConversation::messageAttributes($ticket, ['content' => 'Unauthorized']))
        ->toThrow(AuthorizationException::class);

    Auth::setUser(User::findOrFail(2));
    expect(TicketConversation::canParticipate($ticket))->toBeTrue();
    DB::table('tickets')->where('id', $ticket->id)->update(['assigned_to' => 4]);
    expect(fn () => TicketConversation::messageAttributes($ticket, ['content' => 'Stale modal']))
        ->toThrow(AuthorizationException::class);
    expect($ticket->comments()->count())->toBe(0);
});

it('hides messages from an old requester snapshot after ticket ownership changes', function () {
    $ticket = makeTicketConversationFixture();
    DB::table('ticket_comments')->insert([
        'ticket_id' => $ticket->id,
        'user_id' => 2,
        'content' => 'Conversation for the current ticket owner',
        'is_internal' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('tickets')->where('id', $ticket->id)->update(['requester_id' => 3]);

    expect(TicketConversation::canParticipate($ticket))->toBeFalse();
    expect(fn () => TicketConversation::messageAttributes($ticket, ['content' => 'Old requester']))
        ->toThrow(AuthorizationException::class);
    Livewire::test(CommentsRelationManager::class, ['ownerRecord' => $ticket, 'pageClass' => ViewTicket::class])
        ->assertDontSee('Conversation for the current ticket owner')
        ->assertActionHidden(TestAction::make('create')->table());
});

it('keeps existing staff internal-note access without counting it as a public reply', function () {
    $ticket = makeTicketConversationFixture();
    Auth::setUser(User::findOrFail(2));

    $message = $ticket->comments()->create(TicketConversation::messageAttributes($ticket, [
        'content' => 'Private investigation note',
        'user_id' => 3,
        'is_internal' => true,
    ]));

    expect($message->user_id)->toBe(2);
    expect($message->is_internal)->toBeTrue();
    expect($ticket->fresh()->first_public_reply_at)->toBeNull();
    expect($ticket->fresh()->status)->toBe('Pending User');
});

it('allows conversation on closed tickets without implicitly reopening them and validates message text', function () {
    $ticket = makeTicketConversationFixture(['status' => 'Closed', 'closed_at' => now()]);
    $before = $ticket->getAttributes();
    $ticket->comments()->create(TicketConversation::messageAttributes($ticket, ['content' => 'Thank you for the help.']));
    expect($ticket->fresh()->getAttributes())->toBe($before);

    foreach (['   ', [], str_repeat('x', 10001)] as $content) {
        expect(fn () => TicketConversation::messageAttributes($ticket, ['content' => $content]))
            ->toThrow(ValidationException::class);
    }
});

it('lets the requester send through the real view-page conversation action while hiding internal notes', function () {
    $ticket = makeTicketConversationFixture();
    DB::table('ticket_comments')->insert([
        ['ticket_id' => $ticket->id, 'user_id' => 2, 'content' => 'Public technician reply', 'is_internal' => false, 'created_at' => now(), 'updated_at' => now()],
        ['ticket_id' => $ticket->id, 'user_id' => 2, 'content' => 'Confidential internal note', 'is_internal' => true, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $component = Livewire::test(CommentsRelationManager::class, [
        'ownerRecord' => $ticket,
        'pageClass' => ViewTicket::class,
    ])
        ->assertSee('Public technician reply')
        ->assertDontSee('Confidential internal note')
        ->assertActionVisible(TestAction::make('create')->table())
        ->callAction(TestAction::make('create')->table(), data: ['content' => '<script>alert("unsafe")</script> My reply'])
        ->assertHasNoActionErrors()
        ->assertSee('&lt;script&gt;', escape: false)
        ->assertDontSee('<script>alert("unsafe")</script>', escape: false);

    expect($component->instance()->isReadOnly())->toBeFalse();
    $message = TicketComment::query()->where('user_id', 1)->firstOrFail();
    expect($message->is_internal)->toBeFalse();
    expect($message->ticket_id)->toBe($ticket->id);
    expect($ticket->fresh()->status)->toBe('Pending User');
    $component->assertActionHidden(TestAction::make('delete')->table($message));
});

it('denies the real create action for a requester viewing another ticket', function () {
    $ticket = makeTicketConversationFixture(['requester_id' => 3]);

    expect(CommentsRelationManager::canViewForRecord($ticket, ViewTicket::class))->toBeFalse();
    Livewire::test(CommentsRelationManager::class, ['ownerRecord' => $ticket, 'pageClass' => ViewTicket::class])
        ->assertActionHidden(TestAction::make('create')->table())
        ->call('mountAction', 'create', [], ['table' => true])
        ->assertForbidden();
    expect($ticket->comments()->count())->toBe(0);
});

it('retains staff-only internal notes and deletes through the rendered chat button context', function (string $pageClass) {
    $ticket = makeTicketConversationFixture();
    Auth::setUser(User::findOrFail(2));

    $component = Livewire::test(CommentsRelationManager::class, [
        'ownerRecord' => $ticket,
        'pageClass' => $pageClass,
    ])
        ->callAction(TestAction::make('create')->table(), data: [
            'content' => 'Private technician investigation',
            'is_internal' => true,
        ])
        ->assertHasNoActionErrors()
        ->assertSee('Private technician investigation');

    $message = $ticket->comments()->firstOrFail();
    expect($message->is_internal)->toBeTrue();
    expect($message->user_id)->toBe(2);
    expect($ticket->fresh()->first_public_reply_at)->toBeNull();

    $document = new DOMDocument;
    @$document->loadHTML($component->html());
    $xpath = new DOMXPath($document);
    $button = $xpath->query('//button[contains(concat(" ", normalize-space(@class), " "), " ticket-chat__delete ")]')->item(0);
    expect($button)->not->toBeNull();
    expect($button->getAttribute('wire:click'))->toBe("mountAction('delete', {}, { table: true, recordKey: '{$message->getKey()}' })");

    $component
        ->assertActionVisible(TestAction::make('delete')->table($message))
        ->call('mountAction', 'delete', [], ['table' => true, 'recordKey' => (string) $message->getKey()])
        ->assertActionMounted(TestAction::make('delete')->table($message))
        ->call('callMountedAction')
        ->assertDontSee('Private technician investigation');
    expect($ticket->comments()->count())->toBe(0);
})->with([
    'ticket detail' => [ViewTicket::class],
    'ticket-list chat popup' => [ListTickets::class],
]);

it('revokes staff conversation access after an unassigned ticket leaves their routed queue', function () {
    $ticket = makeTicketConversationFixture(['assigned_to' => null, 'assigned_group' => 'admin']);
    Auth::setUser(User::findOrFail(2));
    expect(TicketConversation::canParticipate($ticket))->toBeTrue();

    DB::table('tickets')->where('id', $ticket->id)->update([
        'assigned_group' => 'network_team',
        'team_key' => 'network',
        'current_layer' => 1,
    ]);

    expect(TicketConversation::canParticipate($ticket))->toBeFalse();
    expect(fn () => TicketConversation::messageAttributes($ticket, ['content' => 'Old queue message']))
        ->toThrow(AuthorizationException::class);
    expect(CommentsRelationManager::canViewForRecord($ticket, ViewTicket::class))->toBeFalse();
});

it('denies standalone conversation access to a roleless requester', function () {
    $ticket = makeTicketConversationFixture(['requester_id' => 3]);
    DB::table('model_has_roles')->where('model_id', 3)->delete();
    Auth::setUser(User::findOrFail(3));

    expect(TicketConversation::canParticipate($ticket))->toBeFalse();
    expect(fn () => TicketConversation::messageAttributes($ticket, ['content' => 'Roleless message']))
        ->toThrow(AuthorizationException::class);
    expect(CommentsRelationManager::canViewForRecord($ticket, ViewTicket::class))->toBeFalse();
});

it('opens the actual ticket-list conversation modal with the correct comment visibility', function (int $viewerId, bool $isStaff) {
    prepareTicketListChatTables();
    $ticket = makeTicketConversationFixture();
    $otherTicket = makeTicketConversationFixture();
    DB::table('ticket_comments')->insert([
        ['ticket_id' => $ticket->id, 'user_id' => 2, 'content' => 'Public modal message', 'is_internal' => false, 'created_at' => now(), 'updated_at' => now()],
        ['ticket_id' => $ticket->id, 'user_id' => 2, 'content' => 'Confidential modal note', 'is_internal' => true, 'created_at' => now(), 'updated_at' => now()],
        ['ticket_id' => $otherTicket->id, 'user_id' => 2, 'content' => 'Different ticket popup history', 'is_internal' => false, 'created_at' => now(), 'updated_at' => now()],
    ]);
    Auth::setUser(User::findOrFail($viewerId));
    $before = $ticket->getAttributes();

    $page = Livewire::test(ListTickets::class)
        ->mountAction(TestAction::make('comments')->table($ticket));
    $html = $page->effects['partials']['action-modals'] ?? $page->html();

    expect($page->instance()->getMountedAction()->hasFormWrapper())->toBeFalse();
    expect($html)->toContain('Public modal message', 'wire:model="messageText"', 'wire:submit="sendMessage"');
    expect($html)->toContain('ticket-chat-modal-'.$ticket->id);
    if ($isStaff) {
        expect($html)->toContain('Confidential modal note');
    } else {
        expect($html)->not->toContain('Confidential modal note');
    }

    $document = new DOMDocument;
    @$document->loadHTML($html);
    $xpath = new DOMXPath($document);
    expect($xpath->query('//form//form')->length)->toBe(0);
    expect($xpath->query('//form[@*[name()="wire:submit"]="sendMessage"]')->length)->toBe(1);
    expect($ticket->fresh()->getAttributes())->toBe($before);
    Notification::assertNothingSent();

    Livewire::test(CommentsRelationManager::class, ['ownerRecord' => $ticket, 'pageClass' => ListTickets::class])
        ->set('messageText', 'Reply from the ticket-list popup')
        ->call('sendMessage')
        ->assertHasNoErrors()
        ->assertSee('Reply from the ticket-list popup');
    $sent = $ticket->comments()->where('content', 'Reply from the ticket-list popup')->sole();
    expect($sent->user_id)->toBe($viewerId);
    expect($sent->is_internal)->toBeFalse();
    expect($otherTicket->comments()->count())->toBe(1);

    $page->unmountAction()->mountAction(TestAction::make('comments')->table($otherTicket));
    $otherHtml = $page->effects['partials']['action-modals'] ?? $page->html();
    expect($otherHtml)->toContain('Different ticket popup history', 'ticket-chat-modal-'.$otherTicket->id);
    expect($otherHtml)->not->toContain('Public modal message', 'Reply from the ticket-list popup', 'Confidential modal note');
})->with([
    'requester' => [1, false],
    'staff' => [2, true],
]);

it('sends from the inline chat composer as the requester while preserving the ticket workflow', function () {
    $ticket = makeTicketConversationFixture();
    $before = $ticket->getAttributes();

    $component = Livewire::test(CommentsRelationManager::class, [
        'ownerRecord' => $ticket,
        'pageClass' => ViewTicket::class,
    ])
        ->set('messageText', '  <script>alert("chat")</script> My update  ')
        ->set('messageIsInternal', true)
        ->call('sendMessage')
        ->assertHasNoErrors()
        ->assertSet('messageText', '')
        ->assertSet('messageIsInternal', false)
        ->assertSee('&lt;script&gt;', escape: false)
        ->assertDontSee('<script>alert("chat")</script>', escape: false);

    $message = $ticket->comments()->sole();
    expect($message->user_id)->toBe(1);
    expect($message->is_internal)->toBeFalse();
    expect($message->content)->toBe('<script>alert("chat")</script> My update');
    expect($component->html())->toContain('data-chat-direction="outgoing"');
    expect($ticket->fresh()->getAttributes())->toBe($before);
    Notification::assertNothingSent();
});

it('allows staff-only internal messages from the inline composer and resets the visibility choice', function () {
    $ticket = makeTicketConversationFixture();
    Auth::setUser(User::findOrFail(2));
    $before = $ticket->getAttributes();

    Livewire::test(CommentsRelationManager::class, ['ownerRecord' => $ticket, 'pageClass' => ViewTicket::class])
        ->set('messageText', 'Private chat investigation')
        ->set('messageIsInternal', true)
        ->call('sendMessage')
        ->assertHasNoErrors()
        ->assertSet('messageText', '')
        ->assertSet('messageIsInternal', false)
        ->assertSee('Private chat investigation')
        ->assertSee('data-chat-internal="true"', escape: false);

    $message = $ticket->comments()->sole();
    expect($message->user_id)->toBe(2);
    expect($message->is_internal)->toBeTrue();
    expect($ticket->fresh()->getAttributes())->toBe($before);
});

it('renders incoming and outgoing messages in chronological order while excluding internal bubbles', function () {
    $ticket = makeTicketConversationFixture();
    foreach ([
        [2, 'Incoming earliest message', false, '2026-12-02 09:01:00'],
        [1, 'Outgoing middle message', false, '2026-12-02 09:02:00'],
        [2, 'Secret internal chat bubble', true, '2026-12-02 09:03:00'],
        [2, 'Incoming latest message', false, '2026-12-02 09:04:00'],
    ] as [$userId, $content, $internal, $at]) {
        DB::table('ticket_comments')->insert([
            'ticket_id' => $ticket->id,
            'user_id' => $userId,
            'content' => $content,
            'is_internal' => $internal,
            'created_at' => $at,
            'updated_at' => $at,
        ]);
    }

    $component = Livewire::test(CommentsRelationManager::class, ['ownerRecord' => $ticket, 'pageClass' => ViewTicket::class])
        ->assertSeeHtmlInOrder(['Incoming earliest message', 'Outgoing middle message', 'Incoming latest message'])
        ->assertDontSee('Secret internal chat bubble');
    $document = new DOMDocument;
    @$document->loadHTML($component->html());
    $xpath = new DOMXPath($document);
    expect($xpath->query('//*[@data-chat-direction="incoming"][contains(., "Incoming earliest message")]')->length)->toBe(1);
    expect($xpath->query('//*[@data-chat-direction="outgoing"][contains(., "Outgoing middle message")]')->length)->toBe(1);
});

it('loads older visible chat messages without letting internal notes displace public history', function () {
    $ticket = makeTicketConversationFixture();
    foreach (range(1, 55) as $number) {
        DB::table('ticket_comments')->insert([
            'ticket_id' => $ticket->id,
            'user_id' => 2,
            'content' => sprintf('Public history %03d', $number),
            'is_internal' => false,
            'created_at' => now()->addSeconds($number),
            'updated_at' => now()->addSeconds($number),
        ]);
    }
    foreach (range(1, 10) as $number) {
        DB::table('ticket_comments')->insert([
            'ticket_id' => $ticket->id,
            'user_id' => 2,
            'content' => sprintf('Hidden history %03d', $number),
            'is_internal' => true,
            'created_at' => now()->addMinutes(2)->addSeconds($number),
            'updated_at' => now()->addMinutes(2)->addSeconds($number),
        ]);
    }

    Livewire::test(CommentsRelationManager::class, ['ownerRecord' => $ticket, 'pageClass' => ViewTicket::class])
        ->assertDontSee('Public history 001')
        ->assertSee('Public history 006')
        ->assertSee('Public history 055')
        ->assertDontSee('Hidden history')
        ->call('loadOlderMessages')
        ->assertSeeHtmlInOrder(['Public history 001', 'Public history 006', 'Public history 055'])
        ->assertDontSee('Hidden history');
});

it('refreshes incoming chat messages without discarding a draft or publishing it', function () {
    $ticket = makeTicketConversationFixture();
    $component = Livewire::test(CommentsRelationManager::class, ['ownerRecord' => $ticket, 'pageClass' => ViewTicket::class])
        ->set('messageText', 'Unsaved draft still being written');

    DB::table('ticket_comments')->insert([
        'ticket_id' => $ticket->id,
        'user_id' => 2,
        'content' => 'New incoming answer during typing',
        'is_internal' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $component->call('refreshConversation')
        ->assertSet('messageText', 'Unsaved draft still being written')
        ->assertSee('New incoming answer during typing');
    expect($ticket->comments()->count())->toBe(1);
    expect($ticket->comments()->where('user_id', 1)->count())->toBe(0);
});

it('keeps invalid chat drafts and exposes composer validation errors without storing a message', function (string $draft, string $message) {
    $ticket = makeTicketConversationFixture();
    Livewire::test(CommentsRelationManager::class, ['ownerRecord' => $ticket, 'pageClass' => ViewTicket::class])
        ->set('messageText', $draft)
        ->call('sendMessage')
        ->assertHasErrors(['messageText'])
        ->assertSee($message);
    expect($ticket->comments()->count())->toBe(0);
})->with([
    'blank' => ['   ', 'Pesan wajib diisi.'],
    'too long' => [str_repeat('x', 10001), 'Pesan maksimal 10.000 karakter.'],
]);

it('denies the inline composer when requester ownership changes while a chat is open', function () {
    $ticket = makeTicketConversationFixture();
    $component = Livewire::test(CommentsRelationManager::class, ['ownerRecord' => $ticket, 'pageClass' => ViewTicket::class])
        ->set('messageText', 'Old requester cannot send this');
    DB::table('tickets')->where('id', $ticket->id)->update(['requester_id' => 3]);

    $component->call('sendMessage')->assertForbidden();
    expect($ticket->comments()->count())->toBe(0);
});

it('denies chat refresh and older-message loading after requester access is revoked', function () {
    $ticket = makeTicketConversationFixture();
    DB::table('ticket_comments')->insert([
        'ticket_id' => $ticket->id,
        'user_id' => 2,
        'content' => 'Private to the current ticket participants',
        'is_internal' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $component = Livewire::test(CommentsRelationManager::class, ['ownerRecord' => $ticket, 'pageClass' => ViewTicket::class])
        ->assertSee('Private to the current ticket participants')
        ->set('messageText', 'Draft should stay unsent');
    $olderMessages = Livewire::test(CommentsRelationManager::class, ['ownerRecord' => $ticket, 'pageClass' => ViewTicket::class]);
    DB::table('tickets')->where('id', $ticket->id)->update(['requester_id' => 3]);

    $component->call('refreshConversation')
        ->assertForbidden();
    $olderMessages->call('loadOlderMessages')->assertForbidden();
    expect($ticket->comments()->count())->toBe(1);
});
