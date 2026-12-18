<?php

declare(strict_types=1);

namespace App\Services\AppSetting;

use App\Enums\AppSettings\AppSettingTypeEnum as Type;
use App\Models\AppSetting;
use App\Repositories\Eloquent\AppSetting\AppSettingEloquentRepository;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;

/**
 * Reads settings for the rest of the application.
 *
 * - get():   the value in its PHP type, or $default when it is missing or not a value of that type.
 * - value(): the same, falling back to the default in config/app_settings.php.
 * - raw():   the stored text, unchanged.
 * - getTranslated(): one language of a translated text.
 */
class AppSettingService
{
    public function __construct(
        private readonly AppSettingEloquentRepository $repository,
        private readonly SettingCatalog $catalog,
    ) {}

    public function raw(string $key): ?string
    {
        return $this->repository->getByKey($key)?->value;
    }

    /**
     * boolean → bool, number → int|float, json → array, image → path, hex_color → #RRGGBB, string → text.
     * A social link is a string holding JSON and stays one. Text that does not fit the type gives $default.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        $setting = $this->repository->getByKey($key);

        if ($setting === null) {
            return $default;
        }

        $type = $this->catalog->find($key)?->kind->storageType() ?? $setting->type;

        return $this->convert($setting->value, $type) ?? $default;
    }

    public function value(string $key): mixed
    {
        $definition = $this->catalog->find($key);

        return $this->get($key, $definition === null ? null : $this->convert($definition->default, $definition->kind->storageType()));
    }

    /** Requested language, then English. Plain text stored instead of JSON is the same in every language. */
    public function getTranslated(string $key, ?string $locale = null): ?string
    {
        $raw = $this->raw($key);

        if ($raw === null) {
            return null;
        }

        $texts = json_decode($raw, true);

        if (! is_array($texts)) {
            return $raw;
        }

        $text = ($texts[$locale ?? app()->getLocale()] ?? null) ?: ($texts['en'] ?? null);

        return is_string($text) ? $text : null;
    }

    /**
     * The setting row itself (not its value), for the public API.
     *
     * @throws ModelNotFoundException<AppSetting> unknown or non-public key; rendered as the standard 404 JSON
     */
    public function findPublicByKeyOrFail(string $key): AppSetting
    {
        $setting = in_array($key, $this->catalog->publicKeys(), true) ? $this->repository->getByKey($key) : null;

        return $setting ?? throw (new ModelNotFoundException)->setModel(AppSetting::class, [$key]);
    }

    /** @return Collection<int, AppSetting> */
    public function getPublic(): Collection
    {
        return $this->repository->getByKeys($this->catalog->publicKeys());
    }

    /** Null when the text is not a value of this type. */
    private function convert(string $value, ?Type $type): mixed
    {
        return match ($type) {
            Type::BOOLEAN => blank($value) ? null : filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
            Type::NUMBER => is_numeric(trim($value)) ? trim($value) + 0 : null,
            Type::JSON => is_array($decoded = json_decode($value, true)) ? $decoded : null,
            Type::IMAGE => $value === '' ? null : $value,
            Type::HEX_COLOR => SettingValueCodec::normalizeColor($value),
            Type::STRING, null => $value,
        };
    }
}
