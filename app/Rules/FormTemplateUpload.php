<?php

namespace App\Rules;

use Closure;
use DOMDocument;
use Illuminate\Contracts\Validation\ValidationRule;
use setasign\Fpdi\PdfParser\CrossReference\CrossReferenceException;
use setasign\Fpdi\PdfParser\PdfParser;
use setasign\Fpdi\PdfParser\StreamReader;
use setasign\Fpdi\PdfParser\Type\PdfArray;
use setasign\Fpdi\PdfParser\Type\PdfDictionary;
use setasign\Fpdi\PdfParser\Type\PdfIndirectObject;
use setasign\Fpdi\PdfParser\Type\PdfIndirectObjectReference;
use setasign\Fpdi\PdfParser\Type\PdfName;
use setasign\Fpdi\PdfParser\Type\PdfNumeric;
use setasign\Fpdi\PdfParser\Type\PdfStream;
use setasign\Fpdi\PdfReader\PdfReader;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use ZipArchive;

class FormTemplateUpload implements ValidationRule
{
    public const EXTENSIONS = ['pdf', 'docx', 'xlsx'];

    public const MIME_TYPES = [
        'application/pdf',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];

    public const MAX_SIZE_KB = 12288;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()
            || ! self::isValidDocument($value->getPathname(), $value->getClientOriginalName())) {
            $fail('Gunakan template PDF, DOCX, atau XLSX yang valid, tanpa macro, dengan ukuran maksimal 12 MB.');
        }
    }

    public static function isValidDocument(string $path, string $filename, bool $enforceSize = true): bool
    {
        if (! is_file($path) || ! is_readable($path)
            || preg_match('/(?:^|\.)(?:php\d*|phtml|phar|shtml|htaccess|exe|dll|com|scr|bat|cmd|ps1|vbs|js|jar|lnk)(?:\.|$)/i', $filename)) {
            return false;
        }

        $size = filesize($path);

        if ($size === false || $size === 0 || ($enforceSize && $size > self::MAX_SIZE_KB * 1024)) {
            return false;
        }

        try {
            return match (strtolower(pathinfo($filename, PATHINFO_EXTENSION))) {
                'pdf' => self::isPdf($path),
                'docx' => self::isOfficeDocument($path, 'word/document.xml', 'document', [
                    'http://schemas.openxmlformats.org/wordprocessingml/2006/main',
                    'http://purl.oclc.org/ooxml/wordprocessingml/main',
                ], 'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml'),
                'xlsx' => self::isOfficeDocument($path, 'xl/workbook.xml', 'workbook', [
                    'http://schemas.openxmlformats.org/spreadsheetml/2006/main',
                    'http://purl.oclc.org/ooxml/spreadsheetml/main',
                ], 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml'),
                default => false,
            };
        } catch (\Throwable) {
            return false;
        }
    }

    private static function isPdf(string $path): bool
    {
        if ((new \finfo(FILEINFO_MIME_TYPE))->file($path) !== 'application/pdf') {
            return false;
        }

        $source = file_get_contents($path);

        if ($source === false || preg_match('/\A%PDF-(?:1\.[0-7]|2\.0)(?:\r\n|\r|\n)/', $source) !== 1
            || preg_match('/startxref\s+(\d+)\s+%%EOF\s*\z/s', $source, $end) !== 1) {
            return false;
        }

        $parser = new PdfParser(StreamReader::createByFile($path));

        try {
            return (new PdfReader($parser))->getPageCount() > 0;
        } catch (CrossReferenceException $exception) {
            if ($exception->getCode() !== CrossReferenceException::COMPRESSED_XREF) {
                return false;
            }

            // FPDI cannot resolve compressed xrefs. Still require a real, positive
            // page-tree root, including ordinary Flate-compressed Office objects.
            return self::compressedPdfHasPages($parser, $source, (int) $end[1]);
        } finally {
            $parser->cleanUp();
        }
    }

    private static function compressedPdfHasPages(PdfParser $parser, string $source, int $offset): bool
    {
        if ($offset < 0 || $offset >= strlen($source)) {
            return false;
        }

        $xref = self::pdfObjectAt($parser, $offset)->value;

        if (! $xref instanceof PdfStream || PdfDictionary::get($xref->value, 'Type')->value !== 'XRef'
            || ! ($root = PdfDictionary::get($xref->value, 'Root')) instanceof PdfIndirectObjectReference
            || ($data = self::decodedPdfStream($xref)) === null || $data === '') {
            return false;
        }

        $objects = [];
        preg_match_all('/(?:\A|[\r\n])[\t ]*(\d+)[\t ]+\d+[\t ]+obj\b/', $source, $markers, PREG_OFFSET_CAPTURE);

        if (count($markers[1]) > 10000) {
            return false;
        }

        foreach ($markers[1] as [$number, $position]) {
            try {
                $value = self::pdfObjectAt($parser, $position)->value;
                $objects[(int) $number] = $value;

                if (! $value instanceof PdfStream || PdfDictionary::get($value->value, 'Type')->value !== 'ObjStm') {
                    continue;
                }

                $count = PdfDictionary::get($value->value, 'N');
                $first = PdfDictionary::get($value->value, 'First');
                $decoded = self::decodedPdfStream($value);

                if (! $count instanceof PdfNumeric || ! $first instanceof PdfNumeric || $decoded === null
                    || $count->value < 1 || $count->value > 4096 || $first->value < 1 || $first->value > strlen($decoded)) {
                    return false;
                }

                $pairs = preg_split('/\s+/', trim(substr($decoded, 0, $first->value)));

                if (count($pairs) !== 2 * $count->value || preg_grep('/\D/', $pairs)) {
                    return false;
                }

                $streamParser = new PdfParser(StreamReader::createByString($decoded));

                for ($index = 0; $index < count($pairs); $index += 2) {
                    $streamParser->getStreamReader()->reset($first->value + (int) $pairs[$index + 1]);
                    $streamParser->getTokenizer()->clearStack();
                    $objects[(int) $pairs[$index]] = $streamParser->readValue();
                }
            } catch (\Throwable) {
                // A text or image stream can contain an object-looking byte sequence.
                continue;
            }
        }

        $catalog = $objects[$root->value] ?? null;

        if (! $catalog instanceof PdfDictionary || PdfDictionary::get($catalog, 'Type')->value !== 'Catalog'
            || ! ($pagesReference = PdfDictionary::get($catalog, 'Pages')) instanceof PdfIndirectObjectReference) {
            return false;
        }

        $pages = $objects[$pagesReference->value] ?? null;

        if (! $pages instanceof PdfDictionary || PdfDictionary::get($pages, 'Type')->value !== 'Pages') {
            return false;
        }

        $count = PdfDictionary::get($pages, 'Count');
        $kids = PdfDictionary::get($pages, 'Kids');

        return $count instanceof PdfNumeric && $count->value > 0 && $kids instanceof PdfArray && $kids->value !== [];
    }

    private static function pdfObjectAt(PdfParser $parser, int $offset): PdfIndirectObject
    {
        $parser->getStreamReader()->reset($offset);
        $parser->getTokenizer()->clearStack();

        return PdfIndirectObject::ensure($parser->readValue(null, PdfIndirectObject::class));
    }

    private static function decodedPdfStream(PdfStream $stream): ?string
    {
        $data = $stream->getStream();

        if (! is_string($data) || strlen($data) > 64 * 1024 * 1024) {
            return null;
        }

        foreach ($stream->getFilters() as $filter) {
            if (! $filter instanceof PdfName || ! in_array($filter->value, ['FlateDecode', 'Fl'], true)) {
                return null;
            }

            $data = @gzuncompress($data, 64 * 1024 * 1024);

            if ($data === false) {
                return null;
            }
        }

        return $data;
    }

    private static function isOfficeDocument(string $path, string $mainPart, string $rootName, array $namespaces, string $mainContentType): bool
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }

        try {
            // Inspect the package without extracting it or loading large embedded files.
            if ($zip->numFiles > 4096) {
                return false;
            }

            $totalSize = 0;
            $parts = [];

            for ($index = 0; $index < $zip->numFiles; $index++) {
                $part = $zip->statIndex($index);

                if ($part === false) {
                    return false;
                }

                $name = $part['name'];
                $normalized = strtolower($name);
                $totalSize += $part['size'];

                if ($totalSize > 64 * 1024 * 1024 || isset($parts[$normalized])
                    || str_contains($name, '\\') || str_starts_with($name, '/')
                    || preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $name)
                    || preg_match('~(?:^|/)(?:activex|embeddings|macrosheets|dialogsheets|customui)(?:/|$)|vba(?:project|data)|\.(?:exe|dll|com|scr|bat|cmd|ps1|vbs|js|jar|lnk|php\d*|phtml|phar)(?:\.|$)~i', $name)
                    || (str_ends_with($normalized, '.bin') && ! preg_match('~\A(?:word|xl)/printersettings/printersettings\d+\.bin\z~', $normalized))) {
                    return false;
                }

                $parts[$normalized] = true;

                if (str_ends_with($normalized, '.rels')) {
                    $relations = self::readXmlPart($zip, $name);

                    if ($relations === null) {
                        return false;
                    }

                    foreach ($relations->getElementsByTagNameNS('*', 'Relationship') as $relation) {
                        if (preg_match('~/(?:attachedTemplate|vbaProject|oleObject|control|package)\z~i', $relation->getAttribute('Type'))) {
                            return false;
                        }
                    }
                }
            }

            $contentTypes = self::readXmlPart($zip, '[Content_Types].xml');
            $relationships = self::readXmlPart($zip, '_rels/.rels');
            $document = self::readXmlPart($zip, $mainPart);

            if ($contentTypes === null || $relationships === null || $document === null
                || $contentTypes->documentElement?->localName !== 'Types'
                || $contentTypes->documentElement?->namespaceURI !== 'http://schemas.openxmlformats.org/package/2006/content-types'
                || $document->documentElement?->localName !== $rootName
                || ! in_array($document->documentElement?->namespaceURI, $namespaces, true)) {
                return false;
            }

            $hasMainContentType = false;

            foreach ($contentTypes->documentElement->childNodes as $type) {
                if (! $type instanceof \DOMElement) {
                    continue;
                }

                if (preg_match('/macroEnabled|vbaProject|activeX|oleObject|macrosheet|dialogsheet/i', $type->getAttribute('ContentType'))) {
                    return false;
                }

                if ($type->localName === 'Override' && $type->getAttribute('PartName') === '/'.$mainPart
                    && $type->getAttribute('ContentType') === $mainContentType) {
                    $hasMainContentType = true;
                }
            }

            if (! $hasMainContentType) {
                return false;
            }

            foreach ($relationships->getElementsByTagNameNS('*', 'Relationship') as $relationship) {
                if (str_ends_with($relationship->getAttribute('Type'), '/officeDocument')
                    && $relationship->getAttribute('TargetMode') !== 'External'
                    && ltrim($relationship->getAttribute('Target'), '/') === $mainPart) {
                    return true;
                }
            }

            return false;
        } finally {
            $zip->close();
        }
    }

    private static function readXmlPart(ZipArchive $zip, string $name): ?DOMDocument
    {
        $stat = $zip->statName($name);

        if ($stat === false || $stat['size'] > 8 * 1024 * 1024) {
            return null;
        }

        $source = $zip->getFromName($name);

        if ($source === false || preg_match('/<!DOCTYPE|<!ENTITY/i', $source)) {
            return null;
        }

        $previousErrors = libxml_use_internal_errors(true);

        try {
            $document = new DOMDocument;

            return $document->loadXML($source, LIBXML_NONET | LIBXML_COMPACT) ? $document : null;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);
        }
    }
}
