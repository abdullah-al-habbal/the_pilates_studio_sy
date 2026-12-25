<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Operations\Schedule;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** An address of the former scheduler panel leads to the same day, filters, class and tab of the Schedule screen. */
final readonly class OpenOldSchedulerAddressAction
{
    public function __invoke(Request $request, string $path = ''): RedirectResponse
    {
        $number = static fn (mixed $value): ?string => is_string($value) && preg_match('/^[1-9]\d{0,17}$/', $value) === 1 ? $value : null;
        $date = $request->query('date');
        $day = is_string($date) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts) === 1 && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $date : null;

        $list = http_build_query(array_filter([
            'date' => $day,
            'page' => $number($request->query('page')),
            'instructor_id' => $number($request->query('instructor_id')),
            'category_id' => $number($request->query('category_id')),
        ]));
        $session = $number($request->query('session')) ?? (preg_match('#^sessions/(\d+)#', $path, $found) === 1 ? $number($found[1]) : null);
        $tab = ['waitlist' => 'tab=waitlist', 'walkin' => 'walkin'][$session ? (string) $request->string('tab') : ''] ?? null;

        return redirect()->to(route('admin.operations.index') . '#' . implode('/', array_filter(['schedule', $list, $session, $tab])));
    }
}
