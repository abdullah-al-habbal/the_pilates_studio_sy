<?php

// filePath: app/Http/Controllers/Api/V1/Booking/BookingController.php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Booking;

use App\Enums\Api\SuccessCodeEnum;
use App\Http\Controllers\Api\BaseApiController;
use App\Http\Requests\Api\V1\Booking\CreateBookingRequest;
use App\Http\Requests\Api\V1\Booking\ListBookingsRequest;
use App\Http\Resources\Api\V1\BookingCollection;
use App\Http\Resources\Api\V1\BookingResource;
use App\Models\Booking;
use App\Services\Booking\BookingService;
use App\Services\Booking\PendingPurchaseService;
use App\Services\Currency\PricingService;
use App\Services\Package\PackageService;
use App\Services\Validation\AssignPackageValidatorService;
use Dedoc\Scramble\Attributes\Endpoint;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Database\UniqueConstraintViolationException;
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
        private readonly PendingPurchaseService $pendingPurchases,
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

    #[Endpoint(
        'Request a package purchase',
        description: 'Creates a booking in `pending_payment`. There is no payment gateway: the booking holds no credits and no revenue until studio staff confirm the payment. A `paid_amount` that differs from the server price is rejected; it is never stored.',
    )]
    public function store(CreateBookingRequest $request): JsonResponse
    {
        $user = $request->user();
        $package = $this->packageService->findById($request->package_id);

        // The column is unique across ALL users, so a raw client key let user B replay (and read)
        // user A's booking. Namespace it by the caller; sha256 hex fits the 64-char column.
        $clientKey = $request->header('Idempotency-Key');
        $purchaseKey = $clientKey ? hash('sha256', $user->id . '|' . $clientKey) : null;

        if ($purchaseKey !== null && ($existing = Booking::query()->where('user_id', $user->id)->where('purchase_idempotency_key', $purchaseKey)->first())) {
            if ((int) $existing->package_id !== (int) $package->id) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'This idempotency key was already used for a different package.',
                ]);
            }

            return $this->created(
                new BookingResource($existing),
                SuccessCodeEnum::BOOKING_CREATED,
                'Booking created successfully.',
            );
        }

        if ($request->filled('paid_amount')) {
            // Contract kept for existing app versions: a wrong amount is an error, a right one is ignored.
            $this->assignPackageValidator->validateAndComputeAmount(
                $package->id,
                $request->filled('currency_id') ? (int) $request->input('currency_id') : $this->pricingService->getBaseCurrencyId(),
                (int) $request->input('paid_amount'),
            );
        }

        try {
            $booking = $this->pendingPurchases->request($user, $package, $purchaseKey);
        } catch (UniqueConstraintViolationException $e) {
            // A concurrent request with the same Idempotency-Key won the race: replay its booking.
            $booking = $purchaseKey !== null ? Booking::query()->where('purchase_idempotency_key', $purchaseKey)->first() : null;

            if ($booking === null) {
                throw $e;
            }
        }

        return $this->created(
            new BookingResource($booking->load('package')),
            SuccessCodeEnum::BOOKING_CREATED,
            'Purchase requested. It becomes active once the studio confirms your payment.',
        );
    }
}
