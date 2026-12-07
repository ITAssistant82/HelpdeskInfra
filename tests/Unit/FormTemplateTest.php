<?php

use App\Filament\Resources\GuideResource;
use App\Models\Guide;
use App\Models\User;
use App\Support\FormTemplates\FormTemplateData;
use App\Support\FormTemplates\FormTemplateFiles;
use Filament\Forms\Components\FileUpload;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\FileUploadController;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpWord\IOFactory as WordIOFactory;
use PhpOffice\PhpWord\PhpWord;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

uses(TestCase::class);

function formTemplateReader(array $roles = ['user'], bool $active = true): User
{
    $user = new User(['name' => 'Template reader', 'is_active' => $active]);
    $user->id = 42;
    $user->setRelation('roles', new Collection(array_map(
        fn (string $role): Role => new Role(['name' => $role, 'guard_name' => 'web']),
        $roles,
    )));

    return $user;
}

function formTemplateDocument(string $extension): string
{
    if ($extension === 'pdf') {
        $pdf = new FPDF;
        $pdf->AddPage();
        $pdf->SetFont('Arial', '', 12);
        $pdf->Cell(0, 10, 'Form permintaan layanan');

        return $pdf->Output('S');
    }

    $path = tempnam(sys_get_temp_dir(), 'form-template-');

    try {
        if ($extension === 'docx') {
            $word = new PhpWord;
            $word->addSection()->addText('Form permintaan layanan');
            WordIOFactory::createWriter($word, 'Word2007')->save($path);
        } else {
            $spreadsheet = new Spreadsheet;
            $spreadsheet->getActiveSheet()->setCellValue('A1', 'Form permintaan layanan');
            (new Xlsx($spreadsheet))->save($path);
        }

        return file_get_contents($path);
    } finally {
        @unlink($path);
    }
}

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');

    $this->templatePdf = formTemplateDocument('pdf');
    Storage::disk('local')->put('form-templates/application.pdf', $this->templatePdf);

    $this->formTemplate = new Guide([
        'title' => 'Form Pengajuan',
        'content' => 'Isi formulir sesuai kebutuhan layanan.',
        'is_active' => true,
        'attachments' => [
            ['path' => 'form-templates/application.pdf', 'name' => 'Form Pengajuan.pdf', 'disk' => 'local'],
        ],
    ]);
    $this->formTemplate->id = 10;
    $this->formTemplateFiles = new FormTemplateFiles;
    $this->app->instance(FormTemplateFiles::class, $this->formTemplateFiles);
    Route::bind('guide', fn (string $id): Guide => $id === '10' ? $this->formTemplate : abort(404));
});

it('applies template visibility to active users while preserving staff access to inactive records', function () {
    expect($this->formTemplateFiles->canView(formTemplateReader(), $this->formTemplate))->toBeTrue();

    $this->formTemplate->is_active = false;

    expect($this->formTemplateFiles->canView(formTemplateReader(), $this->formTemplate))->toBeFalse()
        ->and($this->formTemplateFiles->canView(formTemplateReader(['admin']), $this->formTemplate))->toBeTrue()
        ->and($this->formTemplateFiles->canView(formTemplateReader(['approver']), $this->formTemplate))->toBeTrue()
        ->and($this->formTemplateFiles->canView(formTemplateReader(['admin'], false), $this->formTemplate))->toBeFalse()
        ->and($this->formTemplateFiles->canView(formTemplateReader(['unknown_role']), $this->formTemplate))->toBeFalse()
        ->and($this->formTemplateFiles->canView(null, $this->formTemplate))->toBeFalse();
});

it('resolves real PDF Word Excel and legacy image attachments without changing stored records', function () {
    Storage::disk('local')->put('form-templates/application.docx', formTemplateDocument('docx'));
    Storage::disk('local')->put('form-templates/application.xlsx', formTemplateDocument('xlsx'));
    $legacyPhoto = UploadedFile::fake()->image('legacy.png');
    Storage::disk('public')->put('guides/legacy.png', file_get_contents($legacyPhoto->getPathname()));
    $this->formTemplate->attachments = [
        ['path' => 'form-templates/application.pdf', 'name' => 'Form Pengajuan.pdf', 'disk' => 'local'],
        ['path' => 'form-templates/application.docx', 'name' => 'Form Pengajuan.docx', 'disk' => 'local'],
        ['path' => 'form-templates/application.xlsx', 'name' => 'Form Pengajuan.xlsx', 'disk' => 'local'],
        'guides/legacy.png',
    ];
    $stored = $this->formTemplate->attachments;
    $reader = formTemplateReader();
    $files = $this->formTemplateFiles->filesFor($reader, $this->formTemplate);

    expect(array_column($files, 'index'))->toBe([0, 1, 2, 3]);

    foreach (['pdf', 'docx', 'xlsx', 'png'] as $index => $extension) {
        $file = $this->formTemplateFiles->fileFor($reader, $this->formTemplate, $index);

        expect($file)->not->toBeNull()
            ->and($file['extension'])->toBe($extension)
            ->and($file['size'])->toBeGreaterThan(0)
            ->and($file['url'])->toContain('/form-templates/10/files/'.$index)
            ->and(is_file($file['absolute_path']))->toBeTrue();
    }

    expect($this->formTemplate->attachments)->toBe($stored);
});

it('keeps attachment indices stable when missing or unsafe entries are skipped', function () {
    Storage::disk('local')->put('private.pdf', $this->templatePdf);
    $this->formTemplate->attachments = [
        ['path' => 'form-templates/../private.pdf', 'disk' => 'local'],
        ['path' => 'form-templates/application.pdf', 'name' => 'Form Pengajuan.pdf', 'disk' => 'local'],
        ['path' => 'form-templates/missing.pdf', 'disk' => 'local'],
        ['path' => 'form-templates/application.pdf', 'disk' => 'public'],
        ['path' => 'https://example.test/form.pdf', 'disk' => 'local'],
    ];
    $reader = formTemplateReader();

    expect(array_column($this->formTemplateFiles->filesFor($reader, $this->formTemplate), 'index'))->toBe([1])
        ->and($this->formTemplateFiles->fileFor($reader, $this->formTemplate, 0))->toBeNull()
        ->and($this->formTemplateFiles->fileFor($reader, $this->formTemplate, 1)['filename'])->toBe('Form Pengajuan.pdf')
        ->and($this->formTemplateFiles->fileFor($reader, $this->formTemplate, -1))->toBeNull()
        ->and($this->formTemplateFiles->fileFor($reader, $this->formTemplate, 99))->toBeNull();
});

it('rejects stored files whose contents do not match the permitted document type', function () {
    Storage::disk('local')->put('form-templates/disguised.pdf', '<?php echo "not a PDF";');
    $this->formTemplate->attachments = [
        ['path' => 'form-templates/disguised.pdf', 'name' => 'Form.pdf', 'disk' => 'local'],
    ];

    expect($this->formTemplateFiles->fileFor(formTemplateReader(), $this->formTemplate, 0))->toBeNull();
});

it('requires login before downloading a registered template file', function () {
    $this->get(route('form-templates.download', ['guide' => 10, 'index' => 0]))
        ->assertRedirect('/admin/login');
});

it('downloads authorized files as private attachments with the original document name', function () {
    $response = $this->actingAs(formTemplateReader())
        ->get(route('form-templates.download', ['guide' => 10, 'index' => 0]));

    $response->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    expect($response->headers->get('Content-Disposition'))->toStartWith('attachment;')
        ->toContain('Form Pengajuan.pdf')
        ->and($response->headers->get('Cache-Control'))->toContain('private');
});

it('denies direct downloads for inactive users hidden templates and nonexistent attachment slots', function () {
    $url = route('form-templates.download', ['guide' => 10, 'index' => 0]);

    $this->actingAs(formTemplateReader(['admin'], false))->get($url)->assertNotFound();
    $this->actingAs(formTemplateReader(['unknown_role']))->get($url)->assertNotFound();

    $this->formTemplate->is_active = false;
    $this->actingAs(formTemplateReader())->get($url)->assertNotFound();
    $this->actingAs(formTemplateReader(['admin']))->get($url)->assertOk();
    $this->get(route('form-templates.download', ['guide' => 10, 'index' => 99]))->assertNotFound();
    $this->get('/form-templates/10/files/not-an-index')->assertNotFound();
});

it('roundtrips original document names and legacy attachments without adding virtual database fields', function () {
    $stored = [
        'title' => 'Form Pengajuan',
        'content' => 'Petunjuk formulir.',
        'attachments' => [
            ['path' => 'form-templates/random-id.docx', 'name' => 'Form Pengajuan.docx', 'disk' => 'local'],
            'guides/legacy.png',
        ],
    ];
    $form = FormTemplateData::forForm($stored);

    expect($form['attachments'])->toBe(['form-templates/random-id.docx', 'guides/legacy.png'])
        ->and($form['attachment_names']['form-templates/random-id.docx'])->toBe('Form Pengajuan.docx');

    $form['content'] = null;
    $saved = FormTemplateData::forStorage($form);

    expect($saved)->not->toHaveKey('attachment_names')
        ->and($saved['title'])->toBe('Form Pengajuan')
        ->and($saved['content'])->toBe('')
        ->and($saved['attachments'][0])->toMatchArray([
            'path' => 'form-templates/random-id.docx',
            'name' => 'Form Pengajuan.docx',
            'disk' => 'local',
        ])
        ->and($saved['attachments'][1])->toMatchArray([
            'path' => 'guides/legacy.png',
            'disk' => 'public',
        ]);
});

it('hydrates the real resource form without dropping public legacy files or original private names', function () {
    $legacyPhoto = UploadedFile::fake()->image('legacy.png');
    Storage::disk('public')->put('guides/legacy.png', file_get_contents($legacyPhoto->getPathname()));
    $this->formTemplate->attachments = [
        ['path' => 'form-templates/application.pdf', 'name' => 'Form Pengajuan.pdf', 'disk' => 'local'],
        'guides/legacy.png',
    ];
    $this->formTemplate->syncOriginal();
    $this->actingAs(formTemplateReader(['admin']));
    $livewire = new class extends Component implements HasSchemas
    {
        use InteractsWithSchemas;

        public array $data = [];
    };
    $form = GuideResource::form(Schema::make($livewire)->model($this->formTemplate)->statePath('data')->operation('edit'));
    $form->fill(FormTemplateData::forForm($this->formTemplate->attributesToArray()));
    $upload = $form->getComponentByStatePath('attachments');

    expect($upload)->toBeInstanceOf(FileUpload::class)
        ->and(array_values($upload->getRawState()))->toBe(['form-templates/application.pdf', 'guides/legacy.png']);

    $uploadedFiles = array_values($upload->getUploadedFiles());
    expect(array_column($uploadedFiles, 'name'))->toBe(['Form Pengajuan.pdf', 'legacy.png'])
        ->and($uploadedFiles[1]['url'])->toContain('/form-templates/10/files/1');

    $state = $form->getState();
    expect($state['attachments'])->toBe(['form-templates/application.pdf', 'guides/legacy.png'])
        ->and($state['attachment_names']['form-templates/application.pdf'])->toBe('Form Pengajuan.pdf');
});

it('rejects submitted file paths belonging to another record in the real resource upload field', function () {
    $this->formTemplate->syncOriginal();
    $livewire = new class extends Component implements HasSchemas
    {
        use InteractsWithSchemas;

        public array $data = [];
    };
    $form = GuideResource::form(Schema::make($livewire)->model($this->formTemplate)->statePath('data')->operation('edit'));
    $form->fill(FormTemplateData::forForm($this->formTemplate->attributesToArray()));
    $upload = $form->getComponentByStatePath('attachments');

    expect($upload->isFilePathAuthorized('form-templates/application.pdf'))->toBeTrue()
        ->and($upload->isFilePathAuthorized('form-templates/another-record.pdf'))->toBeFalse()
        ->and(Validator::make(['attachments' => ['form-templates/another-record.pdf']], ['attachments' => $upload->getValidationRules()])->fails())->toBeTrue();

    Storage::fake('tmp-for-tests');
    $paths = app(FileUploadController::class)->validateAndStore([
        UploadedFile::fake()->createWithContent('New Form.pdf', $this->templatePdf),
    ], 'tmp-for-tests');
    $temporaryFile = TemporaryUploadedFile::createFromLivewire(TemporaryUploadedFile::extractPathFromSignedPath($paths[0]));

    expect(Validator::make(['attachments' => [$temporaryFile]], ['attachments' => $upload->getValidationRules()])->passes())->toBeTrue();
});
