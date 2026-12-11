<?php

declare(strict_types=1);

namespace App\Services\Waitlist;

use App\Enums\UserStatusEnum;
use App\Models\ClassSession;
use App\Models\User;
use App\Models\WaitlistVacancy;
use App\Repositories\Eloquent\Language\LanguageEloquentRepository;
use App\Repositories\Eloquent\Waitlist\WaitlistVacancyEloquentRepository;
use App\Services\Log\LoggingService;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Traits\Localizable;
use Throwable;

/**
 * Alerts every active admin, in the Filament notification bell, that a seat freed too close to the
 * class for automatic offers. Each vacancy alerts once (waitlist_vacancies.urgent_notified_at).
 *
 * The text is rendered in the studio's default language (as SetLocaleMiddleware picks it), not the
 * locale of the request that freed the seat (a client cancelling with `x-locale: ar`): database
 * notifications store the rendered text. Not config('app.locale'): setLocale() overwrites it.
 */
final readonly class WaitlistAdminAlertService
{
    use Localizable;

    public function __construct(
        private WaitlistVacancyEloquentRepository $vacancies,
        private LanguageEloquentRepository $languages,
        private LoggingService $logger,
    ) {}

    public function urgentVacancy(WaitlistVacancy $vacancy): void
    {
        try {
            if (! $this->vacancies->claimUrgentNotification($vacancy->id, now())) {
                return;
            }

            /** @var ClassSession|null $session */
            $session = ClassSession::withTrashed()->with('class')->find($vacancy->class_session_id);

            if ($session === null) {
                return;
            }

            $admins = User::query()->admins()->where('status', UserStatusEnum::ACTIVE->value)->get();

            if ($admins->isEmpty()) {
                return;
            }

            $this->withLocale($this->defaultLocale(), fn () => Notification::make()
                ->danger()
                ->title(__('waitlist.admin.urgent_title'))
                ->body(__('waitlist.admin.urgent_body', [
                    'class' => $session->class?->title ?? '#' . $session->class_id,
                    'date' => $session->date?->format('M j, Y') ?? '',
                    'time' => Carbon::parse($session->start_time)->format('g:i A'),
                    'waiting' => $vacancy->waiting_count_at_open,
                ]))
                ->actions([
                    Action::make('open_scheduler')
                        ->label(__('waitlist.admin.open_scheduler'))
                        ->url('/admin/scheduler?date=' . ($session->date?->format('Y-m-d') ?? '') . '&session=' . $session->id),
                ])
                ->sendToDatabase($admins));

            $this->logger->info('[Waitlist] Urgent vacancy alert sent', [
                'vacancy_id' => $vacancy->id,
                'class_session_id' => $session->id,
                'admins' => $admins->count(),
            ]);
        } catch (Throwable $e) {
            // An alert failure must never undo the cancellation that freed the seat.
            $this->logger->error('[Waitlist] Urgent vacancy alert failed', [
                'vacancy_id' => $vacancy->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function defaultLocale(): string
    {
        return $this->languages->getDefault()?->code ?? (string) config('app.fallback_locale', 'en');
    }
}
