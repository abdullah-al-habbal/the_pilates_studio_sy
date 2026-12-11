<?php

declare(strict_types=1);

namespace App\Handlers\V1\Waitlist;

use App\Commands\Waitlist\AcceptWaitlistOfferCommand;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Services\Waitlist\WaitlistOfferService;

final readonly class AcceptWaitlistOfferHandler
{
    public function __construct(private WaitlistOfferService $offers, private WaitlistEntryPresenter $presenter) {}

    public function handle(AcceptWaitlistOfferCommand $command): WaitlistEntry
    {
        $entry = $this->offers->accept(User::query()->findOrFail($command->userId), $command->entryId);
        $entry->load(['pendingOffer', 'classSession.class.category', 'bookingSession.classSession', 'bookingSession.booking']);

        return $this->presenter->prepare($entry);
    }
}
