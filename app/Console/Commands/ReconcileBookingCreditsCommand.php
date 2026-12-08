<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\BookingSessionStatusEnum;
use App\Enums\BookingStatusEnum;
use App\Models\Booking;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Credit invariant: every reserved booking_session holds one spent credit, so for a live booking
 *   remaining_credits = total_credits - released_credits - COUNT(reserved sessions).
 * REPORT ONLY, on purpose. The invariant does not hold for legitimately different data (seeded or historically
 * back-filled bookings, expired bookings that keep their unused credits, manual admin adjustments), so rewriting
 * balances automatically could resurrect spent or refunded credit. A human reviews each row and corrects it through
 * the normal credit-adjustment flow. Closed (cancelled) bookings are skipped: their credits were released on purpose.
 */
#[Signature('bookings:reconcile-credits {--booking= : Limit to one booking id}')]
#[Description('Report bookings whose remaining_credits disagrees with their reserved sessions (read only)')]
final class ReconcileBookingCreditsCommand extends Command
{
    public function handle(): int
    {
        $query = Booking::query()
            ->where('status', '!=', BookingStatusEnum::CANCELLED->value)
            ->withCount(['bookingSessions as reserved_count' => fn ($q) => $q->where('status', BookingSessionStatusEnum::RESERVED->value)])
            ->when($this->option('booking'), fn ($q, $id) => $q->whereKey((int) $id));

        $drifted = [];
        $checked = 0;

        $query->orderBy('id')->chunkById(500, function ($bookings) use (&$drifted, &$checked): void {
            foreach ($bookings as $booking) {
                $checked++;
                $expected = max(0, $booking->total_credits - $booking->released_credits - (int) $booking->reserved_count);

                if ($expected !== $booking->remaining_credits) {
                    $drifted[] = [$booking, $expected];
                }
            }
        });

        if ($drifted === []) {
            $this->info("Checked {$checked} bookings: no credit drift.");

            return self::SUCCESS;
        }

        $this->table(
            ['booking', 'status', 'total', 'released', 'reserved rows', 'remaining (stored)', 'remaining (expected)'],
            array_map(fn (array $d): array => [
                $d[0]->id, $d[0]->status->value, $d[0]->total_credits, $d[0]->released_credits, $d[0]->reserved_count, $d[0]->remaining_credits, $d[1],
            ], $drifted),
        );

        $this->warn(count($drifted) . " of {$checked} bookings differ. 'stored < expected' = credit missing (e.g. a deleted session); 'stored > expected' = credit without a reservation. Review each; nothing was changed.");

        return self::FAILURE;
    }
}
