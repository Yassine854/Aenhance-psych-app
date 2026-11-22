<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Providers\RouteServiceProvider;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EmailVerificationPromptController extends Controller
{
    /**
     * Display the email verification prompt.
     */
    public function __invoke(Request $request): RedirectResponse|Response
    {
        $status = $request->session()->get('status');
        $canResend = ! $request->user()->hasVerifiedEmail();

        if (! $canResend && $status !== 'verification-link-account-mismatch') {
            return redirect()->intended(RouteServiceProvider::HOME);
        }

        return Inertia::render('Auth/VerifyEmail', [
            'status' => $status,
            'canResend' => $canResend,
        ]);
    }
}
