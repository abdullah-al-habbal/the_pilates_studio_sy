<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Operations;

use App\Handlers\V1\Waitlist\WaitlistEntryPresenter;
use App\Models\WaitlistEntry;
use App\Services\Waitlist\WaitlistService;
use Illuminate\Support\Collection;

/**
 * A client's waitlist entries for the Client Workspace: every live entry, then recent history.
 */
final readonly class GetClientWaitlistsHandler
{
    private const LIVE_LIMIT = 50;

    private const HISTORY_LIMIT = 20;

    public function __construct(
        private WaitlistService $waitlist,
        private WaitlistEntryPresenter $presenter,
    ) {}

    /** @return array{live: Collection<int, WaitlistEntry>, history: Collection<int, WaitlistEntry>} */
    public function handle(int $userId): array
    {
        $live = $this->presenter->prepareAll($this->waitlist->paginateForUser($userId, true, self::LIVE_LIMIT));
        $history = $this->presenter->prepareAll($this->waitlist->paginateForUser($userId, false, self::HISTORY_LIMIT));

        return [
            'live' => collect($live->items()),
            'history' => collect($history->items()),
        ];
    }
}
