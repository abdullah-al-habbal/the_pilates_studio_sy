<?php

declare(strict_types=1);

namespace App\Records;

use App\Support\Uploads\UploadLimit;
use Illuminate\Validation\Rule;

/**
 * One control of a records form: how the panel draws it and how the server checks it.
 *
 * Types: text, textarea, number, password, email, color, date, datetime, time, toggle, select, checklist, lookup (a long
 * list searched on the server),
 * image, gallery (several photos, one of them main), images, richtext, repeater. `localized` gives one control for English and one for Arabic.
 */
final class Field
{
    public const LOCALES = ['en', 'ar'];

    public bool $required = false;

    public bool $localized = false;

    public bool $disabled = false;

    /** @var iterable<int|string, string>|\Closure(): iterable<int|string, string> */
    private iterable|\Closure $options = [];

    /** @var array<string, string>|null */
    private ?array $choices = null;

    private ?string $lookupName = null;

    private ?Lookup $lookup = null;

    /** @var array{value: string, label: string}|null */
    private ?array $current = null;

    /** @var list<mixed> extra validation rules for the value */
    public array $rules = [];

    public ?int $max = null;

    public ?string $hint = null;

    public mixed $default = null;

    /** @var list<self> the columns of a repeater */
    public array $fields = [];

    private function __construct(
        public readonly string $type,
        public readonly string $name,
        public readonly string $label,
    ) {}

    public static function make(string $type, string $name, string $label): self
    {
        return new self($type, $name, $label);
    }

    public function required(bool $required = true): self
    {
        $this->required = $required;

        return $this;
    }

    public function localized(): self
    {
        $this->localized = true;

        return $this;
    }

    public function disabled(bool $disabled = true): self
    {
        $this->disabled = $disabled;

        return $this;
    }

    /**
     * A closure is asked only when the form is shown or saved, not each time a list checks that there is a form.
     *
     * @param  iterable<int|string, string>|\Closure(): iterable<int|string, string>  $options
     */
    public function options(iterable|\Closure $options): self
    {
        $this->options = $options;
        $this->choices = null;

        return $this;
    }

    /** @return array<string, string> value => label */
    private function choices(): array
    {
        if ($this->choices === null) {
            $this->choices = [];

            foreach ($this->options instanceof \Closure ? ($this->options)() : $this->options as $value => $label) {
                $this->choices[(string) $value] = $label;
            }
        }

        return $this->choices;
    }

    /**
     * For type "lookup". The current value stays allowed even when it is no longer offered to others.
     *
     * @param  string  $name  key in Screen::lookups()
     * @param  array{value: string, label: string}|null  $current
     */
    public function lookup(string $name, Lookup $lookup, ?array $current = null): self
    {
        $this->lookupName = $name;
        $this->lookup = $lookup;
        $this->current = $current;

        return $this;
    }

    private function lookupRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if ((string) $value !== ($this->current['value'] ?? null) && $this->lookup->find($value) === null) {
                $fail(__('dashboard.operations_ui.records.errors.choose'));
            }
        };
    }

    /** @param list<mixed> $rules */
    public function rules(array $rules): self
    {
        $this->rules = $rules;

        return $this;
    }

    public function max(int $max): self
    {
        $this->max = $max;

        return $this;
    }

    public function hint(?string $hint): self
    {
        $this->hint = $hint;

        return $this;
    }

    public function default(mixed $default): self
    {
        $this->default = $default;

        return $this;
    }

    /** @param list<self> $fields */
    public function fields(array $fields): self
    {
        $this->fields = $fields;

        return $this;
    }

    /** @return array<string, list<mixed>> */
    public function validation(string $prefix = ''): array
    {
        if ($this->disabled) {
            return [];
        }

        $name = $prefix . $this->name;
        $presence = $this->required ? 'required' : 'nullable';

        if ($this->type === 'repeater') {
            $rules = [$name => ['sometimes', 'array', 'max:' . ($this->max ?? 50)]];

            foreach ($this->fields as $field) {
                $rules += $field->validation("{$name}.*.");
            }

            return $rules;
        }

        if ($this->type === 'checklist') {
            return [
                $name => [$this->required ? 'required' : 'sometimes', 'array'],
                "{$name}.*" => ['distinct', Rule::in(array_keys($this->choices()))],
            ];
        }

        if ($this->type === 'image') {
            return [
                $name => ['sometimes', 'required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:' . UploadLimit::IMAGE_KILOBYTES],
                "remove_{$name}" => ['sometimes', 'boolean'],
            ];
        }

        if ($this->type === 'gallery') {
            return [
                $name => ['sometimes', 'array', 'max:10'],
                "{$name}.*" => ['image', 'mimes:jpg,jpeg,png,webp', 'max:' . UploadLimit::IMAGE_KILOBYTES],
                "{$name}_primary" => ['sometimes', 'nullable', 'integer'],
                "{$name}_remove" => ['sometimes', 'array'],
                "{$name}_remove.*" => ['integer'],
            ];
        }

        if ($this->type === 'images') {
            return [
                $name => ['sometimes', 'array', 'max:10'],
                "{$name}.*" => ['image', 'mimes:jpg,jpeg,png,webp', 'max:' . UploadLimit::IMAGE_KILOBYTES],
            ];
        }

        $rules = [$presence, ...match ($this->type) {
            'number' => ['numeric'],
            'toggle' => ['boolean'],
            'email' => ['string', 'email'],
            'color' => ['string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'date' => ['date_format:Y-m-d'],
            'datetime' => ['date_format:Y-m-d\TH:i'],
            'time' => ['date_format:H:i'],
            'select' => [Rule::in(array_keys($this->choices()))],
            'lookup' => ['integer', $this->lookupRule()],
            default => ['string'],
        }, ...($this->max === null ? [] : ['max:' . $this->max]), ...$this->rules];

        if (! $this->localized) {
            return [$name => $rules];
        }

        return [
            $name => [$this->required ? 'required' : 'sometimes', 'array:' . implode(',', self::LOCALES)],
            "{$name}.en" => $rules,
            "{$name}.ar" => $rules,
        ];
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'type' => $this->type,
            'name' => $this->name,
            'label' => $this->label,
            'required' => $this->required,
            'localized' => $this->localized,
            'disabled' => $this->disabled,
            'options' => array_map(
                fn (string|int $value, string $label): array => ['value' => (string) $value, 'label' => $label],
                array_keys($this->choices()),
                $this->choices(),
            ),
            'lookup' => $this->lookupName,
            'selected' => $this->current,
            'max' => $this->max,
            'hint' => $this->hint,
            'default' => $this->default,
            'fields' => array_map(fn (self $field): array => $field->toArray(), $this->fields),
        ];
    }
}
