<?php

declare(strict_types=1);

namespace App\Records\Screens;

use App\Models\StaticPage;
use App\Models\User;
use App\Records\Field;
use App\Records\Screen;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/** The pages of the website and app. They are predefined: none is added or removed here. */
final class StaticPagesScreen extends Screen
{
    public function key(): string
    {
        return 'static-pages';
    }

    public function group(): string
    {
        return 'content';
    }

    public function model(): string
    {
        return StaticPage::class;
    }

    public function searchable(): array
    {
        return ['slug', 'title'];
    }

    public function sorts(): array
    {
        return [
            'order' => [$this->text('sort_order'), fn (Builder $query) => $query->orderBy('sort_order')->orderBy('id')],
            'name' => [$this->text('sort_name'), fn (Builder $query) => $query->orderBy('slug')],
            'updated' => [$this->text('sort_updated'), fn (Builder $query) => $query->latest('updated_at')],
        ];
    }

    public function card(Model $record): array
    {
        return [
            'title' => $this->translated($record, 'title'),
            'subtitle' => $record->slug,
            'image' => $record->image_url,
            'badges' => [[$this->text($record->is_active ? 'shown' : 'hidden'), $record->is_active ? 'success' : 'muted']],
            'lines' => [[$this->text('order'), (string) $record->sort_order]],
        ];
    }

    public function canCreate(): bool
    {
        return false;
    }

    public function fields(?Model $record): array
    {
        return [
            Field::make('text', 'slug', $this->text('address'))->disabled(),
            Field::make('toggle', 'is_active', $this->text('visible')),
            Field::make('number', 'sort_order', $this->text('order'))->required()->rules(['integer', 'min:0', 'max:1000000']),
            Field::make('text', 'title', $this->text('title_field'))->localized()->required()->max(200),
            Field::make('richtext', 'content', $this->text('content'))->localized()->required()->max(60000),
            Field::make('image', 'image', $this->text('photo')),
        ];
    }

    public function save(?Model $record, array $data, User $actor): Model
    {
        $sanitizer = new HtmlSanitizer((new HtmlSanitizerConfig)->allowSafeElements()->allowRelativeLinks()->withMaxInputLength(200000));

        foreach ($data['content'] ?? [] as $locale => $html) {
            $data['content'][$locale] = $sanitizer->sanitize((string) $html);
        }

        return parent::save($record, $data, $actor);
    }

    public function detail(Model $record): array
    {
        $sanitizer = new HtmlSanitizer((new HtmlSanitizerConfig)->allowSafeElements()->allowRelativeLinks()->withMaxInputLength(200000));

        return ['sections' => [
            ['title' => $this->text('details'), 'items' => [
                [$this->text('address'), $record->slug],
                [$this->text('visible'), $this->common($record->is_active ? 'yes' : 'no')],
                [$this->text('order'), (string) $record->sort_order],
                [$this->text('title_field'), $this->translated($record, 'title')],
                [$this->text('content'), $sanitizer->sanitize($this->translated($record, 'content')), 'html'],
                [$this->text('photo'), $record->image_url, 'image'],
            ]],
            $this->timestamps($record),
        ]];
    }
}
