<?php

declare(strict_types=1);

namespace Tests\Feature\Waitlist;

use App\Enums\Waitlist\WaitlistEntryStatusEnum;
use App\Filament\Admin\Resources\Users\Pages\ViewUser;
use App\Filament\Admin\Resources\Users\RelationManagers\WaitlistEntriesRelationManager;
use App\Filament\Admin\Resources\WaitlistEntries\Pages\ListWaitlistEntries;
use App\Filament\Admin\Resources\WaitlistEntries\Pages\ViewWaitlistEntry;
use App\Models\User;
use App\Support\Time\StudioTime;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class WaitlistFilamentResourceTest extends TestCase
{
    use RefreshDatabase;
    use WaitlistFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Filament::setCurrentPanel('admin');
        $this->actingAs(User::factory()->admin()->create());
    }

    #[Test]
    public function the_list_searches_by_client_and_class_and_filters(): void
    {
        $session = $this->fullSession(1, StudioTime::now()->addDays(2)->setTime(9, 0));
        $session->class->update(['title' => ['en' => 'Reformer Basics', 'ar' => 'أساسيات الريفورمر']]);
        $nour = $this->client();
        $nour->update(['fullname' => 'Nour Haddad', 'phone_number' => '0991112223']);
        $entry = $this->waiting($session, $nour, ['added_by_admin_id' => auth()->id()]);
        $other = $this->waiting($this->fullSession(1, StudioTime::now()->addDays(9)->setTime(9, 0)));
        $closed = $this->waiting($this->fullSession(), null, ['status' => WaitlistEntryStatusEnum::LEFT->value, 'resolved_at' => now()]);

        Livewire::test(ListWaitlistEntries::class)
            ->assertCanSeeTableRecords([$entry, $other, $closed])
            ->searchTable('Nour')
            ->assertCanSeeTableRecords([$entry])
            ->assertCanNotSeeTableRecords([$other])
            ->searchTable('0991112223')
            ->assertCanSeeTableRecords([$entry])
            ->searchTable('الريفورمر')
            ->assertCanSeeTableRecords([$entry])
            ->assertCanNotSeeTableRecords([$other]);

        Livewire::test(ListWaitlistEntries::class)
            ->filterTable('live', true)
            ->assertCanSeeTableRecords([$entry, $other])
            ->assertCanNotSeeTableRecords([$closed]);

        Livewire::test(ListWaitlistEntries::class)
            ->filterTable('status', [WaitlistEntryStatusEnum::LEFT->value])
            ->assertCanSeeTableRecords([$closed])
            ->assertCanNotSeeTableRecords([$entry]);

        Livewire::test(ListWaitlistEntries::class)
            ->filterTable('added_by_admin_id', true)
            ->assertCanSeeTableRecords([$entry])
            ->assertCanNotSeeTableRecords([$other]);

        Livewire::test(ListWaitlistEntries::class)
            ->filterTable('session_date', ['from' => StudioTime::now()->addDays(5)->toDateString(), 'until' => null])
            ->assertCanSeeTableRecords([$other])
            ->assertCanNotSeeTableRecords([$entry]);

        Livewire::test(ListWaitlistEntries::class)
            ->filterTable('category', $session->class->class_category_id)
            ->assertCanSeeTableRecords([$entry])
            ->assertCanNotSeeTableRecords([$other]);
    }

    #[Test]
    public function staff_remove_a_client_from_the_list(): void
    {
        $entry = $this->waiting($this->fullSession());

        Livewire::test(ListWaitlistEntries::class)
            ->callAction(TestAction::make('remove')->table($entry))
            ->assertNotified();

        $this->assertSame(WaitlistEntryStatusEnum::REMOVED, $entry->refresh()->status);
    }

    #[Test]
    public function staff_assign_a_free_seat_and_a_refusal_is_shown_not_thrown(): void
    {
        $free = $this->waiting($this->classSessionAt(1));
        $broke = $this->waiting($this->classSessionAt(1), $this->client(0));

        Livewire::test(ListWaitlistEntries::class)
            ->assertActionHidden(TestAction::make('assign')->table($this->waiting($this->fullSession())))
            ->callAction(TestAction::make('assign')->table($free))
            ->assertNotified(__('waitlist.admin.assigned'));
        $this->assertSame(WaitlistEntryStatusEnum::BOOKED_BY_ADMIN, $free->refresh()->status);

        Livewire::test(ListWaitlistEntries::class)
            ->callAction(TestAction::make('assign')->table($broke))
            ->assertNotified(__('waitlist.admin.errors.NO_ACTIVE_BOOKING'));
        $this->assertSame(WaitlistEntryStatusEnum::WAITING, $broke->refresh()->status);
    }

    #[Test]
    public function the_view_page_and_the_client_relation_manager_render(): void
    {
        $client = $this->client();
        $entry = $this->waiting($this->fullSession(), $client);

        Livewire::test(ViewWaitlistEntry::class, ['record' => $entry->getKey()])->assertSuccessful();

        Livewire::test(WaitlistEntriesRelationManager::class, ['ownerRecord' => $client, 'pageClass' => ViewUser::class])
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$entry]);
    }
}
