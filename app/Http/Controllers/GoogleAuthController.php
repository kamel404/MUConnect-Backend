<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Laravel\Socialite\Facades\Socialite;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Throwable;

class GoogleAuthController extends Controller
{
    /**
     * Redirect the user to Google's OAuth page.
     */
    public function redirect()
    {
        return Socialite::driver('google')
            ->with(['hd' => 'mu.edu.lb'])
            ->redirect();
    }

    /**
     * Handle the callback from Google.
     *
     * Instead of embedding the Sanctum token (or any sensitive data) in the
     * redirect URL — where it would be written to browser history, server
     * access logs, and HTTP Referer headers — we store everything in the
     * server-side cache behind a short-lived, single-use exchange code.
     * The frontend exchanges that code via POST /auth/google/exchange.
     */
    public function callback()
    {
        try {
            $googleUser = Socialite::driver('google')->user();

            if (!str_ends_with($googleUser->email, '@mu.edu.lb')) {
                return redirect(
                    config('app.frontend_url') . '/google-callback?error=' .
                    urlencode('Only @mu.edu.lb email addresses are allowed.')
                );
            }
        } catch (Throwable $e) {
            return redirect(
                config('app.frontend_url') . '/google-callback?error=' .
                urlencode('Google authentication failed. Please try again.')
            );
        }

        $existingUser = User::where('email', $googleUser->email)->first();

        // Single-use code valid for 2 minutes — the frontend exchanges it
        // immediately, so the window is tight by design.
        $code = Str::random(40);

        if ($existingUser) {
            $token = $existingUser->createToken('google-auth-token')->plainTextToken;

            Cache::put('oauth_exchange_' . $code, [
                'type'    => 'existing_user',
                'token'   => $token,
                'user_id' => $existingUser->id,
            ], now()->addMinutes(2));
        } else {
            $tempToken = Str::random(40);
            Cache::put('google_auth_' . $tempToken, [
                'email'     => $googleUser->email,
                'name'      => $googleUser->name,
                'google_id' => $googleUser->id,
            ], now()->addMinutes(30));

            Cache::put('oauth_exchange_' . $code, [
                'type'       => 'new_user',
                'temp_token' => $tempToken,
                'email'      => $googleUser->email,
                'name'       => $googleUser->name,
            ], now()->addMinutes(2));
        }

        // Only the opaque, single-use code goes in the URL — no token, no PII.
        return redirect(config('app.frontend_url') . '/google-callback?code=' . $code);
    }

    /**
     * Exchange the one-time OAuth code for the real token / new-user data.
     * Called by the frontend immediately after the redirect lands.
     */
    public function exchangeCode(Request $request)
    {
        $validated = $request->validate([
            'code' => 'required|string|size:40',
        ]);

        // Cache::pull atomically gets and deletes — the code is single-use.
        $data = Cache::pull('oauth_exchange_' . $validated['code']);

        if (!$data) {
            return response()->json(['message' => 'Invalid or expired OAuth code.'], 400);
        }

        if ($data['type'] === 'existing_user') {
            $user = User::with(['roles', 'faculty', 'major'])->findOrFail($data['user_id']);

            return response()->json([
                'message' => 'User authenticated successfully',
                'user'    => $user,
                'token'   => $data['token'],
            ]);
        }

        // new_user — return the temp_token so the frontend can proceed to
        // /complete-google-registration.  The temp_token only unlocks the
        // completeRegistration endpoint, it is not a Sanctum auth token.
        return response()->json([
            'message'     => 'Additional information required',
            'is_new_user' => true,
            'temp_token'  => $data['temp_token'],
            'email'       => $data['email'],
            'name'        => $data['name'],
        ]);
    }

    /**
     * Complete user registration with faculty and major information.
     */
    public function completeRegistration(Request $request)
    {
        $validated = $request->validate([
            'temp_token' => 'required|string',
            'faculty_id' => 'required|exists:faculties,id',
            'major_id'   => [
                'required',
                'exists:majors,id',
                function ($attribute, $value, $fail) use ($request) {
                    $major = \App\Models\Major::find($value);
                    if ($major && $major->faculty_id != $request->faculty_id) {
                        $fail('The selected major does not belong to the selected faculty.');
                    }
                },
            ],
            'username'   => 'required|unique:users,username',
        ]);

        $googleData = Cache::get('google_auth_' . $validated['temp_token']);

        if (!$googleData) {
            return response()->json(['message' => 'Registration session expired or invalid.'], 400);
        }

        $newUser = User::create([
            'email'             => $googleData['email'],
            'first_name'        => explode(' ', $googleData['name'])[0] ?? '',
            'last_name'         => explode(' ', $googleData['name'], 2)[1] ?? '',
            'username'          => $validated['username'],
            'faculty_id'        => $validated['faculty_id'],
            'major_id'          => $validated['major_id'],
            'password'          => bcrypt(Str::random(32)),
            'email_verified_at' => now(),
            'is_active'         => true,
        ]);

        $newUser->assignRole('student');

        Cache::forget('google_auth_' . $validated['temp_token']);

        $token = $newUser->createToken('google-auth-token')->plainTextToken;

        return response()->json([
            'message' => 'Registration completed successfully',
            'user'    => $newUser->load(['roles', 'faculty', 'major']),
            'token'   => $token,
        ]);
    }

    /**
     * Revoke the current token and log the user out.
     */
    public function logout(Request $request)
    {
        if ($request->user()) {
            $request->user()->currentAccessToken()->delete();
        }

        Auth::logout();

        return response()->json(['message' => 'Successfully logged out']);
    }
}
