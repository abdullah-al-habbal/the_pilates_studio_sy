<?php

// filePath: app/Http/Controllers/Api/V1/Booking/BookingController.php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Booking;

use App\Commands\Booking\CreateBookingCommand;
use App\Enums\Api\SuccessCodeEnum;
use App\Exceptions\FinancialRuleException;
use App\Http\Controllers\Api\BaseApiController;
use App\Http\Requests\Api\V1\Booking\CreateBookingRequest;
use App\Http\Requests\Api\V1\Booking\ListBookingsRequest;
use App\Http\Resources\Api\V1\BookingCollection;
use App\Http\Resources\Api\V1\BookingResource;
use App\Models\Booking;
use App\Models\PaymentEntry;
use App\Services\Booking\BookingService;
use App\Services\Currency\PricingService;
use App\Services\Finance\Payments\PurchasePaymentService;
use App\Services\Package\PackageService;
use App\Services\Validation\AssignPackageValidatorService;
use Dedoc\Scramble\Attributes\Endpoint;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

#[Group('Bookings')]
class BookingController extends BaseApiController
{
    public function __construct(
        private readonly BookingService $bookingService,
        private readonly PackageService $packageService,
        private readonly PricingService $pricingService,
        private readonly AssignPackageValidatorService $assignPackageValidator,
        private readonly PurchasePaymentService $purchasePayments,
    ) {}

    #[Endpoint('List bookings', description: 'Returns a paginated list of user bookings.')]
    public function index(ListBookingsRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $bookings = $this->bookingService->listUserBookings($request->user()->id, $filters);

        return $this->success(new BookingCollection($bookings));
    }

    #[Endpoint('Get booking by ID', description: 'Returns a booking by its ID.')]
    public function show(Request $request, int $id): JsonResponse
    {
        Log::info('BookingController@show called', ['user_id' => $request->user()?->id, 'id' => $id]);

        try {
            $booking = $this->bookingService->findByUser($request->user()->id, $id);

            return $this->success(new BookingResource($booking));
        } catch (\Throwable $e) {
            Log::error('BookingController@show exception', [
                'class' => get_class($e),
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            throw $e;
        }
    }

    #[Endpoint('Create a new booking (purchase a package)')]
    public function store(CreateBookingRequest $request): JsonResponse
    {
        $user = $request->user();
        $package = $this->packageService->findById($request->package_id);

        $currencyId = $request->filled('currency_id')
            ? (int) $request->input('currency_id')
            : $this->pricingService->getBaseCurrencyId();

        $purchaseKey = $request->header('Idempotency-Key') ?: null;

        if ($purchaseKey !== null && ($existing = Booking::query()->where('purchase_idempotency_key', $purchaseKey)->first())) {
            return $this->created(
                new BookingResource($existing),
                SuccessCodeEnum::BOOKING_CREATED,
                'Booking created successfully.',
            );
        }

        try {
            if (config('payments.split_enabled')) {
                // Customers pay in one currency here; the converted amount must be exactly whole.
                // Customers can never send rates or override anything (no rate fields are read).
                $basePrice = $this->pricingService->getBasePrice($package);

                if ($basePrice === null) {
                    throw ValidationException::withMessages(['package_id' => 'This package has no base price configured.']);
                }

                $booking = $this->bookingService->createFromPackage(new CreateBookingCommand(
                    user: $user,
                    package: $package,
                    afterCreate: fn (Booking $created) => $this->purchasePayments->recordSingleCurrency(
                        $created,
                        PaymentEntry::TYPE_BOOKING,
                        $basePrice,
                        $currencyId,
                        $user,
                        $created->purchased_at,
                        $purchaseKey,
                    ),
                ));
            } else {
                $paidAmount = $this->assignPackageValidator->validateAndComputeAmount(
                    $package->id,
                    $currencyId,
                    $request->filled('paid_amount') ? (int) $request->input('paid_amount') : null,
                );

                $booking = $this->bookingService->createFromPackage(new CreateBookingCommand(
                    user: $user,
                    package: $package,
                    currencyId: $currencyId,
                    paidAmount: $paidAmount,
                    exchangeRateSnapshot: $this->pricingService->getExchangeRateForSnapshot($currencyId),
                    afterCreate: fn (Booking $created) => $this->purchasePayments->recordUnvalidatedSingleLine(
                        $created,
                        PaymentEntry::TYPE_BOOKING,
                        (int) $this->pricingService->getBasePrice($package),
                        $currencyId,
                        $paidAmount,
                        $user,
                        $created->purchased_at,
                        $purchaseKey,
                    ),
                ));
            }
        } catch (FinancialRuleException $e) {
            return $this->error($e->errorCode, $e->getMessage(), 422, $e->context ?: null);
        }

        return $this->created(
            new BookingResource($booking),
            SuccessCodeEnum::BOOKING_CREATED,
            'Booking created successfully.',
        );
    }
}
