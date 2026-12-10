<?php

use App\Filament\Pages\ManualGuide;
use App\Models\User;
use App\Support\ManualGuides\ManualGuideRepository;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

uses(TestCase::class);

function manualGuideUser(array $roles = ['user'], bool $active = true): User
{
    $user = new User(['name' => 'Manual guide reader', 'is_active' => $active]);
    $user->id = 42;
    $user->setRelation('roles', new Collection(array_map(
        fn (string $role): Role => new Role(['name' => $role, 'guard_name' => 'web']),
        $roles,
    )));

    return $user;
}

beforeEach(function () {
    $this->manualGuideFixtureRoot = storage_path('framework/testing/manual-guides-'.bin2hex(random_bytes(8)));
    $this->manualGuideDirectory = $this->manualGuideFixtureRoot.'/guides';
    $this->manualGuideImageDirectory = $this->manualGuideFixtureRoot.'/images';

    File::ensureDirectoryExists($this->manualGuideDirectory);
    File::ensureDirectoryExists($this->manualGuideImageDirectory.'/it-team');
    File::ensureDirectoryExists($this->manualGuideImageDirectory.'/requester');

    $this->writeManualGuide = function (string $slug, ?array $roles, int $order, string $body = ''): void {
        $roleLine = $roles === null ? '' : 'roles: '.json_encode($roles)."\n";
        $frontmatter = "---\ntitle: {$slug}\ndescription: Test guide for {$slug}\neyebrow: InfraDesk\nicon: heroicon-o-book-open\norder: {$order}\n{$roleLine}---\n\n";
        File::put($this->manualGuideDirectory.'/'.$slug.'.md', $frontmatter.($body ?: "## Mulai menggunakan\n\n1. Buka **Ticketing**.\n\n**Hasil:** Halaman siap digunakan.\n"));
    };

    ($this->writeManualGuide)('shared', ['all'], 1);
    ($this->writeManualGuide)('requester', ['user'], 2);
    ($this->writeManualGuide)('it-team', ['helpdesk_l1', 'it_infra_l2'], 3);
    ($this->writeManualGuide)('approver', ['approver'], 4);
    ($this->writeManualGuide)('unclassified', null, 5);

    $this->manualGuidePng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=');
    File::put($this->manualGuideImageDirectory.'/it-team/01-screen.png', $this->manualGuidePng);
    File::put($this->manualGuideImageDirectory.'/requester/01-screen.png', $this->manualGuidePng);

    $this->manualGuides = new ManualGuideRepository($this->manualGuideDirectory, $this->manualGuideImageDirectory);
    $this->app->instance(ManualGuideRepository::class, $this->manualGuides);
});

afterEach(function () {
    $testingDirectory = realpath(storage_path('framework/testing'));
    $fixtureDirectory = realpath($this->manualGuideFixtureRoot);

    if ($testingDirectory && $fixtureDirectory && str_starts_with($fixtureDirectory, $testingDirectory.DIRECTORY_SEPARATOR)) {
        File::deleteDirectory($fixtureDirectory);
    }
});

it('only exposes shared and role-specific guides to each active reader', function (array $roles, array $expected) {
    $guides = $this->manualGuides->allFor(manualGuideUser($roles));

    expect(array_column($guides, 'slug'))->toBe($expected);
})->with([
    'requester' => [['user'], ['shared', 'requester']],
    'technician' => [['it_infra_l2'], ['shared', 'it-team']],
    'approver' => [['approver'], ['shared', 'approver']],
    'multiple roles' => [['user', 'approver'], ['shared', 'requester', 'approver']],
]);

it('allows administrative roles to see guides including those without role metadata', function (string $role) {
    expect(array_column($this->manualGuides->allFor(manualGuideUser([$role])), 'slug'))
        ->toBe(['shared', 'requester', 'it-team', 'approver', 'unclassified']);
})->with(['super_admin', 'admin', 'superuser', 'administrator']);

it('denies guests inactive accounts and users without panel access', function () {
    foreach ([null, manualGuideUser(['user'], false), manualGuideUser(['admin'], false), manualGuideUser([]), manualGuideUser(['unrelated_role'])] as $user) {
        expect($this->manualGuides->allFor($user))->toBe([])
            ->and($this->manualGuides->findFor($user, 'shared'))->toBeNull()
            ->and($this->manualGuides->imagePathFor($user, 'requester', '01-screen.png'))->toBeNull();
    }
});

it('does not reveal an inaccessible guide through its slug', function () {
    expect($this->manualGuides->findFor(manualGuideUser(), 'it-team'))->toBeNull()
        ->and($this->manualGuides->findFor(manualGuideUser(), 'unclassified'))->toBeNull()
        ->and($this->manualGuides->findFor(manualGuideUser(['admin']), 'missing'))->toBeNull();
});

it('loads legacy Windows encoded guide metadata and content without breaking guide tabs or role restrictions', function () {
    $source = "---\ntitle: Panduan \u{201C}Caf\u{00E9}\u{201D}\ndescription: Biaya \u{20AC}10\nroles: [it_infra_l2]\norder: 6\n---\n\n## Persetujuan \u{2013} tim IT\n\nPilih **\u{201C}Setuju\u{201D}** untuk caf\u{00E9}.\n";
    $encoded = mb_convert_encoding($source, 'Windows-1252', 'UTF-8');
    File::put($this->manualGuideDirectory.'/legacy-guide.md', $encoded);

    expect(mb_check_encoding($encoded, 'UTF-8'))->toBeFalse();

    $guides = $this->manualGuides->allFor(manualGuideUser(['it_infra_l2']));
    $guide = $guides[array_key_last($guides)];

    expect(array_column($guides, 'slug'))->toBe(['shared', 'it-team', 'legacy-guide'])
        ->and($guide['title'])->toBe('Panduan “Café”')
        ->and($guide['description'])->toBe('Biaya €10')
        ->and($guide['sections'][0]['title'])->toBe('Persetujuan – tim IT')
        ->and($guide['sections'][0]['html'])->toContain('<strong>“Setuju”</strong>', 'café')
        ->and($this->manualGuides->findFor(manualGuideUser(), 'legacy-guide'))->toBeNull()
        ->and(array_column($this->manualGuides->allFor(manualGuideUser()), 'slug'))->toBe(['shared', 'requester']);
});

it('opens the Manual Guide page when another visible guide uses legacy encoding', function () {
    ($this->writeManualGuide)('dasar-penggunaan', ['all'], 0);
    $source = "---\ntitle: Panduan Café\nroles: [it_infra_l2]\norder: 6\n---\n\n## Persetujuan\n\nPilih **“Setuju”**.\n";
    File::put($this->manualGuideDirectory.'/legacy-guide.md', mb_convert_encoding($source, 'Windows-1252', 'UTF-8'));
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(manualGuideUser(['it_infra_l2']));

    Livewire::test(ManualGuide::class)
        ->assertSee('dasar-penggunaan')
        ->assertSee('Panduan Café')
        ->set('guide', 'legacy-guide')
        ->assertSeeHtml('<strong>“Setuju”</strong>');
});

it('preserves UTF-8 multilingual text and emoji with or without a byte order mark', function (string $bom) {
    $source = "---\ntitle: Panduan 日本語 café 🚀\ndescription: العربية ภาษาไทย\nroles: [all]\norder: 6\n---\n\n## Mulai 日本語 🚀\n\nBuka **café العربية ภาษาไทย 🚀**.\n";
    File::put($this->manualGuideDirectory.'/unicode-guide.md', $bom.$source);

    $guide = $this->manualGuides->findFor(manualGuideUser(), 'unicode-guide');

    expect($guide['title'])->toBe('Panduan 日本語 café 🚀')
        ->and($guide['description'])->toBe('العربية ภาษาไทย')
        ->and($guide['sections'][0]['title'])->toBe('Mulai 日本語 🚀')
        ->and($guide['sections'][0]['html'])->toContain('<strong>café العربية ภาษาไทย 🚀</strong>');
})->with([
    'UTF-8' => [''],
    'UTF-8 with BOM' => ["\xEF\xBB\xBF"],
]);

it('reads Unicode guides saved with a UTF-16 or UTF-32 byte order mark', function (string $encoding, string $bom) {
    $source = "---\r\ntitle: Panduan 日本語 🚀\r\ndescription: Café untuk tim IT\r\nroles: [it_infra_l2]\r\norder: 6\r\n---\r\n\r\n## Mulai 日本語\r\n\r\nPilih **Setuju 🚀**.\r\n";
    File::put($this->manualGuideDirectory.'/unicode-guide.md', $bom.mb_convert_encoding($source, $encoding, 'UTF-8'));

    $guides = $this->manualGuides->allFor(manualGuideUser(['it_infra_l2']));
    $guide = $guides[array_key_last($guides)];

    expect(array_column($guides, 'slug'))->toBe(['shared', 'it-team', 'unicode-guide'])
        ->and($guide['title'])->toBe('Panduan 日本語 🚀')
        ->and($guide['description'])->toBe('Café untuk tim IT')
        ->and($guide['sections'][0]['title'])->toBe('Mulai 日本語')
        ->and($guide['sections'][0]['html'])->toContain('<strong>Setuju 🚀</strong>')
        ->and($this->manualGuides->findFor(manualGuideUser(), 'unicode-guide'))->toBeNull();
})->with([
    'UTF-16 little endian' => ['UTF-16LE', "\xFF\xFE"],
    'UTF-16 big endian' => ['UTF-16BE', "\xFE\xFF"],
    'UTF-32 little endian' => ['UTF-32LE', "\xFF\xFE\x00\x00"],
    'UTF-32 big endian' => ['UTF-32BE', "\x00\x00\xFE\xFF"],
]);

it('renders readable sections without executable HTML or unsafe Markdown links', function () {
    ($this->writeManualGuide)('safe-content', ['all'], 6, <<<'MARKDOWN'
An introduction for the reader.

## Open the ticket

1. Click **Ticket**.

<script>alert('unsafe')</script>

[Unsafe](javascript:alert%281%29)

## Open the ticket

The second section has its own anchor.
MARKDOWN);

    $guide = $this->manualGuides->findFor(manualGuideUser(), 'safe-content');

    expect($guide['sections'])->toHaveCount(2)
        ->and($guide['sections'][0]['title'])->toBe('Open the ticket')
        ->and($guide['sections'][0]['id'])->not->toBe($guide['sections'][1]['id'])
        ->and($guide['sections'][0]['html'])->toContain('<strong>Ticket</strong>')
        ->not->toContain('<script', 'href="javascript:');
});

it('routes guide screenshots through the same access-controlled endpoint', function () {
    ($this->writeManualGuide)('requester', ['user'], 2, "## Buka tiket\n\n![Daftar tiket](01-screen.png)\n");

    $guide = $this->manualGuides->findFor(manualGuideUser(), 'requester');

    expect($guide['sections'][0]['html'])->toContain(
        route('manual-guides.image', ['slug' => 'requester', 'filename' => '01-screen.png'], false),
    );
});

it('resolves screenshot paths only for users permitted to read the owning guide', function () {
    $image = $this->manualGuides->imagePathFor(manualGuideUser(['it_infra_l2']), 'it-team', '01-screen.png');

    expect($image)->not->toBeNull()
        ->and(realpath($image))->toBe(realpath($this->manualGuideImageDirectory.'/it-team/01-screen.png'))
        ->and($this->manualGuides->imagePathFor(manualGuideUser(), 'it-team', '01-screen.png'))->toBeNull()
        ->and($this->manualGuides->imagePathFor(manualGuideUser(['admin']), 'it-team', 'missing.png'))->toBeNull();
});

it('rejects traversal and executable screenshot paths even for administrators', function () {
    File::put($this->manualGuideImageDirectory.'/it-team/private.php', '<?php echo "secret";');

    foreach ([
        ['../it-team', '01-screen.png'],
        ['it-team', '../requester/01-screen.png'],
        ['it-team', '..\\requester\\01-screen.png'],
        ['it-team', '%2e%2e%2frequester%2f01-screen.png'],
        ['it-team', 'private.php'],
        ['it-team', '01-screen.png'."\0".'.php'],
    ] as [$slug, $filename]) {
        expect($this->manualGuides->imagePathFor(manualGuideUser(['admin']), $slug, $filename))->toBeNull();
    }
});

it('redirects unauthenticated screenshot requests to the application login', function () {
    $this->get(route('manual-guides.image', ['slug' => 'requester', 'filename' => '01-screen.png']))
        ->assertRedirect('/admin/login');
});

it('serves authorized images privately and denies direct cross-role image requests', function () {
    $url = route('manual-guides.image', ['slug' => 'it-team', 'filename' => '01-screen.png']);

    $response = $this->actingAs(manualGuideUser(['it_infra_l2']))->get($url);

    $response->assertOk()->assertHeader('Content-Type', 'image/png');
    expect($response->headers->get('Cache-Control'))->toContain('private');

    $this->actingAs(manualGuideUser())->get($url)->assertNotFound();
    $this->actingAs(manualGuideUser(['admin'], false))->get($url)->assertNotFound();
});

it('does not allow inactive accounts to access the Manual Guide page', function () {
    $this->actingAs(manualGuideUser());
    expect(ManualGuide::canAccess())->toBeTrue();

    $this->actingAs(manualGuideUser(['admin'], false));
    expect(ManualGuide::canAccess())->toBeFalse();
});

it('rechecks access when the selected guide is changed through page state', function () {
    $this->actingAs(manualGuideUser());

    foreach (['it-team', 'unclassified', 'missing'] as $slug) {
        $page = new ManualGuide;
        $page->guide = $slug;

        expect(fn () => $page->render())->toThrow(NotFoundHttpException::class);
    }
});

it('loads every shipped guide as a complete tab with readable sections', function () {
    $guides = (new ManualGuideRepository)->allFor(manualGuideUser(['admin']));

    expect(array_column($guides, 'slug'))->toBe([
        'dasar-penggunaan',
        'panduan-pengguna',
        'panduan-tim-it',
        'panduan-approver',
        'panduan-administrator',
    ]);

    foreach ($guides as $guide) {
        expect($guide['title'])->not->toBeEmpty()
            ->and($guide['description'])->not->toBeEmpty()
            ->and($guide['roles'])->not->toBeEmpty()
            ->and(count($guide['sections']))->toBeGreaterThanOrEqual(5);

        $anchors = array_column($guide['sections'], 'id');
        expect(count(array_unique($anchors)))->toBe(count($anchors));

        foreach ($guide['sections'] as $section) {
            expect($section['title'])->not->toBeEmpty()
                ->and($section['html'])->toContain('<ol>', '<strong>Hasil:</strong>');
        }
    }
});

it('renders links only to the readers available guide tabs and to form templates', function () {
    $this->app->instance(ManualGuideRepository::class, new ManualGuideRepository);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(manualGuideUser());

    Livewire::test(ManualGuide::class)
        ->assertSeeHtml('aria-label="Pilih panduan"')
        ->assertSeeHtml(ManualGuide::getUrl(['guide' => 'panduan-pengguna']))
        ->assertSee('Dasar Penggunaan')
        ->assertSee('Template Form')
        ->assertDontSeeHtml(ManualGuide::getUrl(['guide' => 'panduan-tim-it']))
        ->assertDontSeeHtml(ManualGuide::getUrl(['guide' => 'panduan-administrator']));
});

it('serves every shipped screenshot only to readers allowed to open its guide', function () {
    $repository = new ManualGuideRepository;
    $guides = $repository->allFor(manualGuideUser(['admin']));

    foreach ($guides as $guide) {
        $slug = $guide['slug'];
        $source = File::get(resource_path('manual-guides/admin/'.$slug.'.md'));
        preg_match_all('/!\[[^\]\r\n]*\]\(([^)\s]+)(?:\s+"[^"]*")?\)/u', $source, $images);
        $this->assertNotEmpty($images[1], 'Screenshot missing from guide '.$slug);

        $readerRole = in_array('all', $guide['roles'], true) ? 'user' : $guide['roles'][0];
        $reader = manualGuideUser([$readerRole]);
        $html = $guide['intro_html'].implode('', array_column($guide['sections'], 'html'));

        foreach ($images[1] as $filename) {
            $path = $repository->imagePathFor($reader, $slug, $filename);
            $this->assertNotNull($path, 'Screenshot missing or inaccessible: '.$slug.'/'.$filename);
            $image = @getimagesize($path);

            $this->assertIsArray($image, 'Screenshot is not a readable raster: '.$slug.'/'.$filename);
            expect($image[0])->toBeGreaterThan(0)
                ->and($image[1])->toBeGreaterThan(0)
                ->and($image['mime'])->toBeIn(['image/png', 'image/jpeg', 'image/gif', 'image/webp'])
                ->and($html)->toContain(route('manual-guides.image', ['slug' => $slug, 'filename' => $filename], false))
                ->and($repository->imagePathFor(null, $slug, $filename))->toBeNull()
                ->and($repository->imagePathFor(manualGuideUser([$readerRole], false), $slug, $filename))->toBeNull();

            if (! in_array('all', $guide['roles'], true)) {
                $otherRole = in_array('user', $guide['roles'], true) ? 'approver' : 'user';

                expect($repository->imagePathFor(manualGuideUser([$otherRole]), $slug, $filename))->toBeNull();
            }
        }
    }
});
