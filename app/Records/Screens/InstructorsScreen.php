<?php

declare(strict_types=1);

namespace App\Records\Screens;

use App\Enums\ClassStatusEnum;
use App\Models\Classes;
use App\Models\Instructor;
use App\Records\Field;
use App\Records\Screen;
use App\Services\Instructor\InstructorService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class InstructorsScreen extends Screen
{
    private const PLATFORMS = ['instagram' => 'Instagram', 'facebook' => 'Facebook', 'twitter' => 'X / Twitter', 'youtube' => 'YouTube', 'linkedin' => 'LinkedIn', 'tiktok' => 'TikTok', 'globe' => null];

    /** The website section shows this many. */
    private const ON_WEBSITE = 5;

    /** @var list<int>|null */
    private ?array $onWebsite = null;

    public function key(): string
    {
        return 'instructors';
    }

    public function group(): string
    {
        return 'studio';
    }

    public function model(): string
    {
        return Instructor::class;
    }

    public function query(): Builder
    {
        return parent::query()->withCount('classes')->with(['classes' => fn ($classes) => $classes->select('id', 'instructor_id', 'status')]);
    }

    public function searchable(): array
    {
        return ['name', 'title', 'specialty'];
    }

    public function filters(): array
    {
        return ['deleted' => $this->deletedFilter()];
    }

    public function sorts(): array
    {
        return parent::sorts() + [
            'name' => [$this->text('sort_name'), fn (Builder $query) => $query->orderBy('name->' . app()->getLocale())],
            'classes' => [$this->text('sort_classes'), fn (Builder $query) => $query->orderByDesc('classes_count')->orderBy('id')],
            'links' => [$this->text('sort_links'), fn (Builder $query) => $query->orderByRaw('JSON_LENGTH(social_links) DESC')->orderBy('id')],
            'updated' => [$this->text('sort_updated'), fn (Builder $query) => $query->latest('updated_at')],
        ];
    }

    public function card(Model $record): array
    {
        [$shown, $reason] = $this->websiteState($record);

        return [
            'title' => $this->translated($record, 'name'),
            'subtitle' => $this->translated($record, 'title'),
            'image' => $record->image_url,
            'badges' => $this->trashed($record) ? [] : [[$reason, $shown ? 'success' : 'muted']],
            'lines' => [
                [$this->text('classes'), (string) $record->classes->count()],
                [$this->text('social_links'), (string) count($record->social_links ?? [])],
            ],
        ];
    }

    /** @return array{0: bool, 1: string} */
    private function websiteState(Model $record): array
    {
        $this->onWebsite ??= app(InstructorService::class)->getActiveInstructorsWithProfile()->take(self::ON_WEBSITE)->modelKeys();

        if (in_array($record->getKey(), $this->onWebsite, true)) {
            return [true, $this->text('on_website')];
        }

        $active = $record->classes->contains(fn (Classes $class): bool => $class->status === ClassStatusEnum::ACTIVE);

        return [false, $this->text($active ? 'website_full' : 'website_no_class', ['count' => self::ON_WEBSITE])];
    }

    public function fields(?Model $record): array
    {
        // A platform stored before this screen existed stays selectable, so an edit never drops it.
        $platforms = array_map(fn (?string $label): string => $label ?? $this->text('website'), self::PLATFORMS);

        foreach ($record?->social_links ?? [] as $link) {
            $platforms += [(string) ($link['platform'] ?? '') => (string) ($link['platform'] ?? '')];
        }

        return [
            Field::make('image', 'image', $this->text('photo')),
            Field::make('text', 'name', $this->text('name'))->localized()->required()->max(100),
            Field::make('text', 'title', $this->text('job_title'))->localized()->max(100),
            Field::make('text', 'specialty', $this->text('specialty'))->localized()->max(150),
            Field::make('textarea', 'bio', $this->text('bio'))->localized()->max(1000),
            Field::make('repeater', 'social_links', $this->text('social_links'))->max(10)->fields([
                Field::make('select', 'platform', $this->text('platform'))->required()->options($platforms),
                Field::make('text', 'url', $this->text('address'))->required()->max(255)->rules(['regex:/^(#|https?:\/\/\S+)$/i']),
            ]),
        ];
    }

    public function values(Model $record): array
    {
        return ['social_links' => array_values($record->social_links ?? [])] + parent::values($record);
    }

    public function canDelete(Model $record): bool|string
    {
        return $record->classes()->exists() ? $this->text('delete_blocked') : true;
    }

    /** Permanent delete would leave even a deleted class without its instructor. */
    public function canForceDelete(Model $record): bool|string
    {
        return $record->classes()->withTrashed()->exists() ? $this->text('force_blocked') : true;
    }

    public function detail(Model $record): array
    {
        $locale = app()->getLocale();
        $classes = $record->classes()->with('category')->orderBy('id')->limit(50)->get();

        return [
            'sections' => [
                ['title' => $this->text('profile'), 'items' => [
                    [$this->text('name'), $this->translated($record, 'name')],
                    [$this->text('job_title'), $this->translated($record, 'title')],
                    [$this->text('specialty'), $this->translated($record, 'specialty')],
                    [$this->text('website'), $this->websiteState($record)[1]],
                    [$this->text('bio'), $this->translated($record, 'bio')],
                ]],
                ...(($record->social_links ?? []) === [] ? [] : [['title' => $this->text('social_links'), 'items' => array_map(
                    fn (array $link): array => [ucfirst((string) ($link['platform'] ?? '')), [(string) ($link['url'] ?? ''), (string) ($link['url'] ?? '#')], 'link'],
                    array_values($record->social_links),
                )]]),
                $this->timestamps($record),
            ],
            'tables' => [[
                'title' => $this->text('classes'),
                'columns' => [$this->text('class'), $this->text('category'), $this->text('status')],
                'rows' => $classes->map(fn (Classes $class): array => [
                    'cells' => [$class->getTranslation('title', $locale), (string) $class->category?->getTranslation('name', $locale), (string) $class->status->getLabel()],
                    'url' => route('admin.operations.classes.detail', $class->id, false),
                ])->all(),
                'more' => max(0, $record->classes()->count() - $classes->count()),
            ]],
        ];
    }
}
