<?php

namespace App\Support\FormTemplates;

class FormTemplateData
{
    public static function forForm(array $data): array
    {
        $paths = [];
        $names = [];

        foreach ($data['attachments'] ?? [] as $attachment) {
            $path = is_string($attachment) ? $attachment : ($attachment['path'] ?? null);

            if (! is_string($path) || $path === '') {
                continue;
            }

            $paths[] = $path;
            $names[$path] = is_array($attachment) && is_string($attachment['name'] ?? null)
                ? $attachment['name']
                : basename($path);
        }

        $data['attachments'] = $paths;
        $data['attachment_names'] = $names;

        return $data;
    }

    public static function forStorage(array $data): array
    {
        $names = is_array($data['attachment_names'] ?? null) ? $data['attachment_names'] : [];
        $files = [];

        foreach ($data['attachments'] ?? [] as $attachment) {
            $path = is_string($attachment) ? $attachment : ($attachment['path'] ?? null);

            if (! is_string($path) || $path === '') {
                continue;
            }

            $name = $names[$path] ?? (is_array($attachment) ? ($attachment['name'] ?? null) : null);
            $name = is_string($name) ? basename(str_replace('\\', '/', $name)) : basename($path);
            $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?: basename($path);

            $files[] = [
                'path' => $path,
                'name' => $name,
                'disk' => str_starts_with($path, 'form-templates/') ? 'local' : 'public',
            ];
        }

        $data['attachments'] = $files;
        $data['content'] = (string) ($data['content'] ?? '');
        unset($data['attachment_names']);

        return $data;
    }
}
