<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations;

use App\Records\Field;
use App\Services\Records\RecordsService;
use App\Support\Uploads\UploadLimit;

/** Add and edit. Multipart POST, because PHP does not read files from a PUT body. */
final class SaveRecordRequest extends RecordsRequest
{
    /** @return list<Field> */
    public function formFields(): array
    {
        $id = $this->recordId();

        return $this->screen()->fields($id === null ? null : app(RecordsService::class)->find($this->screen(), $id));
    }

    public function rules(): array
    {
        $rules = ['version' => [$this->recordId() === null ? 'prohibited' : 'required', 'string']];

        foreach ($this->formFields() as $field) {
            $rules += $field->validation();
        }

        return $rules;
    }

    /** Short sentences without a field name: each message is shown under its field. */
    public function messages(): array
    {
        return self::plainMessages();
    }

    /** @return array<string, string> */
    public static function plainMessages(): array
    {
        $text = fn (string $key, array $replace = []): string => __("dashboard.operations_ui.records.errors.{$key}", $replace);
        $size = $text('image_size', ['size' => UploadLimit::imageMegabytes()]);

        return [
            'required' => $text('required'),
            'required_with' => $text('required'),
            'max.string' => $text('too_long'),
            'max.numeric' => $text('too_big'),
            'max.file' => $size,
            'uploaded' => $size,
            'min.numeric' => $text('too_small'),
            'min.string' => $text('too_short'),
            'numeric' => $text('number'),
            'integer' => $text('number'),
            'image' => $text('image_type'),
            'mimes' => $text('image_type'),
            'unique' => $text('taken'),
            'in' => $text('choose'),
            'email' => $text('email'),
            'url' => $text('url'),
            'regex' => $text('format'),
            'date_format' => $text('format'),
        ];
    }

    /**
     * Toggles and lists that were left empty are not sent by a form; they mean "off" and "nothing".
     *
     * @return array<string, mixed>
     */
    public function formData(): array
    {
        $data = $this->validated();

        foreach ($this->formFields() as $field) {
            if ($field->disabled) {
                continue;
            }

            if (in_array($field->type, ['checklist', 'repeater'], true)) {
                $data[$field->name] = array_values($data[$field->name] ?? []);
            }
        }

        return $data;
    }
}
