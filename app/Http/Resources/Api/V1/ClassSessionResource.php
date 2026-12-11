<?php

// filePath: app/Http/Resources/Api/V1/ClassSessionResource.php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\ClassSession;
use App\Services\Waitlist\WaitlistService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ClassSessionResource extends JsonResource
{
    private const WAITLIST_CARDS = 'waitlist.session_cards';

    public function toArray(Request $request): array
    {
        $waitlist = $this->waitlistBlock($request);
        $bookable = (int) $waitlist['bookable_spots'];

        return [
            'id' => $this->id,
            'date' => $this->date?->toDateString(),
            'start_time' => $this->start_time,
            'end_time' => $this->end_time,
            'duration_minutes' => $this->duration_minutes,
            'total_spots' => $this->total_spots,
            'available_spots' => $bookable,
            'held_spots' => (int) $waitlist['held_spots'],
            'is_full' => $bookable <= 0,
            'status' => $this->status->value,
            'is_scheduled' => $this->isScheduled(),
            'is_past' => $this->is_past,
            'is_upcoming' => $this->is_upcoming,
            'is_available' => $this->is_available,
            'is_within_cancellation_window' => $this->is_within_cancellation_window,
            'starts_soon' => $this->starts_soon,
            'is_bookable_for_current_user' => $request->user()?->can_reserve_class && $this->is_available && $bookable > 0,
            'class' => new ClassesResource($this->whenLoaded('class')),
            'waitlist' => $waitlist,
        ];
    }

    /**
     * Computes the waitlist blocks of a whole page of sessions at once and keeps them on the
     * request, so the resources below read them instead of querying per session.
     *
     * Kept on the container's request, the one resources receive: a FormRequest injected into a
     * controller is a separate object with its own attribute bag.
     *
     * @param  iterable<ClassSession>  $sessions
     */
    public static function preloadWaitlist(iterable $sessions): void
    {
        $request = request();
        $cards = app(WaitlistService::class)->sessionCards($sessions, self::clientId());
        $request->attributes->set(self::WAITLIST_CARDS, $cards + (array) $request->attributes->get(self::WAITLIST_CARDS, []));
    }

    /**
     * Waitlist state for the session card. Class-session routes are public, so the client is read
     * from the Sanctum guard directly: $request->user() uses the default guard there.
     *
     * @return array<string, mixed>
     */
    private function waitlistBlock(Request $request): array
    {
        $id = (int) $this->id;
        $cards = $request->attributes->get(self::WAITLIST_CARDS);

        if (is_array($cards) && array_key_exists($id, $cards)) {
            return $cards[$id];
        }

        return app(WaitlistService::class)->sessionCards([$this->resource], self::clientId())[$id];
    }

    private static function clientId(): ?int
    {
        $user = auth('sanctum')->user();

        return $user !== null ? (int) $user->id : null;
    }
}
