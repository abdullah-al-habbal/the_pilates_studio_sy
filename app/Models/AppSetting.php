<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AppSettings\AppSettingTypeEnum;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Spatie\Translatable\Attributes\Translatable;
use Spatie\Translatable\HasTranslations;

/**
 * @property int $id
 * @property string $key
 * @property string $value
 * @property string|null $description Translatable (en, ar); reads in the current locale
 * @property AppSettingTypeEnum $type
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['key', 'value', 'description', 'type'])]
#[Translatable(['description'])]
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
}
