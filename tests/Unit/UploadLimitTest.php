<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Uploads\UploadLimit;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class UploadLimitTest extends TestCase
{
    #[Test]
    public function the_smaller_of_our_limit_and_the_servers_limit_is_promised(): void
    {
        $megabyte = 1024 * 1024;

        $this->assertSame('5', UploadLimit::imageMegabytes(64 * $megabyte));
        $this->assertSame(2 * $megabyte, UploadLimit::imageBytes(2 * $megabyte));
        $this->assertSame('2', UploadLimit::imageMegabytes(2 * $megabyte));
        // Never rounded up to a size the server refuses.
        $this->assertSame('1.5', UploadLimit::imageMegabytes((int) (1.59 * $megabyte)));
    }
}
