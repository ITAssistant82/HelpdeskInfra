<?php

use App\Console\Commands\NormalizeManualGuideEncoding;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->encodingCommandOriginalBasePath = $this->app->basePath();
    $this->encodingCommandOriginalStoragePath = $this->app->storagePath();
    $this->encodingCommandTestingRoot = storage_path('framework/testing');
    $this->encodingCommandFixtureRoot = $this->encodingCommandTestingRoot.'/guide-encoding-'.bin2hex(random_bytes(8));

    File::ensureDirectoryExists($this->encodingCommandFixtureRoot.'/resources/manual-guides/admin');
    File::ensureDirectoryExists($this->encodingCommandFixtureRoot.'/storage');

    $this->app->setBasePath($this->encodingCommandFixtureRoot);
    $this->app->useStoragePath($this->encodingCommandFixtureRoot.'/storage');

    $this->encodingCommandGuideDirectory = resource_path('manual-guides/admin');
    $this->encodingCommandBackupDirectory = storage_path('app/private/manual-guide-encoding-backups');
    $this->runGuideEncodingCommand = function (array $input = []): CommandTester {
        $command = $this->app->make(NormalizeManualGuideEncoding::class);
        $command->setLaravel($this->app);
        $tester = new CommandTester($command);
        $tester->execute($input);

        return $tester;
    };
});

afterEach(function () {
    $this->app->setBasePath($this->encodingCommandOriginalBasePath);
    $this->app->useStoragePath($this->encodingCommandOriginalStoragePath);

    $testingRoot = realpath($this->encodingCommandTestingRoot);
    $fixtureRoot = realpath($this->encodingCommandFixtureRoot);

    if ($testingRoot && $fixtureRoot && str_starts_with($fixtureRoot, $testingRoot.DIRECTORY_SEPARATOR)) {
        File::deleteDirectory($fixtureRoot);
    }
});

it('reports legacy guide encoding without changing the source or creating a backup in check mode', function () {
    $source = "---\ntitle: Panduan Caf\u{00E9}\nroles: [all]\n---\n\n## Mulai\n\nPilih \u{201C}Setuju\u{201D}.\n";
    $encoded = mb_convert_encoding($source, 'Windows-1252', 'UTF-8');
    $file = $this->encodingCommandGuideDirectory.'/legacy.md';
    File::put($file, $encoded);

    $tester = ($this->runGuideEncodingCommand)(['--check' => true]);

    expect($tester->getStatusCode())->toBe(Command::FAILURE)
        ->and($tester->getDisplay())->toContain('legacy.md')
        ->and(File::get($file))->toBe($encoded);
    $this->assertDirectoryDoesNotExist($this->encodingCommandBackupDirectory);
});

it('repairs legacy guides with an exact original backup and leaves valid UTF-8 guides unchanged', function (string $encoding, string $bom) {
    $source = "---\ntitle: Panduan Caf\u{00E9}\nroles: [it_infra_l2]\n---\n\n## Persetujuan \u{2013} tim IT\n\nPilih **\u{201C}Setuju\u{201D}**.\n";
    $encoded = $bom.mb_convert_encoding($source, $encoding, 'UTF-8');
    $legacyFile = $this->encodingCommandGuideDirectory.'/legacy.md';
    $utf8File = $this->encodingCommandGuideDirectory.'/unicode.md';
    $utf8Source = "---\ntitle: Panduan \u{65E5}\u{672C}\u{8A9E} \u{1F680}\nroles: [all]\n---\n\n## Mulai\n\nCaf\u{00E9} \u{1F680}.\n";
    File::put($legacyFile, $encoded);
    File::put($utf8File, $utf8Source);

    $tester = ($this->runGuideEncodingCommand)();

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and(File::get($legacyFile))->toBe($source)
        ->and(mb_check_encoding(File::get($legacyFile), 'UTF-8'))->toBeTrue()
        ->and(File::get($utf8File))->toBe($utf8Source);

    $backups = File::allFiles($this->encodingCommandBackupDirectory);
    expect($backups)->toHaveCount(1)
        ->and($backups[0]->getFilename())->toBe('legacy.md')
        ->and($backups[0]->getContents())->toBe($encoded);

    $secondRun = ($this->runGuideEncodingCommand)();
    $check = ($this->runGuideEncodingCommand)(['--check' => true]);

    expect($secondRun->getStatusCode())->toBe(Command::SUCCESS)
        ->and($check->getStatusCode())->toBe(Command::SUCCESS)
        ->and(File::allFiles($this->encodingCommandBackupDirectory))->toHaveCount(1)
        ->and(File::get($legacyFile))->toBe($source)
        ->and(File::get($utf8File))->toBe($utf8Source)
        ->and($backups[0]->getContents())->toBe($encoded);
})->with([
    'Windows-1252' => ['Windows-1252', ''],
    'UTF-16 little endian' => ['UTF-16LE', "\xFF\xFE"],
    'UTF-16 big endian' => ['UTF-16BE', "\xFE\xFF"],
    'UTF-32 little endian' => ['UTF-32LE', "\xFF\xFE\x00\x00"],
    'UTF-32 big endian' => ['UTF-32BE', "\x00\x00\xFE\xFF"],
]);

it('accepts valid UTF-8 guides in check mode without creating backups', function () {
    $source = "---\ntitle: Panduan \u{1F680}\nroles: [all]\n---\n\n## Mulai\n\nBuka tiket.\n";
    $file = $this->encodingCommandGuideDirectory.'/unicode.md';
    File::put($file, $source);

    $tester = ($this->runGuideEncodingCommand)(['--check' => true]);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and(File::get($file))->toBe($source);
    $this->assertDirectoryDoesNotExist($this->encodingCommandBackupDirectory);
});
