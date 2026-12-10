<?php

namespace App\Support\ManualGuides;

final class GuideEncoding
{
    public static function normalize(string $source): string
    {
        // Check UTF-32 first because its little-endian BOM starts with the UTF-16 BOM.
        foreach ([
            "\x00\x00\xFE\xFF" => 'UTF-32BE',
            "\xFF\xFE\x00\x00" => 'UTF-32LE',
            "\xFE\xFF" => 'UTF-16BE',
            "\xFF\xFE" => 'UTF-16LE',
        ] as $bom => $encoding) {
            if (str_starts_with($source, $bom)) {
                return mb_convert_encoding(substr($source, strlen($bom)), 'UTF-8', $encoding);
            }
        }

        // Older deployed guides may have been saved with Windows' legacy encoding.
        return mb_check_encoding($source, 'UTF-8')
            ? $source
            : mb_convert_encoding($source, 'UTF-8', 'Windows-1252');
    }
}
