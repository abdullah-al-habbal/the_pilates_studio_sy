<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations;

use App\Commands\Admin\Operations\UpdateAppSettingCommand;
use App\Enums\AppSettings\SettingInputKindEnum as Kind;
use App\Models\AppSetting;
use App\Repositories\Eloquent\AppSetting\AppSettingEloquentRepository;
use App\Services\AppSetting\SettingCatalog;
use App\Services\AppSetting\SettingDefinition;
use App\Services\AppSetting\SettingRules;
use App\Services\AppSetting\SettingValueCodec;
use App\Support\Uploads\UploadLimit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * The rules follow the kind of the setting named in the URL (SettingRules). Only the fields the admin changed
 * are sent. Images use the same request over multipart POST, because PHP does not read files from a PUT body.
 */
final class UpdateAppSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('settings.manage');
    }

    public function rules(AppSettingEloquentRepository $settings, SettingCatalog $catalog, SettingRules $rules, SettingValueCodec $codec): array
    {
        $setting = $settings->findOrFail($this->settingId());
        $definition = $catalog->find($setting->key);
        $locales = implode(',', SettingValueCodec::LOCALES);

        // Unknown key: the handler answers with the read-only error.
        return [
            'versions' => ['required', 'array'],
            'versions.*' => ['string'],
            'description' => ['sometimes', "array:{$locales}"],
            'description.*' => ['nullable', 'string', 'max:255'],
            ...($definition === null ? [] : match ($definition->kind) {
                Kind::IMAGE => [
                    'value' => ['prohibited'],
                    'image' => ['sometimes', 'required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:' . UploadLimit::IMAGE_KILOBYTES],
                ],
                Kind::LOCALIZED_TEXT => [
                    'value' => ['sometimes', "array:{$locales}"],
                    ...$this->languageRules($setting, $definition, $rules, $codec),
                ],
                default => ['value' => ['sometimes', ...$rules->for($definition)]],
            }),
        ];
    }

    /**
     * One language may be sent alone, unless the other one is still empty.
     *
     * @return array<string, list<mixed>>
     */
    private function languageRules(AppSetting $setting, SettingDefinition $definition, SettingRules $rules, SettingValueCodec $codec): array
    {
        $stored = $codec->decode($definition, $setting->value);
        $result = [];

        foreach (SettingValueCodec::LOCALES as $locale) {
            $result["value.{$locale}"] = [
                blank($stored[$locale]) ? 'required_with:value' : 'sometimes',
                ...$rules->for($definition),
            ];
        }

        return $result;
    }

    /** Plain sentences without a field name: each message is shown right under its field. */
    public function messages(): array
    {
        $text = fn (string $key, array $replace = []): string => __("dashboard.operations_ui.settings.errors.{$key}", $replace);
        $size = $text('image_size', ['size' => UploadLimit::imageMegabytes()]);

        return [
            'value.required' => $text('required'),
            'value.*.required' => $text('required'),
            'value.*.required_with' => $text('required'),
            'value.max' => $text('too_long'),
            'value.*.max' => $text('too_long'),
            'description.*.max' => $text('too_long'),
            'value.array' => $text('format'),
            'value.string' => $text('format'),
            'value.integer' => $text('whole_number'),
            'value.between' => $text('between'),
            'value.boolean' => $text('required'),
            'value.email' => $text('email'),
            'value.url' => $text('url'),
            'value.regex' => $text('format'),
            'image.required' => $text('image_required'),
            'image.image' => $text('image_type'),
            'image.mimes' => $text('image_type'),
            'image.max' => $size,
            'image.uploaded' => $size,
        ];
    }

    public function toCommand(): UpdateAppSettingCommand
    {
        $validated = $this->validated();

        return new UpdateAppSettingCommand(
            settingId: $this->settingId(),
            actorId: (int) Auth::id(),
            versions: $validated['versions'],
            hasValue: array_key_exists('value', $validated),
            value: $validated['value'] ?? null,
            image: $validated['image'] ?? null,
            description: $validated['description'] ?? [],
            ip: $this->ip(),
        );
    }

    private function settingId(): int
    {
        return (int) $this->route('settingId');
    }
}
