<?php

declare(strict_types=1);

namespace App\Records\Screens;

use App\Enums\UserRoleEnum;
use App\Enums\UserStatusEnum;
use App\Exceptions\RecordRefusedException;
use App\Models\AppNotification;
use App\Models\Booking;
use App\Models\BookingSession;
use App\Models\ClubExpense;
use App\Models\MerchandiseOrder;
use App\Models\Refund;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Records\Field;
use App\Records\Screen;
use App\Support\Finance\MoneyText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** Every account: clients and staff. */
final class UsersScreen extends Screen
{
    public function key(): string
    {
        return 'users';
    }

    public function group(): string
    {
        return 'people';
    }

    public function model(): string
    {
        return User::class;
    }

    public function searchable(): array
    {
        return ['fullname', 'phone_number', 'email'];
    }

    private function role(UserRoleEnum $role): string
    {
        return $this->text("roles.{$role->value}");
    }

    private function status(UserStatusEnum $status): string
    {
        return $this->text("statuses.{$status->value}");
    }

    public function filters(): array
    {
        return [
            'role' => [
                'label' => $this->text('role'),
                'options' => collect(UserRoleEnum::cases())->mapWithKeys(fn (UserRoleEnum $role): array => [$role->value => $this->role($role)])->all(),
                'apply' => fn (Builder $query, string $value) => $query->where('role', $value),
            ],
            'status' => [
                'label' => $this->text('status'),
                'options' => collect(UserStatusEnum::cases())->mapWithKeys(fn (UserStatusEnum $status): array => [$status->value => $this->status($status)])->all(),
                'apply' => fn (Builder $query, string $value) => $query->where('status', $value),
            ],
            'deleted' => $this->deletedFilter(),
        ];
    }

    public function sorts(): array
    {
        $by = fn (string $column) => fn (Builder $query) => $query->orderByDesc($column)->orderByDesc('id');

        return parent::sorts() + [
            'name' => [$this->text('sort_name'), fn (Builder $query) => $query->orderBy('fullname')->orderBy('id')],
            'birthday' => [$this->text('birthday'), $by('date_of_birth')],
            'verified' => [$this->text('sort_verified'), $by('email_verified_at')],
            'deactivated' => [$this->text('sort_deactivated'), $by('deactivated_at')],
            'updated' => [$this->text('sort_updated'), $by('updated_at')],
        ];
    }

    public function card(Model $record): array
    {
        return [
            'title' => $record->fullname,
            'subtitle' => $record->email,
            'badges' => [
                [$this->role($record->role), $record->isCustomer() ? 'muted' : 'info'],
                [$this->status($record->status), $record->isActive() ? 'success' : 'warning'],
            ],
            'lines' => [[$this->text('phone'), (string) $record->phone_number]],
        ];
    }

    /** Only a main admin touches a main admin's account. */
    private function protectedAccount(Model $record): bool
    {
        return $record->isMainAdmin() && ! Auth::user()?->isMainAdmin();
    }

    public function canCreate(): bool
    {
        return true;
    }

    public function canEdit(Model $record): bool
    {
        return ! $this->trashed($record) && ! $this->protectedAccount($record);
    }

    public function fields(?Model $record): array
    {
        $roles = [UserRoleEnum::CUSTOMER, UserRoleEnum::ADMIN];

        if ($record?->isMainAdmin()) {
            $roles = [UserRoleEnum::MAIN_ADMIN, ...$roles];
        }

        $unique = fn (string $column) => Rule::unique('users', $column)->where('is_active', 1)->ignore($record?->getKey());

        return [
            Field::make('text', 'fullname', $this->text('name'))->required()->max(255),
            Field::make('text', 'phone_number', $this->text('phone'))->required()->max(20)->rules([$unique('phone_number')]),
            Field::make('email', 'email', $this->text('email'))->max(255)->rules([$unique('email')]),
            Field::make('password', 'password', $this->text('password'))->required($record === null)->max(255)->rules(['min:6'])
                ->hint($record === null ? null : $this->text('password_hint')),
            Field::make('date', 'date_of_birth', $this->text('birthday')),
            Field::make('select', 'role', $this->text('role'))->required()->default(UserRoleEnum::CUSTOMER->value)
                ->options(collect($roles)->mapWithKeys(fn (UserRoleEnum $role): array => [$role->value => $this->role($role)])),
            Field::make('select', 'status', $this->text('status'))->required()->default(UserStatusEnum::ACTIVE->value)
                ->options(collect(UserStatusEnum::cases())->mapWithKeys(fn (UserStatusEnum $status): array => [$status->value => $this->status($status)])),
            Field::make('toggle', 'allow_notifications', $this->text('notifications'))->default(true),
        ];
    }

    public function save(?Model $record, array $data, User $actor): Model
    {
        // Locking yourself out cannot be undone from here.
        if ($record?->is($actor) && ($data['role'] !== $actor->role->value || $data['status'] !== UserStatusEnum::ACTIVE->value)) {
            throw new RecordRefusedException($this->text('own_access'));
        }

        $notify = (bool) $data['allow_notifications'];
        unset($data['allow_notifications']);

        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }

        $record ??= new User;
        $this->fill($record, array_filter($this->fields($record->exists ? $record : null), fn (Field $field): bool => $field->name !== 'allow_notifications'), $data);
        $record->save();
        $record->settings()->updateOrCreate([], ['allow_notifications' => $notify]);

        // The signed-in admin's own new password must reach their session, or the next request signs them out.
        if ($record->is($actor)) {
            $actor->refresh();
        }

        return $record->unsetRelation('settings');
    }

    public function canDelete(Model $record): bool|string
    {
        if ($record->is(Auth::user())) {
            return $this->text('delete_self');
        }

        return $record->isMainAdmin() ? $this->text('delete_main_admin') : true;
    }

    /** Removing an account for good would take its money records with it. */
    public function canForceDelete(Model $record): bool|string
    {
        $may = $this->canDelete($record);

        if ($may !== true) {
            return $may;
        }

        $has = Booking::query()->withoutGlobalScopes()->where('user_id', $record->getKey())->exists()
            || MerchandiseOrder::query()->where('customer_id', $record->getKey())->exists()
            || Refund::query()->where('user_id', $record->getKey())->orWhere('refunded_by', $record->getKey())->exists()
            || ClubExpense::query()->withoutGlobalScopes()->where('recorded_by', $record->getKey())->exists();

        return $has ? $this->text('force_blocked') : true;
    }

    public function restore(Model $record, User $actor): void
    {
        $taken = User::query()->where(fn (Builder $query) => $query->where('phone_number', $record->phone_number)
            ->when($record->email, fn (Builder $query, string $email) => $query->orWhere('email', $email)))->exists();

        if ($taken) {
            throw new RecordRefusedException($this->text('restore_taken'));
        }

        parent::restore($record, $actor);
    }

    /** A seat holds "missed" from the start: it means something once the class is over and somebody recorded it. */
    private function attendance(BookingSession $seat): string
    {
        return match (true) {
            ! $seat->isReserved() => '—',
            $seat->hasRecordedAttendance() => $this->text("attendance_values.{$seat->attendance_status->value}"),
            $seat->classSession?->is_past === true => $this->text('attendance_values.unmarked'),
            default => '—',
        };
    }

    /** What was given back, in the currencies it was given back in. */
    private function refunded(Refund $refund): string
    {
        return MoneyText::lines($refund->paymentEntries) ?: MoneyText::of($refund->amount, $refund->currency);
    }

    private function tables(User $user): array
    {
        $all = fn (string $screen): string => "/admin/operations#{$screen}/person={$user->id}";

        return [
            $this->related(
                $this->text('bookings'),
                [$this->text('package'), $this->text('remaining'), $this->text('status'), $this->text('date')],
                $user->bookings()->with('package')->latest('purchased_at')->latest('id'),
                fn (Booking $booking): array => [
                    'cells' => [$this->translated($booking->package, 'name'), "{$booking->remaining_credits} / {$booking->total_credits}", (string) $booking->status->getLabel(), $this->date($booking->purchased_at ?? $booking->created_at)],
                    'url' => "/admin/operations#bookings/{$booking->id}",
                ],
                $all('bookings'),
            ),
            $this->related(
                $this->text('seats'),
                [$this->text('class'), $this->text('status'), $this->text('attendance')],
                $user->bookingSessions()->with('classSession.class')->latest('booking_sessions.id'),
                fn (BookingSession $seat): array => [
                    'cells' => [BookingSessionsScreen::sessionLabel($seat->classSession), (string) $seat->status->getLabel(), $this->attendance($seat)],
                    'url' => "/admin/operations#booking-sessions/{$seat->id}",
                ],
                $all('booking-sessions'),
            ),
            $this->related(
                $this->text('orders'),
                [$this->text('item'), $this->text('quantity'), $this->text('total'), $this->text('date')],
                $user->merchandiseOrders()->with('currency')->latest('ordered_at'),
                fn (MerchandiseOrder $order): array => [
                    'cells' => [(string) ($order->merchandise_name_snapshot[app()->getLocale()] ?? $order->merchandise_name_snapshot['en'] ?? '—'), (string) $order->quantity, MoneyText::of((int) $order->total_price, $order->currency), $this->date($order->ordered_at)],
                    'url' => "/admin/operations#store-orders/{$order->id}",
                ],
                $all('store-orders'),
            ),
            $this->related(
                $this->text('refunds'),
                [$this->text('item'), $this->text('amount'), $this->text('notes'), $this->text('refunded_by'), $this->text('date')],
                $user->refunds()->with(['refundedBy', 'paymentEntries'])->latest('id'),
                fn (Refund $refund): array => [
                    'cells' => [$refund->refundable_title, $this->refunded($refund), (string) $refund->reason, (string) $refund->refundedBy?->fullname, $this->date($refund->refunded_at, true)],
                ],
            ),
            $this->related(
                $this->text('waitlist'),
                [$this->text('class'), $this->text('status'), $this->text('date')],
                $user->waitlistEntries()->with('classSession.class')->latest('joined_at'),
                fn (WaitlistEntry $entry): array => [
                    'cells' => [BookingSessionsScreen::sessionLabel($entry->classSession), $entry->status->getLabel(), $this->date($entry->joined_at, true)],
                    'url' => "/admin/operations#waitlist/{$entry->id}",
                ],
                $all('waitlist'),
            ),
            $this->related(
                $this->text('app_notifications'),
                [$this->text('title_column'), $this->text('read'), $this->text('date')],
                $user->appNotifications()->latest(),
                fn (AppNotification $sent): array => [
                    'cells' => [$this->translated($sent, 'title'), $this->common($sent->read_at ? 'yes' : 'no'), $this->date($sent->created_at, true)],
                    'url' => "/admin/operations#sent-notifications/{$sent->id}",
                ],
                $all('sent-notifications'),
            ),
            ...($user->isCustomer() ? [] : [$this->related(
                $this->text('expenses'),
                [$this->text('category'), $this->text('amount'), $this->text('notes'), $this->text('date')],
                $user->expenses()->with(['category', 'currency'])->latest(),
                fn (ClubExpense $expense): array => [
                    'cells' => [(string) ($expense->category?->name ?? '—'), MoneyText::of($expense->amount, $expense->currency), (string) $expense->notes, $this->date($expense->expense_date ?? $expense->created_at)],
                ],
            )]),
        ];
    }

    /** The name is the title, and how many bookings, orders… there are is written on each of the lists. */
    public function detail(Model $record): array
    {
        $yes = fn (mixed $value): string => $this->common($value ? 'yes' : 'no');
        $seats = fn (): HasManyThrough => $record->bookingSessions();

        return [
            'sections' => [
                ['title' => $this->text('account'), 'items' => [
                    [$this->text('role'), $this->role($record->role)],
                    [$this->text('status'), $this->status($record->status)],
                    [$this->text('phone'), $record->phone_number],
                    [$this->text('email'), $record->email],
                    // Why this account cannot do what others can, only when that is so.
                    ...($record->deactivated_at === null ? [] : [[$this->text('deactivated_at'), $this->date($record->deactivated_at, true)]]),
                    ...($record->frozen_at === null ? [] : [
                        [$this->text('frozen_at'), $this->date($record->frozen_at, true)],
                        [$this->text('freeze_reason'), $record->freeze_reason],
                    ]),
                ]],
                ...($record->isCustomer() ? [['title' => $this->text('summary'), 'items' => [
                    [$this->text('credits_left'), (string) $record->total_remaining_credits],
                    [$this->text('attended'), (string) $seats()->attended()->count()],
                    [$this->text('missed'), (string) $seats()->markedMissed()->count()],
                    [$this->text('unmarked'), (string) $seats()->unmarked()->count()],
                ]]] : []),
                ['title' => $this->text('audit'), 'folded' => true, 'items' => [
                    [$this->text('number'), (string) $record->id],
                    [$this->text('birthday'), $this->date($record->date_of_birth)],
                    [$this->text('verified_at'), $this->date($record->email_verified_at, true)],
                    [$this->text('notifications'), $yes($record->allow_notifications)],
                    [$this->text('language'), $record->settings?->preferredLanguage?->name ?? $this->text('default_language')],
                    ...($record->isCustomer() ? [
                        [$this->text('has_active_booking'), $yes($record->has_active_booking)],
                        [$this->text('can_buy'), $yes($record->can_book_new_package)],
                        [$this->text('can_reserve'), $yes($record->can_reserve_class)],
                    ] : []),
                    [$this->text('otp_expires'), $this->date($record->otp_expires_at, true)],
                    [$this->text('device'), $record->fcm_token === null ? '—' : str($record->fcm_token)->limit(30)->toString()],
                    [$this->text('deleted_by'), $record->deletedBy?->fullname],
                    ...$this->timestamps($record)['items'],
                ]],
            ],
            'tables' => $this->tables($record),
        ];
    }
}
