<?php

namespace App\Support;

/**
 * Reads the Bookli POS installer published in public/downloads/pos.
 *
 * download.json chooses what the website's download button offers; latest.json is what
 * installed copies update to. When download.json is absent the button offers latest.json.
 * Both use the format written by release/build.ps1: {"version","file","sha256","size"}.
 */
class PosRelease
{
    private const FILE_PATTERN = '/^Bookli-POS-Setup-\d+\.\d+\.\d+\.\d+-x64\.exe$/D';
    private const VERSION_PATTERN = '/^\d+\.\d+\.\d+\.\d+$/D';

    public static function directory(): string
    {
        return public_path('downloads/pos');
    }

    /** @return array{version:string,file:string,size:int}|null */
    public static function forDownload(): ?array
    {
        foreach (['download.json', 'latest.json'] as $manifest) {
            $path = self::directory().DIRECTORY_SEPARATOR.$manifest;
            if (! is_file($path)) {
                continue;
            }
            $release = json_decode((string) file_get_contents($path), true);
            if (! is_array($release)) {
                return null;
            }
            $version = (string) ($release['version'] ?? '');
            $file = (string) ($release['file'] ?? '');
            if (! preg_match(self::VERSION_PATTERN, $version) || ! preg_match(self::FILE_PATTERN, $file)
                || ! is_file(self::directory().DIRECTORY_SEPARATOR.$file)) {
                return null;
            }

            return ['version' => $version, 'file' => $file, 'size' => (int) ($release['size'] ?? 0)];
        }

        return null;
    }
}
