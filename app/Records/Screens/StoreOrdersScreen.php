<?php

declare(strict_types=1);

namespace App\Records\Screens;

use App\DTOs\Finance\PaymentLineDTO;
use App\DTOs\Operations\PlaceOrderDTO;
use App\Exceptions\RecordRefusedException;
use App\Handlers\Admin\Operations\CreateClientHandler;
use App\Models\CenterMerchandise;
use App\Models\Currency;
use App\Models\MerchandiseOrder;
use App\Models\Refund;
use App\Models\User;
use App\Records\Field;
use App\Records\Lookup;
use App\Records\Screen;
use App\Services\Merchandise\MerchandiseOrderService;
use App\Support\Operations\ListedPrice;
use App\Support\Time\StudioTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Sales from the store. The item, quantity and money of a recorded order never change; a refund
 * returns money (Finance).
 */
final class StoreOrdersScreen extends Screen
{
    public function key(): string
    {
        return 'store-orders';
    }

    public function group(): string
    {
        return 'sales';
    }

    public function model(): string
    {
        return MerchandiseOrder::class;
    }

    public function query(): Builder
    {
        return parent::query()->with(['merchandise', 'customer', 'currency']);
    }

    public function searchable(): array
    {
        return ['merchandise_name_snapshot->en', 'merchandise_name_snapshot->ar', 'customer.fullname', 'customer.phone_number'];
    }

    public function lookups(): array
    {
        return [
            'clients' => new Lookup(fn (): Builder => User::customers()->orderBy('fullname'), ['fullname', 'phone_number'], fn (User $user): string => $user->fullname),
            'items' => new Lookup(
                fn (): Builder => CenterMerchandise::query()->with('prices'),
                ['name'],
                fn (CenterMerchandise $item): string => $this->translated($item, 'name') . ' — ' . $this->text('item_option', [
                    'stock' => $item->stock_quantity,
                    'price' => ListedPrice::of($item) === null ? '—' : number_format(ListedPrice::of($item)) . ' ' . strtoupper((string) config('currency.base_currency')),
                ]),
            ),
        ];
    }

    public function sorts(): array
    {
        return [
            'ordered' => [$this->text('sort_date'), fn (Builder $query) => $query->latest('ordered_at')->latest('id')],
            'oldest' => [$this->common('sort_oldest'), fn (Builder $query) => $query->oldest('ordered_at')->oldest('id')],
            'item' => [$this->text('sort_item'), fn (Builder $query) => $query->orderBy('merchandise_name_snapshot->' . app()->getLocale())->orderByDesc('id')],
            'total' => [$this->text('sort_total'), fn (Builder $query) => $query->orderByDesc('paid_amount')->orderByDesc('id')],
            'person' => [$this->text('sort_person'), fn (Builder $query) => $query->orderBy(User::query()->select('fullname')->whereColumn('users.id', 'merchandise_orders.customer_id')->limit(1))->orderByDesc('id')],
            'rate' => [$this->text('sort_rate'), fn (Builder $query) => $query->orderByDesc('exchange_rate_snapshot')->orderByDesc('id')],
        ];
    }

    private function item(Model $record): string
    {
        $snapshot = $record->merchandise_name_snapshot ?? [];

        return (string) ($snapshot[app()->getLocale()] ?? $snapshot['en'] ?? $this->translated($record->merchandise, 'name') ?: '—');
    }

    private function money(Model $record, ?int $amount): string
    {
        return $amount === null ? '—' : number_format($amount) . ' ' . ($record->currency?->code ?? strtoupper((string) config('currency.base_currency')));
    }

    public function card(Model $record): array
    {
        return [
            'title' => $this->item($record) . " × {$record->quantity}",
            'subtitle' => $record->customer?->fullname ?? $this->text('walk_in'),
            'lines' => [
                [$this->text('total'), $this->money($record, (int) $record->total_price)],
                [$this->text('ordered'), $this->date($record->ordered_at, true)],
            ],
        ];
    }

    public function canCreate(): bool
    {
        return true;
    }

    public function fields(?Model $record): array
    {
        $lookups = $this->lookups();

        if ($record !== null) {
            return [
                Field::make('lookup', 'customer_id', $this->text('person'))->required()
                    ->lookup('clients', $lookups['clients'], $record->customer_id === null ? null : ['value' => (string) $record->customer_id, 'label' => (string) $record->customer?->fullname]),
                Field::make('datetime', 'ordered_at', $this->text('ordered'))->required(),
            ];
        }

        $currencies = fn () => Currency::query()->where('is_active', true)->orderBy('code')->pluck('code', 'id');

        return [
            Field::make('lookup', 'merchandise_id', $this->text('item'))->required()->lookup('items', $lookups['items']),
            Field::make('number', 'quantity', $this->text('quantity'))->required()->default(1)->rules(['integer', 'min:1']),
            Field::make('select', 'currency_id', $this->text('currency'))->required()->options($currencies)->hint($this->text('currency_hint')),
            Field::make('repeater', 'payments', $this->text('payments'))->hint($this->text('payments_hint'))->fields([
                Field::make('select', 'currency_id', $this->text('currency'))->required()->options($currencies)->rules(['distinct']),
                Field::make('number', 'amount', $this->text('amount'))->required()->rules(['integer', 'min:1']),
            ]),
            Field::make('datetime', 'ordered_at', $this->text('ordered'))->required()->default(StudioTime::now()->format('Y-m-d\TH:i')),
            Field::make('lookup', 'customer_id', $this->text('person'))->lookup('clients', $lookups['clients'])->rules(['required_without:new_fullname'])->hint($this->text('person_hint')),
            Field::make('text', 'new_fullname', $this->text('new_fullname'))->max(255)->rules(['required_with:new_phone']),
            Field::make('text', 'new_phone', $this->text('new_phone'))->max(20)->rules(['required_with:new_fullname', Rule::unique('users', 'phone_number')->whereNull('deleted_at')]),
            Field::make('email', 'new_email', $this->text('new_email'))->max(255)->rules([Rule::unique('users', 'email')->whereNull('deleted_at')]),
        ];
    }

    public function values(Model $record): array
    {
        return ['customer_id' => $record->customer_id, 'ordered_at' => $record->ordered_at === null ? null : StudioTime::local($record->ordered_at)->format('Y-m-d\TH:i')];
    }

    public function save(?Model $record, array $data, User $actor): Model
    {
        if ($record !== null) {
            $record->forceFill(['customer_id' => (int) $data['customer_id'], 'ordered_at' => StudioTime::parse($data['ordered_at'])])->save();

            return $record;
        }

        $customer = (int) ($data['customer_id'] ?? 0) ?: app(CreateClientHandler::class)->handle(
            fullname: $data['new_fullname'],
            phoneNumber: $data['new_phone'],
            email: $data['new_email'] ?? null,
            dateOfBirth: null,
            password: str()->random(32),
        )->id;
        $payments = PaymentLineDTO::listFrom($data['payments'] ?? []) ?? [];

        return app(MerchandiseOrderService::class)->placeOrder(new PlaceOrderDTO(
            customerId: $customer,
            merchandiseId: (int) $data['merchandise_id'],
            quantity: (int) $data['quantity'],
            currencyId: (int) $data['currency_id'],
            createdBy: $actor->id,
            orderedAt: StudioTime::parse($data['ordered_at']),
            payments: $payments === [] ? null : $payments,
        ));
    }

    /** Deleting an order erases its sale from the revenue figures, so money is protected. */
    public function canDelete(Model $record): bool|string
    {
        $refunded = Refund::query()
            ->whereIn('refundable_type', [MerchandiseOrder::class, $record->getTable()])
            ->where('refundable_id', $record->getKey())
            ->exists();

        if ($refunded) {
            return $this->text('delete_blocked');
        }

        return $record->paymentEntries()->exists() && ! Auth::user()?->isMainAdmin() ? $this->text('delete_paid') : true;
    }

    public function bulkActions(): array
    {
        return [];
    }

    /** Locked, so that two deletes at once cannot both put the stock back. */
    public function delete(Model $record, User $actor): void
    {
        DB::transaction(function () use ($record): void {
            $order = MerchandiseOrder::query()->lockForUpdate()->find($record->getKey());

            // A refund or a payment may have arrived since the button was offered.
            if ($order !== null && ($refusal = $this->canDelete($order)) !== true) {
                throw new RecordRefusedException((string) $refusal);
            }

            $order?->delete();
        });
    }

    public function detail(Model $record): array
    {
        return ['sections' => [
            ['title' => $this->text('details'), 'items' => [
                [$this->text('item'), $this->item($record)],
                [$this->text('quantity'), (string) $record->quantity],
                [$this->text('unit_price'), $this->money($record, $record->merchandise_unit_price_snapshot)],
                [$this->text('total'), $this->money($record, (int) $record->total_price)],
                [$this->text('paid'), $this->money($record, $record->paid_amount)],
                [$this->text('rate'), $record->exchange_rate_snapshot === null ? '—' : (string) $record->exchange_rate_snapshot],
                [$this->text('ordered'), $this->date($record->ordered_at, true)],
            ]],
            ['title' => $this->text('person'), 'items' => [
                [$this->text('person'), $record->customer?->fullname ?? $this->text('walk_in')],
                [$this->text('phone'), $record->customer?->phone_number],
            ]],
            $this->timestamps($record),
        ]];
    }
}
