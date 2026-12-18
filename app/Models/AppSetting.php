<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AppSettings\AppSettingTypeEnum;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Spatie\Translatable\Attributes\Translatable;
use Spatie\Translatable\HasTranslations;

/**
 * @property int $id
 * @property string $key
 * @property string|null $name Translatable (en, ar) label for admins; use displayName(), never blank
 * @property string $value
 * @property string|null $description Translatable (en, ar); reads in the current locale
 * @property AppSettingTypeEnum $type
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['key', 'name', 'value', 'description', 'type'])]
#[Translatable(['name', 'description'])]
class AppSetting extends Model
{
    use HasFactory, HasTranslations;

    protected function casts(): array
    {
        return [
            'key' => 'string',
            'value' => 'string',
            'type' => AppSettingTypeEnum::class,
        ];
    }

    /** Current language, then English, then a readable form of the key. */
    public function displayName(?string $locale = null): string
    {
        return $this->getTranslation('name', $locale ?? app()->getLocale(), false)
            ?: $this->getTranslation('name', 'en', false)
            ?: Str::headline($this->key);
    }
}
