<?php

declare(strict_types=1);

namespace App\Records\Screens;

use App\Commands\Booking\CreateBookingCommand;
use App\DTOs\Finance\PaymentLineDTO;
use App\Enums\BookingStatusEnum;
use App\Enums\Finance\PaymentDirectionEnum;
use App\Exceptions\RecordRefusedException;
use App\Handlers\Admin\Operations\CreateClientHandler;
use App\Models\Booking;
use App\Models\BookingSession;
use App\Models\Currency;
use App\Models\Package;
use App\Models\PaymentEntry;
use App\Models\User;
use App\Records\Field;
use App\Records\Lookup;
use App\Records\Screen;
use App\Services\Booking\BookingEditService;
use App\Services\Booking\BookingService;
use App\Services\Currency\PricingService;
use App\Services\Finance\Payments\PurchasePaymentService;
use App\Support\Finance\MoneyText;
use App\Support\Operations\ListedPrice;
use App\Support\Time\StudioTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Packages clients have bought. A sale always records its payment. Afterwards only the two dates can
 * change; nothing is deleted, because that would delete the money: refund or cancel instead.
 */
final class BookingsScreen extends Screen
{
    public function key(): string
    {
        return 'bookings';
    }

    public function group(): string
    {
        return 'sales';
    }

    public function model(): string
    {
        return Booking::class;
    }

    public function query(): Builder
    {
        return parent::query()->with(['user:id,fullname', 'package:id,name', 'currency', 'paymentEntries'])->withCount('bookingSessions');
    }

    public function searchable(): array
    {
        return ['id', 'user.fullname', 'package.name'];
    }

    public function filters(): array
    {
        return [
            'status' => [
                'label' => $this->text('status'),
                'options' => BookingStatusEnum::options(),
                'apply' => fn (Builder $query, string $value) => $query->where('status', $value),
            ],
            'person' => $this->personFilter(fn (Builder $query, string $value) => $query->where('user_id', $value)),
            'package' => $this->lookupFilter($this->text('package'), 'sold', fn (Builder $query, string $value) => $query->where('package_id', $value)),
            'deleted' => $this->deletedFilter(),
        ];
    }

    public function lookups(): array
    {
        return [
            'people' => $this->people(),
            'sold' => new Lookup(fn (): Builder => Package::withTrashed()->latest('id'), ['name'], fn (Package $package): string => $this->translated($package, 'name')),
            // Only those who can buy now: one running package at a time.
            'clients' => new Lookup(
                fn (): Builder => User::customers()->whereDoesntHave('bookings', fn (Builder $booking) => $booking->blockingNewPurchase())->orderBy('fullname'),
                ['fullname', 'phone_number'],
                fn (User $user): string => $user->fullname,
            ),
            'packages' => new Lookup(
                fn (): Builder => Package::query()->with('prices')->where('is_active', true),
                ['name'],
                fn (Package $package): string => $this->translated($package, 'name') . ' — ' . $this->text('package_option', [
                    'credits' => $package->total_credits,
                    'price' => MoneyText::of(ListedPrice::of($package)),
                ]),
            ),
        ];
    }

    public function sorts(): array
    {
        $by = fn (string $column, bool $descending = true) => fn (Builder $query) => $query->orderBy($column, $descending ? 'desc' : 'asc')->orderByDesc('id');

        return parent::sorts() + [
            'person' => [$this->text('sort_person'), fn (Builder $query) => $query->orderBy(User::query()->select('fullname')->whereColumn('users.id', 'bookings.user_id')->limit(1))->orderByDesc('id')],
            'expires' => [$this->text('sort_expires'), $by('expires_at', false)],
            'remaining' => [$this->text('sort_remaining'), $by('remaining_credits')],
            'total' => [$this->text('sort_total'), $by('total_credits')],
            'paid' => [$this->text('sort_paid'), $by('price_base_amount')],
            'seats' => [$this->text('sort_seats'), $by('booking_sessions_count')],
            'status' => [$this->text('status'), $by('status', false)],
        ];
    }

    private function paid(Model $record): string
    {
        // A payment split over currencies has no single amount: it is read from its ledger lines.
        // Those of a package resumed after a freeze are on the purchase it continues.
        $entries = $record->parent_booking_id === null
            ? $record->paymentEntries
            : PaymentEntry::query()->where('payable_type', PaymentEntry::TYPE_BOOKING)->whereIn('payable_id', $record->paid_amount === null ? $record->paymentChainIds() : [])->get();
        $lines = MoneyText::lines($entries->where('direction', PaymentDirectionEnum::IN));

        return $record->paid_amount === null
            ? ($lines ?: '—')
            : MoneyText::of($record->paid_amount, $record->currency);
    }

    public function card(Model $record): array
    {
        $tone = match ($record->status) {
            BookingStatusEnum::ACTIVE => 'success',
            BookingStatusEnum::FROZEN => 'info',
            BookingStatusEnum::CANCELLED => 'danger',
            default => 'muted',
        };

        return [
            'title' => $record->user?->fullname ?? "#{$record->id}",
            'subtitle' => "#{$record->id} · " . $this->translated($record->package, 'name'),
            'badges' => [[(string) $record->status->getLabel(), $tone]],
            'lines' => [
                [$this->text('remaining'), "{$record->remaining_credits} / {$record->total_credits}"],
                [$this->text('paid'), $this->paid($record)],
                [$this->text('expires'), $this->date($record->expires_at)],
            ],
        ];
    }

    /** The form's lists are not built just to know that there is a form. */
    public function canCreate(): bool
    {
        return true;
    }

    public function fields(?Model $record): array
    {
        if ($record !== null) {
            return [
                Field::make('date', 'purchased_at', $this->text('purchased'))->required(),
                Field::make('date', 'expires_at', $this->text('expires'))->hint($this->text('expires_hint')),
            ];
        }

        $lookups = $this->lookups();

        return [
            Field::make('lookup', 'user_id', $this->text('person'))->lookup('clients', $lookups['clients'])
                ->rules(['required_without:new_fullname'])->hint($this->text('person_hint')),
            Field::make('text', 'new_fullname', $this->text('new_fullname'))->max(255)->rules(['required_with:new_phone']),
            Field::make('text', 'new_phone', $this->text('new_phone'))->max(20)->rules(['required_with:new_fullname', Rule::unique('users', 'phone_number')->whereNull('deleted_at')]),
            Field::make('email', 'new_email', $this->text('new_email'))->max(255)->rules([Rule::unique('users', 'email')->whereNull('deleted_at')]),
            Field::make('password', 'new_password', $this->text('new_password'))->max(255)->rules(['min:6'])->hint($this->text('password_hint')),
            Field::make('lookup', 'package_id', $this->text('package'))->required()->lookup('packages', $lookups['packages']),
            Field::make('repeater', 'payments', $this->text('payments'))->hint($this->text('payments_hint'))->fields([
                Field::make('select', 'currency_id', $this->text('currency'))->required()->rules(['distinct'])
                    ->options(fn () => Currency::query()->where('is_active', true)->orderBy('code')->pluck('code', 'id')),
                Field::make('number', 'amount', $this->text('amount'))->required()->rules(['integer', 'min:1']),
            ]),
        ];
    }

    public function values(Model $record): array
    {
        return [
            'purchased_at' => $record->purchased_at === null ? null : StudioTime::local($record->purchased_at)->toDateString(),
            'expires_at' => $record->expires_at === null ? null : StudioTime::local($record->expires_at)->toDateString(),
        ];
    }

    public function save(?Model $record, array $data, User $actor): Model
    {
        if ($record !== null) {
            return app(BookingEditService::class)->updateDates(
                $record->id,
                Carbon::parse($data['purchased_at']),
                filled($data['expires_at'] ?? null) ? Carbon::parse($data['expires_at']) : null,
                $actor->id,
            );
        }

        $package = Package::query()->findOrFail($data['package_id']);
        $price = app(PricingService::class)->getBasePrice($package) ?? throw new RecordRefusedException($this->text('no_price'));
        $user = filled($data['user_id'] ?? null) ? User::query()->findOrFail($data['user_id']) : app(CreateClientHandler::class)->handle(
            fullname: $data['new_fullname'],
            phoneNumber: $data['new_phone'],
            email: $data['new_email'] ?? null,
            dateOfBirth: null,
            password: filled($data['new_password'] ?? null) ? $data['new_password'] : '12345678',
        );
        $payments = PaymentLineDTO::listFrom($data['payments'] ?? []) ?? [];

        return app(BookingService::class)->createFromPackage(new CreateBookingCommand(
            user: $user,
            package: $package,
            expiresAt: $package->validity_days ? StudioTime::validUntil($package->validity_days) : null,
            createdBy: $actor->id,
            afterCreate: fn (Booking $booking) => app(PurchasePaymentService::class)->record(
                $booking,
                PaymentEntry::TYPE_BOOKING,
                $price,
                $payments,
                $actor,
                $booking->purchased_at,
            ),
        ));
    }

    /** Nothing is deleted or brought back here: removing a booking removes its revenue. */
    public function allActions(Model $record): array
    {
        return [];
    }

    public function detail(Model $record): array
    {
        $total = (int) $record->total_credits;
        $used = (int) $record->used_credits;

        return [
            'sections' => [
                ['title' => $this->text('details'), 'items' => [
                    [$this->text('person'), $record->user?->fullname],
                    [$this->text('package'), $this->translated($record->package, 'name')],
                    [$this->text('status'), (string) $record->status->getLabel()],
                    [$this->text('validity'), $record->validity_days_snapshot ? $this->text('days', ['count' => $record->validity_days_snapshot]) : $this->text('unlimited')],
                    [$this->text('purchased'), $this->date($record->purchased_at)],
                    [$this->text('expires'), $this->date($record->expires_at) . ($record->expires_at?->isPast() ? ' · ' . $this->text('expired') : '')],
                    [$this->text('paid'), $this->paid($record)],
                    [$this->text('rate'), $record->exchange_rate_snapshot === null ? '—' : (string) $record->exchange_rate_snapshot],
                ]],
                ['title' => $this->text('credits'), 'items' => [
                    [$this->text('total'), (string) $total],
                    [$this->text('used'), $used . ($total > 0 ? ' (' . round($used / $total * 100) . '%)' : '')],
                    [$this->text('remaining'), (string) $record->remaining_credits],
                ]],
                $this->timestamps($record),
            ],
            'tables' => [$this->related(
                $this->text('seats_title'),
                [$this->text('session'), $this->text('status')],
                $record->bookingSessions()->with('classSession.class')->latest('id'),
                fn (BookingSession $seat): array => [
                    'cells' => [BookingSessionsScreen::sessionLabel($seat->classSession), (string) $seat->status->getLabel()],
                    'url' => "/admin/operations#booking-sessions/{$seat->id}",
                ],
                "/admin/operations#booking-sessions/booking={$record->id}",
            )],
        ];
    }
}
