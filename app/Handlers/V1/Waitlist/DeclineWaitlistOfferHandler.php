<?php

declare(strict_types=1);

namespace App\Handlers\V1\Waitlist;

use App\Commands\Waitlist\DeclineWaitlistOfferCommand;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Services\Waitlist\WaitlistOfferService;

final readonly class DeclineWaitlistOfferHandler
{
    public function __construct(private WaitlistOfferService $offers, private WaitlistEntryPresenter $presenter) {}

    public function handle(DeclineWaitlistOfferCommand $command): WaitlistEntry
    {
        $entry = $this->offers->decline(User::query()->findOrFail($command->userId), $command->entryId);

        return $this->presenter->prepare($entry->load(['pendingOffer', 'classSession.class.category']));
    }
}
