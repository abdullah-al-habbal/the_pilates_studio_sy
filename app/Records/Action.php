<?php

declare(strict_types=1);

namespace App\Records;

/** Something staff can do to a record, after a confirmation that may ask for more. */
final class Action
{
    /** @var list<Field> */
    public array $fields = [];

    public ?string $confirm = null;

    private function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $tone,
    ) {}

    /** @param 'default'|'primary'|'danger' $tone */
    public static function make(string $key, string $label, string $tone = 'default'): self
    {
        return new self($key, $label, $tone);
    }

    public function confirm(string $confirm): self
    {
        $this->confirm = $confirm;

        return $this;
    }

    /** @param list<Field> $fields */
    public function fields(array $fields): self
    {
        $this->fields = $fields;

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'tone' => $this->tone,
            'confirm' => $this->confirm,
            'fields' => array_map(fn (Field $field): array => $field->toArray(), $this->fields),
        ];
    }
}
