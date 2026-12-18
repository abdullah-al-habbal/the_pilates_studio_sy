<?php

declare(strict_types=1);

namespace App\Support\Uploads;

use Symfony\Component\HttpFoundation\File\UploadedFile;

/** The largest picture an admin can really upload: our own limit, or PHP's when the server allows less. */
final class UploadLimit
{
    public const IMAGE_KILOBYTES = 5120;

    /** @param int|null $serverBytes PHP's limit (upload_max_filesize / post_max_size); read from PHP when null */
    public static function imageBytes(?int $serverBytes = null): int
    {
        return min(self::IMAGE_KILOBYTES * 1024, $serverBytes ?? (int) UploadedFile::getMaxFilesize());
    }

    /** For messages: 5, 2 or 1.5 */
    public static function imageMegabytes(?int $serverBytes = null): string
    {
        return (string) (floor(self::imageBytes($serverBytes) / 1024 / 1024 * 10) / 10);
    }
}
