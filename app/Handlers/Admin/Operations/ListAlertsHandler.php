<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Operations;

use App\Models\User;
use App\Repositories\Eloquent\Notification\AdminAlertEloquentRepository;
use Illuminate\Notifications\DatabaseNotification;

final readonly class ListAlertsHandler
{
    private const LIMIT = 20;

    public function __construct(
        private AdminAlertEloquentRepository $alerts,
    ) {}

    /** @return array{unread: int, items: list<array<string, mixed>>} */
    public function handle(User $admin): array
    {
        return [
            'unread' => $this->alerts->countUnread($admin),
            'items' => $this->alerts->latest($admin, self::LIMIT)->map(fn (DatabaseNotification $alert): array => [
                'id' => $alert->id,
                'title' => (string) ($alert->data['title'] ?? ''),
                'body' => (string) ($alert->data['body'] ?? ''),
                'url' => $alert->data['url'] ?? null,
                'url_label' => $alert->data['url_label'] ?? null,
                'read' => $alert->read_at !== null,
                'when' => $alert->created_at?->diffForHumans(),
            ])->values()->all(),
        ];
    }
}
