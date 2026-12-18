<?php

declare(strict_types=1);

namespace App\Commands\Admin\Operations;

use Illuminate\Http\UploadedFile;

/** Holds only what the admin changed: every other field keeps its stored text. */
final readonly class UpdateAppSettingCommand
{
    /**
     * @param  array<string, string>  $versions  field => version the admin was looking at (SettingFields)
     * @param  bool  $hasValue  false leaves the value as it is; $value may then be ignored
     * @param  string|int|bool|array<string, string>|null  $value  null clears an optional value
     * @param  array<string, string|null>  $description  locale => text; null clears it
     */
    public function __construct(
        public int $settingId,
        public int $actorId,
        public array $versions,
        public bool $hasValue = false,
        public string|int|bool|array|null $value = null,
        public ?UploadedFile $image = null,
        public array $description = [],
        public ?string $ip = null,
    ) {}
}
