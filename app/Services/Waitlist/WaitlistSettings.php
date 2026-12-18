<?php

declare(strict_types=1);

namespace App\Services\Waitlist;

use App\Services\AppSetting\AppSettingService;

/**
 * Typed access to the waitlist rows of app_settings (editable in Operations → Settings).
 * There is no on/off row: the waitlist is always on.
 * Missing or unreadable rows use the defaults in config/app_settings.php.
 */
final readonly class WaitlistSettings
{
    public function __construct(
        private AppSettingService $settings,
    ) {}

    /** X: minutes each client has to claim a freed seat. */
    public function responseMinutes(): int
    {
        return max(1, (int) $this->settings->value('waitlist_response_minutes'));
    }

    public function travelBufferMinutes(): int
    {
        return max(0, (int) $this->settings->value('waitlist_travel_buffer_minutes'));
    }

    /** QA Q3. */
    public function joinRequiresCredits(): bool
    {
        return (bool) $this->settings->value('waitlist_join_requires_credits');
    }

    /** QA Q6. 0 = no limit. */
    public function maxActivePerUser(): int
    {
        return max(0, (int) $this->settings->value('waitlist_max_active_per_user'));
    }

    /** QA Q7. */
    public function allowInsideCancellationWindow(): bool
    {
        return (bool) $this->settings->value('waitlist_allow_inside_cancellation_window');
    }
}
