<?php

use App\Rules\FormTemplateUpload;
use App\Rules\SafeUpload;
use Filament\Forms\Components\FileUpload;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\FileUploadController;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpWord\IOFactory as WordIOFactory;
use PhpOffice\PhpWord\PhpWord;
use Tests\TestCase;

uses(TestCase::class);

function templateUploadDocument(string $extension, ?string $name = null): UploadedFile
{
    if ($extension === 'pdf') {
        $pdf = new FPDF;
        $pdf->AddPage();
        $pdf->SetFont('Arial', '', 12);
        $pdf->Cell(0, 10, 'Form permintaan layanan');

        return UploadedFile::fake()->createWithContent($name ?? 'Form.pdf', $pdf->Output('S'));
    }

    $path = tempnam(sys_get_temp_dir(), 'template-upload-');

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

        return UploadedFile::fake()->createWithContent($name ?? 'Form.'.$extension, file_get_contents($path));
    } finally {
        @unlink($path);
    }
}

function templateUploadCompressedPdf(): UploadedFile
{
    $source = "%PDF-1.5\n%\xE2\xE3\xCF\xD3\n";
    $offsets = [];
    $addObject = function (int $number, string $body) use (&$source, &$offsets): void {
        $offsets[$number] = strlen($source);
        $source .= $number." 0 obj\n".$body."\nendobj\n";
    };

    $addObject(3, '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 300 300] /Contents 4 0 R >>');
    $addObject(4, "<< /Length 0 >>\nstream\n\nendstream");
    $catalog = "<< /Type /Catalog /Pages 2 0 R >>\n";
    $pages = "<< /Type /Pages /Kids [3 0 R] /Count 1 >>\n";
    $objectHeader = '1 0 2 '.strlen($catalog).' ';
    $objectStream = gzcompress($objectHeader.$catalog.$pages);
    $addObject(5, '<< /Type /ObjStm /N 2 /First '.strlen($objectHeader).' /Length '.strlen($objectStream)." /Filter /FlateDecode >>\nstream\n".$objectStream."\nendstream");

    $offsets[6] = strlen($source);
    $crossReferences = pack('CNn', 0, 0, 65535)
        .pack('CNn', 2, 5, 0)
        .pack('CNn', 2, 5, 1)
        .pack('CNn', 1, $offsets[3], 0)
        .pack('CNn', 1, $offsets[4], 0)
        .pack('CNn', 1, $offsets[5], 0)
        .pack('CNn', 1, $offsets[6], 0);
    $xrefStream = gzcompress($crossReferences);
    $addObject(6, '<< /Type /XRef /Size 7 /Root 1 0 R /W [1 4 2] /Index [0 7] /Length '.strlen($xrefStream)." /Filter /FlateDecode >>\nstream\n".$xrefStream."\nendstream");
    $source .= "startxref\n".$offsets[6]."\n%%EOF\n";

    return UploadedFile::fake()->createWithContent('Form-modern.pdf', $source);
}

it('accepts genuine PDF DOCX and XLSX only in the template upload context', function (string $extension) {
    $file = templateUploadDocument($extension);

    expect(Validator::make(['file' => $file], ['file' => [new FormTemplateUpload]])->passes())->toBeTrue()
        ->and(Validator::make(['file' => $file], ['file' => [new SafeUpload(allowFormTemplates: true)]])->passes())->toBeTrue()
        ->and(Validator::make(['file' => $file], ['file' => config('livewire.temporary_file_upload.rules')])->passes())->toBeTrue()
        ->and(Validator::make(['file' => $file], ['file' => [new SafeUpload]])->fails())->toBeTrue();
})->with(['pdf', 'docx', 'xlsx']);

it('rejects scripts disguised as templates and dangerous double extensions', function () {
    foreach (['Form.pdf', 'Form.docx', 'Form.xlsx'] as $name) {
        $file = UploadedFile::fake()->createWithContent($name, '<?php echo "not a document"; ?>');
        expect(Validator::make(['file' => $file], ['file' => [new FormTemplateUpload]])->fails())->toBeTrue();
    }

    foreach (['Form.php.pdf', 'Form.phtml.docx', 'Form.phar.xlsx'] as $name) {
        $extension = pathinfo($name, PATHINFO_EXTENSION);
        $file = templateUploadDocument($extension, $name);
        expect(Validator::make(['file' => $file], ['file' => [new FormTemplateUpload]])->fails())->toBeTrue();
    }
});

it('rejects macro-enabled extensions and VBA parts hidden inside ordinary Office extensions', function (string $extension, string $macroExtension, string $macroPart) {
    $renamed = templateUploadDocument($extension, 'Form.'.$macroExtension);
    expect(Validator::make(['file' => $renamed], ['file' => [new FormTemplateUpload]])->fails())->toBeTrue();

    $file = templateUploadDocument($extension);
    $path = tempnam(sys_get_temp_dir(), 'template-macro-');

    try {
        file_put_contents($path, file_get_contents($file->getPathname()));
        $archive = new ZipArchive;
        expect($archive->open($path))->toBeTrue();
        $archive->addFromString($macroPart, 'synthetic VBA payload');
        $archive->close();
        $modified = UploadedFile::fake()->createWithContent('Form.'.$extension, file_get_contents($path));

        expect(Validator::make(['file' => $modified], ['file' => [new FormTemplateUpload]])->fails())->toBeTrue();
    } finally {
        @unlink($path);
    }
})->with([
    ['docx', 'docm', 'word/vbaProject.bin'],
    ['xlsx', 'xlsm', 'xl/vbaProject.bin'],
]);

it('preserves normal photo uploads while excluding images from new document templates', function () {
    $photo = UploadedFile::fake()->image('photo.png');

    expect(Validator::make(['file' => $photo], ['file' => [new SafeUpload]])->passes())->toBeTrue()
        ->and(Validator::make(['file' => $photo], ['file' => [new FormTemplateUpload]])->fails())->toBeTrue()
        ->and(FileUpload::make('attachment')->getAcceptedFileTypes())->toBe(SafeUpload::IMAGE_MIME_TYPES);
});

it('rejects a PDF cross-reference stub that has no catalog or pages', function () {
    $header = "%PDF-1.7\n";
    $source = $header."1 0 obj\n<< /Type /XRef /Root 2 0 R /W [1 2 1] /Size 3 /Length 0 >>\nstream\n\nendstream\nendobj\nstartxref\n".strlen($header)."\n%%EOF\n";
    $file = UploadedFile::fake()->createWithContent('Form-incomplete.pdf', $source);

    expect(Validator::make(['file' => $file], ['file' => [new FormTemplateUpload]])->fails())->toBeTrue();
});

it('accepts an ordinary modern PDF with compressed catalog pages and cross-reference objects', function () {
    $file = templateUploadCompressedPdf();

    expect(Validator::make(['file' => $file], ['file' => [new FormTemplateUpload]])->passes())->toBeTrue();
});

it('accepts documents in the dedicated template field while keeping unrelated attachment fields photo-only', function () {
    Storage::fake('tmp-for-tests');
    $livewire = new class extends Component implements HasSchemas
    {
        use InteractsWithSchemas;
    };
    $schema = Schema::make($livewire);
    $templateField = FileUpload::make('attachments')
        ->directory('form-templates')
        ->acceptedFileTypes(FormTemplateUpload::MIME_TYPES)
        ->multiple()
        ->container($schema);
    $ticketField = FileUpload::make('attachments')->directory('ticket-attachments')->multiple()->container($schema);

    foreach (['pdf', 'docx', 'xlsx'] as $extension) {
        $paths = app(FileUploadController::class)->validateAndStore([templateUploadDocument($extension)], 'tmp-for-tests');
        $file = TemporaryUploadedFile::createFromLivewire(TemporaryUploadedFile::extractPathFromSignedPath($paths[0]));

        expect(Validator::make(['attachments' => [$file]], ['attachments' => $templateField->getValidationRules()])->passes())->toBeTrue()
            ->and(Validator::make(['attachments' => [$file]], ['attachments' => $ticketField->getValidationRules()])->fails())->toBeTrue();
    }
});
