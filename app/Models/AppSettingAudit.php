<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One saved change of one setting. Only the changed fields are kept (SettingFields); an image is its path.
 *
 * @property int $id
 * @property string $setting_key
 * @property array<string, string> $old_values field => stored text
 * @property array<string, string> $new_values field => stored text
 * @property Carbon $changed_at
 * @property-read User|null $changedBy
 */
#[Fillable(['app_setting_id', 'setting_key', 'old_values', 'new_values', 'changed_by', 'ip', 'changed_at'])]
class AppSettingAudit extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['old_values' => 'array', 'new_values' => 'array', 'changed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Setting audits are append-only.'));
        static::deleting(fn (): never => throw new LogicException('Setting audits are append-only.'));
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by')->withTrashed();
    }
}
