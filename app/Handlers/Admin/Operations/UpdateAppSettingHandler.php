<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Operations;

use App\Commands\Admin\Operations\UpdateAppSettingCommand;
use App\Exceptions\AppSettingUpdateException;
use App\Models\AppSetting;
use App\Repositories\Eloquent\AppSetting\AppSettingAuditEloquentRepository;
use App\Repositories\Eloquent\AppSetting\AppSettingEloquentRepository;
use App\Services\AppSetting\SettingCatalog;
use App\Services\AppSetting\SettingDefinition;
use App\Services\AppSetting\SettingFields;
use App\Services\AppSetting\SettingValueCodec;
use App\Services\Log\LoggingService;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Changes the value and/or the help text of one existing setting. Keys, names and types never change here.
 *
 * The change and its history row are saved together or not at all. Everything after that (log line, removing
 * the replaced picture) is secondary: its failure never turns a saved change into an error.
 */
final readonly class UpdateAppSettingHandler
{
    private const IMAGE_ROOT = 'app-settings/';

    public function __construct(
        private AppSettingEloquentRepository $settings,
        private AppSettingAuditEloquentRepository $audits,
        private SettingCatalog $catalog,
        private SettingValueCodec $codec,
        private SettingFields $fields,
        private LoggingService $logger,
    ) {}

    /**
     * @throws AppSettingUpdateException
     */
    public function handle(UpdateAppSettingCommand $command): AppSetting
    {
        $setting = $this->settings->findOrFail($command->settingId);
        $definition = $this->catalog->find($setting->key) ?? throw AppSettingUpdateException::readOnly($setting);

        // The file goes in first: a row must never point at a file that was not stored.
        $newPath = null;

        if ($command->image !== null) {
            $folder = self::IMAGE_ROOT . str_replace('_', '-', $setting->key) . '/' . now()->format('Y/m/d');
            $newPath = $command->image->store($folder, 'public')
                ?: throw new RuntimeException('The setting image could not be stored.');
        }

        try {
            [$updated, $old, $new] = DB::transaction(fn (): array => $this->save($command, $definition, $newPath));
        } catch (\Throwable $e) {
            if ($newPath !== null) {
                Storage::disk('public')->delete($newPath);
            }

            throw $e;
        }

        if ($new !== []) {
            $this->afterSave(fn () => $this->logger->warning('App setting changed', [
                'key' => $updated->key,
                'actor_id' => $command->actorId,
                'fields' => array_keys($new),
            ]));
        }

        if ($newPath !== null) {
            $this->afterSave(fn () => $this->deleteReplacedImage($old['value']));
        }

        return $updated;
    }

    /** @return array{0: AppSetting, 1: array<string, string>, 2: array<string, string>} setting, old and new text of the changed fields */
    private function save(UpdateAppSettingCommand $command, SettingDefinition $definition, ?string $newPath): array
    {
        $locked = $this->settings->findForUpdateOrFail($command->settingId);
        $before = $this->fields->of($locked);
        $seen = $command->versions;
        $current = $this->fields->versions($locked);

        if ($newPath !== null) {
            $locked->value = $newPath;
        } elseif ($command->hasValue) {
            $locked->value = $this->codec->encode($definition, $command->value, $locked->value);
        }

        foreach ($command->description as $locale => $text) {
            blank($text)
                ? $locked->forgetTranslation('description', $locale)
                : $locked->setTranslation('description', $locale, $text);
        }

        $new = array_diff_assoc($this->fields->of($locked), $before);

        // Only a field this admin changes can conflict. Edits of other fields are kept, because they are read
        // from the locked row and not from what the admin had on screen.
        $conflicts = array_values(array_filter(
            array_keys($new),
            fn (string $field): bool => ! hash_equals($current[$field], $seen[$field] ?? ''),
        ));

        if ($conflicts !== []) {
            throw AppSettingUpdateException::conflict($locked->refresh(), $conflicts);
        }

        $old = array_intersect_key($before, $new);

        if ($new !== []) {
            $locked->save();
            $this->audits->record($locked, $old, $new, $command->actorId, $command->ip);
        }

        return [$locked, $old, $new];
    }

    private function deleteReplacedImage(string $path): void
    {
        if (str_starts_with($path, self::IMAGE_ROOT) && ! $this->settings->valueIsUsed($path)) {
            Storage::disk('public')->delete($path);
        }
    }

    /** Reports a failure without throwing; PHP's own error log is the fallback when the app log is what failed. */
    private function afterSave(Closure $step): void
    {
        try {
            $step();
        } catch (\Throwable $e) {
            try {
                $this->logger->error('App setting saved, but a follow-up step failed', ['exception' => $e]);
            } catch (\Throwable) {
                error_log('App setting saved, but a follow-up step and the app log failed: ' . $e->getMessage());
            }
        }
    }
}
