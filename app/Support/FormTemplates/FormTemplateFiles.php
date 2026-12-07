<?php

namespace App\Support\FormTemplates;

use App\Models\Guide;
use App\Models\User;
use App\Rules\FormTemplateUpload;
use Filament\Panel;
use Illuminate\Support\Facades\Storage;
use Throwable;

class FormTemplateFiles
{
    private const DOCUMENT_EXTENSIONS = ['pdf', 'docx', 'xlsx'];

    private const LEGACY_IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png'];

    private const MIME_TYPES = [
        'pdf' => 'application/pdf',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
    ];

    public function canView(?User $user, Guide $guide): bool
    {
        return $user !== null
            && $user->is_active
            && $user->canAccessPanel(Panel::make()->id('admin'))
            && ($user->isStaff() || $user->hasRole('user'))
            && ($user->isStaff() || $guide->is_active);
    }

    /**
     * Build inexpensive display metadata. Validate document contents only when downloaded.
     */
    public function filesFor(?User $user, Guide $guide): array
    {
        if (! $this->canView($user, $guide)) {
            return [];
        }

        $files = [];

        foreach ($this->attachments($guide) as $index => $attachment) {
            $file = $this->resolve($guide, $attachment, $index);

            if ($file !== null) {
                $files[] = $file;
            }
        }

        return $files;
    }

    /**
     * The index always addresses the original attachment slot, including skipped files.
     */
    public function fileFor(?User $user, Guide $guide, int $index): ?array
    {
        if ($index < 0 || ! $this->canView($user, $guide)) {
            return null;
        }

        $attachments = $this->attachments($guide);

        if (! array_key_exists($index, $attachments)) {
            return null;
        }

        $file = $this->resolve($guide, $attachments[$index], $index);

        if ($file === null || ! $this->hasSafeContents($file)) {
            return null;
        }

        return $file;
    }

    private function attachments(Guide $guide): array
    {
        return is_array($guide->attachments) ? array_values($guide->attachments) : [];
    }

    private function resolve(Guide $guide, mixed $attachment, int $index): ?array
    {
        $path = is_string($attachment) ? $attachment : (is_array($attachment) ? ($attachment['path'] ?? null) : null);

        if (! is_string($path) || ! $this->isSafePath($path)) {
            return null;
        }

        $expectedDisk = str_starts_with($path, 'form-templates/') ? 'local' : 'public';
        $disk = is_array($attachment) ? ($attachment['disk'] ?? $expectedDisk) : $expectedDisk;

        if ($disk !== $expectedDisk) {
            return null;
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $extensions = $disk === 'local' ? self::DOCUMENT_EXTENSIONS : [...self::DOCUMENT_EXTENSIONS, ...self::LEGACY_IMAGE_EXTENSIONS];

        if (! in_array($extension, $extensions, true) || $this->hasExecutableSuffix(basename($path))) {
            return null;
        }

        try {
            $storage = Storage::disk($disk);
            $root = realpath($storage->path(''));
            $absolutePath = realpath($storage->path($path));
        } catch (Throwable) {
            return null;
        }

        if ($root === false || $absolutePath === false || ! is_file($absolutePath) || ! is_readable($absolutePath)) {
            return null;
        }

        $directory = $disk === 'local' ? 'form-templates' : 'guides';
        $prefix = rtrim(str_replace('\\', '/', $root), '/').'/'.$directory.'/';
        $normalized = str_replace('\\', '/', $absolutePath);

        if (PHP_OS_FAMILY === 'Windows') {
            $prefix = strtolower($prefix);
            $normalized = strtolower($normalized);
        }

        // Do not follow a registered symlink into any other storage directory.
        if (! str_starts_with($normalized, $prefix)) {
            return null;
        }

        $size = filesize($absolutePath);

        if ($size === false) {
            return null;
        }

        $names = $guide->getAttribute('attachment_names');
        $name = is_array($attachment) ? ($attachment['name'] ?? null) : null;
        $name ??= is_array($names) ? ($names[$path] ?? null) : null;
        $filename = $this->filename(is_string($name) ? $name : basename($path), $extension, basename($path));

        return [
            'index' => $index,
            'title' => pathinfo($filename, PATHINFO_FILENAME),
            'filename' => $filename,
            'extension' => $extension,
            'size' => $size,
            'size_label' => $this->formatSize($size),
            'url' => $guide->getRouteKey() !== null
                ? route('form-templates.download', ['guide' => $guide, 'index' => $index])
                : null,
            'disk' => $disk,
            'path' => $path,
            'absolute_path' => $absolutePath,
            'mime_type' => self::MIME_TYPES[$extension],
        ];
    }

    private function isSafePath(string $path): bool
    {
        if (preg_match('/[\\\\\x00-\x1f\x7f:%]/', $path)
            || (! str_starts_with($path, 'form-templates/') && ! str_starts_with($path, 'guides/'))) {
            return false;
        }

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return false;
            }
        }

        return true;
    }

    private function hasExecutableSuffix(string $filename): bool
    {
        return preg_match('/(?:^|\.)(?:php\d*|phtml|phar|shtml|htaccess|exe|dll|com|scr|bat|cmd|ps1|vbs|js|mjs|jar|lnk|sh)(?:\.|$)/i', $filename) === 1;
    }

    private function filename(string $name, string $extension, string $fallback): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1f\x7f"<>|:*?]/', '', $name) ?? '';

        if ($name === '' || $this->hasExecutableSuffix($name)) {
            return $fallback;
        }

        $stem = trim(pathinfo($name, PATHINFO_FILENAME), " .\t\n\r\0\x0B");

        return ($stem !== '' ? $stem : 'template').'.'.$extension;
    }

    private function formatSize(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes.' B';
        }

        if ($bytes < 1024 * 1024) {
            return number_format($bytes / 1024, 1, ',', '.').' KB';
        }

        return number_format($bytes / (1024 * 1024), 1, ',', '.').' MB';
    }

    private function hasSafeContents(array $file): bool
    {
        if (in_array($file['extension'], self::DOCUMENT_EXTENSIONS, true)) {
            // Previously uploaded documents may legitimately exceed the current upload limit.
            return FormTemplateUpload::isValidDocument($file['absolute_path'], basename($file['path']), enforceSize: false);
        }

        $image = @getimagesize($file['absolute_path']);
        $expected = $file['extension'] === 'png' ? IMAGETYPE_PNG : IMAGETYPE_JPEG;

        return $image !== false
            && $image[2] === $expected
            && ($image['mime'] ?? '') === $file['mime_type'];
    }
}
