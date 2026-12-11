<?php

declare(strict_types=1);

namespace App\Services\Waitlist;

use App\Services\AppSetting\AppSettingService;

/**
 * Typed access to the waitlist rows of app_settings (editable in Filament → App Settings).
 * There is no on/off row: the waitlist is always on.
 *
 * Values are normalised here because AppSettingService::get() does not convert by type today
 * (it compares the enum-cast `type` with strings, so a boolean comes back as "false").
 */
final readonly class WaitlistSettings
{
    public function __construct(
        private AppSettingService $settings,
    ) {}

    /** X: minutes each client has to claim a freed seat. */
    public function responseMinutes(): int
    {
        return max(1, $this->int('waitlist_response_minutes', 30));
    }

    public function travelBufferMinutes(): int
    {
        return max(0, $this->int('waitlist_travel_buffer_minutes', 60));
    }

    /** QA Q3. */
    public function joinRequiresCredits(): bool
    {
        return $this->bool('waitlist_join_requires_credits', true);
    }

    /** QA Q6. 0 = no limit. */
    public function maxActivePerUser(): int
    {
        return max(0, $this->int('waitlist_max_active_per_user', 5));
    }

    /** QA Q7. */
    public function allowInsideCancellationWindow(): bool
    {
        return $this->bool('waitlist_allow_inside_cancellation_window', true);
    }

    private function bool(string $key, bool $default): bool
    {
        $value = $this->settings->get($key, $default);

        return is_bool($value) ? $value : filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    private function int(string $key, int $default): int
    {
        $value = $this->settings->get($key, $default);

        return is_numeric($value) ? (int) $value : $default;
    }
}
