<?php

declare(strict_types=1);

namespace App\Support\Assets;

use Illuminate\Support\Facades\File;

/**
 * Cache-busting URLs for the hand-written scripts under public/js (not built by Vite).
 *
 * The host serves them with a long max-age, so a plain asset() URL keeps the browser on an old copy
 * after a deploy ("OperationsAPI.getRateHistory is not a function"). Each URL carries a hash of the
 * file's content, so it changes exactly when the file does.
 */
final class VersionedAsset
{
    public static function url(string $path): string
    {
        $file = public_path($path);
        $version = is_file($file) ? substr(hash_file('xxh3', $file), 0, 12) : '0';

        return asset($path) . '?v=' . $version;
    }

    /**
     * Import map for ES modules under $dir. A static `import "./x.js"` cannot carry a query string,
     * so the map points each module's plain URL at its versioned URL.
     *
     * @return array{imports: array<string, string>}
     */
    public static function importMap(string $dir): array
    {
        $imports = [];

        foreach (File::allFiles(public_path($dir)) as $file) {
            if ($file->getExtension() !== 'js') {
                continue;
            }

            $path = trim($dir, '/') . '/' . str_replace('\\', '/', $file->getRelativePathname());
            $imports[asset($path)] = self::url($path);
        }

        ksort($imports);

        return ['imports' => $imports];
    }
}
