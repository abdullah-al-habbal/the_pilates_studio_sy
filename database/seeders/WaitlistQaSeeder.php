<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\BookingSessionStatusEnum;
use App\Enums\BookingStatusEnum;
use App\Enums\UserRoleEnum;
use App\Enums\UserStatusEnum;
use App\Enums\Waitlist\WaitlistEntryStatusEnum;
use App\Enums\Waitlist\WaitlistVacancyStatusEnum;
use App\Enums\WeekdayEnum;
use App\Models\AppNotification;
use App\Models\Booking;
use App\Models\BookingSession;
use App\Models\ClassCategory;
use App\Models\Classes;
use App\Models\ClassSession;
use App\Models\Instructor;
use App\Models\Package;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Models\WaitlistOffer;
use App\Models\WaitlistVacancy;
use App\Services\Waitlist\WaitlistSettings;
use App\Support\Time\StudioTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * QA data for every waitlist scenario. Run by hand, never part of DatabaseSeeder:
 *
 *   php artisan db:seed --class=WaitlistQaSeeder
 *
 * Idempotent: classes are titled "[QA-WL] ...", users are qa.waitlist.*@example.test (password: password).
 * A second run finds the marker class and changes nothing. To reseed, delete those classes and users first.
 * Refuses to run in production. Pushes go to real devices only if the FCM credentials are real: use test tokens.
 */
class WaitlistQaSeeder extends Seeder
{
    private const MARKER = '[QA-WL]';

    private const PASSWORD = 'password';

    /** @var list<array{string, string, string}> */
    private array $report = [];

    private int $seq = 0;

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('WaitlistQaSeeder never runs in production.');
        }

        if (Classes::query()->where('title->en', 'like', self::MARKER . '%')->exists()) {
            $this->say('Waitlist QA data already present: nothing changed.');

            return;
        }

        $day = StudioTime::now()->addDays(3);

        $queue = $this->session('normal queue', 6, $day->setTime(9, 0), fill: 6);
        foreach ([$this->client('queue.1'), $this->client('queue.2'), $this->client('queue.3')] as $client) {
            $this->waiting($queue, $client);
        }
        $this->note('Normal FIFO queue, 3 waiting (6/6 seats)', $queue, 'qa.waitlist.queue.1 .. 3');

        $full = $this->session('waitlist full', 3, $day->setTime(11, 0), fill: 3);
        foreach (range(1, 3) as $i) {
            $this->waiting($full, $this->client("full.{$i}"));
        }
        $this->note('Waitlist at capacity 3/3: join answers WAITLIST_FULL / waitlist_full', $full, 'qa.waitlist.newcomer (any client)');

        $this->pendingOffer($day->setTime(13, 0));
        $this->history($day->setTime(14, 30));
        $this->conflictPair($day->setTime(16, 0));
        $this->urgent();
        $this->windowClosed();
        $this->blockers($queue, $day);
        $this->newcomer();
        $this->notifications();

        $this->say('Waitlist QA data created. Password for every account: ' . self::PASSWORD);
        $this->command?->table(['Scenario', 'Session', 'Account'], $this->report);
    }

    private function pendingOffer(CarbonImmutable $startsAt): void
    {
        $session = $this->session('pending offer', 3, $startsAt, fill: 2);
        $holder = $this->waiting($session, $this->client('offer.holder'));
        $holder->update(['status' => WaitlistEntryStatusEnum::OFFERED->value]);
        $vacancy = WaitlistVacancy::factory()->create(['class_session_id' => $session->id]);
        WaitlistOffer::factory()->create(['vacancy_id' => $vacancy->id, 'entry_id' => $holder->id]);
        $this->waiting($session, $this->client('offer.next'));
        $this->note('Pending offer holds the free seat (accept/decline in the app); next client waits', $session, 'qa.waitlist.offer.holder, qa.waitlist.offer.next');
    }

    private function history(CarbonImmutable $startsAt): void
    {
        $session = $this->session('closed entries', 8, $startsAt, fill: 8);
        $client = $this->client('history');
        $statuses = [
            WaitlistEntryStatusEnum::OFFER_EXPIRED,
            WaitlistEntryStatusEnum::DECLINED,
            WaitlistEntryStatusEnum::LEFT,
            WaitlistEntryStatusEnum::BOOKED,
            WaitlistEntryStatusEnum::BOOKED_BY_ADMIN,
            WaitlistEntryStatusEnum::REMOVED,
            WaitlistEntryStatusEnum::CLOSED_NO_VACANCY,
            WaitlistEntryStatusEnum::CLOSED_SEAT_TO_OTHER,
            WaitlistEntryStatusEnum::SKIPPED_INELIGIBLE,
        ];
        foreach ($statuses as $status) {
            // One client per closed entry: one live entry per client and session is the only unique rule.
            $entry = WaitlistEntry::factory()->forSession($session)->forUser($client)->status($status)->create();
            if ($status === WaitlistEntryStatusEnum::OFFER_EXPIRED) {
                $vacancy = WaitlistVacancy::factory()->create(['class_session_id' => $session->id, 'status' => WaitlistVacancyStatusEnum::UNFILLED->value]);
                WaitlistOffer::factory()->expired()->create(['vacancy_id' => $vacancy->id, 'entry_id' => $entry->id]);
            }
            if ($status === WaitlistEntryStatusEnum::DECLINED) {
                $vacancy = WaitlistVacancy::factory()->create(['class_session_id' => $session->id, 'status' => WaitlistVacancyStatusEnum::UNFILLED->value]);
                WaitlistOffer::factory()->declined()->create(['vacancy_id' => $vacancy->id, 'entry_id' => $entry->id]);
            }
        }
        // A withdrawn offer sends the entry back to waiting in its place.
        $back = $this->waiting($session, $this->client('history.withdrawn'));
        $vacancy = WaitlistVacancy::factory()->create(['class_session_id' => $session->id, 'status' => WaitlistVacancyStatusEnum::WITHDRAWN->value]);
        WaitlistOffer::factory()->withdrawn()->create(['vacancy_id' => $vacancy->id, 'entry_id' => $back->id]);
        $this->note('History tab: expired, declined, left, booked, booked by admin, removed, closed, skipped, withdrawn offer', $session, 'qa.waitlist.history');
    }

    private function conflictPair(CarbonImmutable $startsAt): void
    {
        $first = $this->session('conflict A', 2, $startsAt, fill: 2);
        $second = $this->session('conflict B (overlaps A)', 2, $startsAt->addMinutes(30), fill: 2);
        $this->waiting($first, $this->client('switch'));
        $this->note('Time conflict: switch is waiting on A; joining B answers WAITLIST_TIME_CONFLICT, then replace_entry_id switches atomically', $second, 'qa.waitlist.switch (A is ' . $first->id . ')');
    }

    private function urgent(): void
    {
        $session = $this->session('urgent vacancy', 3, StudioTime::now()->addDays(2)->setTime(10, 0), fill: 2);
        WaitlistVacancy::factory()->urgent()->create(['class_session_id' => $session->id, 'required_minutes_at_open' => 99999]);
        $this->waiting($session, $this->client('urgent'));
        $this->note('Urgent vacancy: staff bell alert and Assign seat (no client offer)', $session, 'qa.waitlist.urgent');
    }

    private function windowClosed(): void
    {
        $session = $this->session('join window closed', 2, StudioTime::now()->addHours(6), fill: 2);
        $this->note('Inside 24 h: join_blocker join_window_closed (while the setting forbids it)', $session, 'qa.waitlist.newcomer');
    }

    private function blockers(ClassSession $queue, CarbonImmutable $day): void
    {
        $this->client('nocredits', credits: 0);
        $this->client('frozen', status: UserStatusEnum::FROZEN);
        User::query()->firstOrCreate(
            ['email' => $this->email('staff')],
            ['role' => UserRoleEnum::ADMIN] + $this->userAttributes('staff'),
        );

        $max = app(WaitlistSettings::class)->maxActivePerUser();
        if ($max > 0) {
            $limit = $this->client('limit');
            foreach (range(1, $max) as $i) {
                $this->waiting($this->session("limit {$i}", 2, $day->addDays(1)->setTime(6 + $i, 0), fill: 2), $limit);
            }
            $this->note("Blocker limit_reached (already on {$max} waitlists)", $queue, 'qa.waitlist.limit');
        }

        $this->note('Blocker no_credits', $queue, 'qa.waitlist.nocredits');
        $this->note('Blocker frozen', $queue, 'qa.waitlist.frozen');
        $this->note('Blocker not_customer (staff account)', $queue, 'qa.waitlist.staff');
    }

    private function newcomer(): void
    {
        $this->client('newcomer');
    }

    /** One in-app notification per waitlist type, English and Arabic, for the history client. */
    private function notifications(): void
    {
        $user = $this->client('history');
        foreach (['waitlist_offer', 'waitlist_offer_expired', 'waitlist_booked', 'waitlist_offer_withdrawn', 'waitlist_removed', 'waitlist_closed'] as $type) {
            AppNotification::query()->create([
                'user_id' => $user->id,
                'type' => $type,
                'title' => ['en' => trans("waitlist.notifications.{$type}.title", [], 'en'), 'ar' => trans("waitlist.notifications.{$type}.title", [], 'ar')],
                'message' => ['en' => trans("waitlist.notifications.{$type}.message", [], 'en'), 'ar' => trans("waitlist.notifications.{$type}.message", [], 'ar')],
                'data' => ['type' => $type],
                'read_at' => null,
            ]);
        }
        $this->note('GET /api/v1/notifications: six waitlist notifications (en/ar)', null, 'qa.waitlist.history');
    }

    // ─── Builders ────────────────────────────────────────────────────────────

    private function session(string $label, int $spots, CarbonImmutable $startsAt, int $fill): ClassSession
    {
        $class = Classes::withoutEvents(fn () => Classes::factory()->onWeekdays([WeekdayEnum::SUNDAY])->create([
            'title' => ['en' => self::MARKER . ' ' . $label, 'ar' => self::MARKER . ' ' . $label],
            'instructor_id' => Instructor::query()->inRandomOrder()->value('id') ?? Instructor::factory()->create()->id,
            'class_category_id' => ClassCategory::query()->inRandomOrder()->value('id') ?? ClassCategory::factory()->create()->id,
            'total_spots' => $spots,
        ]));

        $endsAt = $startsAt->addHour();
        $session = ClassSession::factory()->create([
            'class_id' => $class->id,
            'date' => $startsAt->format('Y-m-d'),
            'start_time' => $startsAt->format('H:i:s'),
            'end_time' => $endsAt->isSameDay($startsAt) ? $endsAt->format('H:i:s') : '23:59:59',
            'total_spots' => $spots,
        ]);

        for ($i = 0; $i < $fill; $i++) {
            $filler = $this->client('filler.' . ++$this->seq);
            BookingSession::factory()->create([
                'booking_id' => $filler->activeCreditBooking()->firstOrFail()->id,
                'class_session_id' => $session->id,
                'status' => BookingSessionStatusEnum::RESERVED->value,
            ]);
        }

        return $session;
    }

    private function waiting(ClassSession $session, User $user): WaitlistEntry
    {
        return WaitlistEntry::factory()->forSession($session)->forUser($user)->create([
            'joined_at' => now()->subMinutes(60 - ++$this->seq % 50),
        ]);
    }

    private function client(string $key, int $credits = 4, UserStatusEnum $status = UserStatusEnum::ACTIVE): User
    {
        $user = User::query()->firstOrCreate(
            ['email' => $this->email($key)],
            ['status' => $status] + $this->userAttributes($key),
        );

        if ($user->wasRecentlyCreated && $credits > 0) {
            Booking::factory()->create([
                'user_id' => $user->id,
                'package_id' => Package::query()->inRandomOrder()->value('id') ?? Package::factory()->create(['total_credits' => 8])->id,
                'total_credits' => $credits,
                'remaining_credits' => $credits,
                'status' => BookingStatusEnum::ACTIVE->value,
                'expires_at' => now()->addYear(),
            ]);
        }

        return $user;
    }

    private function email(string $key): string
    {
        return "qa.waitlist.{$key}@example.test";
    }

    /** @return array<string, mixed> */
    private function userAttributes(string $key): array
    {
        return [
            'fullname' => 'QA Waitlist ' . ucfirst(str_replace('.', ' ', $key)),
            'phone_number' => '+9639' . str_pad((string) (abs(crc32($key)) % 100000000), 8, '0', STR_PAD_LEFT),
            'password' => Hash::make(self::PASSWORD),
            'email_verified_at' => now(),
            'role' => UserRoleEnum::CUSTOMER,
            'status' => UserStatusEnum::ACTIVE,
        ];
    }

    private function note(string $scenario, ?ClassSession $session, string $accounts): void
    {
        $this->report[] = [$scenario, $session === null ? '-' : "#{$session->id} " . $session->date->format('Y-m-d') . ' ' . substr((string) $session->start_time, 0, 5), $accounts];
    }

    private function say(string $message): void
    {
        $this->command?->info($message);
    }
}
