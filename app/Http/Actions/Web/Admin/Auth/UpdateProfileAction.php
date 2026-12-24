<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Auth;

use App\Handlers\Admin\Auth\UpdateProfileHandler;
use App\Http\Requests\Admin\Auth\UpdateProfileRequest;
use App\Services\Log\LoggingService;
use Illuminate\Http\RedirectResponse;

final readonly class UpdateProfileAction
{
    public function __construct(
        private UpdateProfileHandler $handler,
        private LoggingService $logger,
    ) {}

    public function __invoke(UpdateProfileRequest $request): RedirectResponse
    {
        try {
            $this->handler->handle($request->toCommand());
        } catch (\Throwable $e) {
            $this->logger->error('Admin profile update failed: ' . $e->getMessage(), ['exception' => $e]);

            return back()->withInput($request->only('fullname', 'email'))
                ->withErrors(['form' => __('dashboard.operations_ui.profile.failed')]);
        }

        return redirect()->route('admin.profile')->with('status', __('dashboard.operations_ui.profile.saved'));
    }
}
