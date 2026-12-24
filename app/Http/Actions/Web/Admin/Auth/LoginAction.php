<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Auth;

use App\Handlers\Admin\Auth\LoginHandler;
use App\Http\Requests\Admin\Auth\LoginRequest;
use App\Services\Log\LoggingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

final readonly class LoginAction
{
    public function __construct(
        private LoginHandler $handler,
        private LoggingService $logger,
    ) {}

    public function __invoke(LoginRequest $request): RedirectResponse
    {
        try {
            $this->handler->handle($request->toCommand());
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            $this->logger->error('Admin sign-in failed: ' . $e->getMessage(), ['exception' => $e]);

            return back()->withInput($request->only('email', 'remember'))
                ->withErrors(['email' => __('dashboard.operations_ui.auth.unavailable')]);
        }

        $request->session()->regenerate();
        // The mark of whoever used this session before would make auth.session end the new one.
        $request->session()->forget('password_hash_web');

        return redirect()->intended(route('admin.operations.index'));
    }
}
