<?php

namespace App\Http\Controllers\Auth;

use App\Actions\SeedDefaultCategories;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class GoogleAuthController extends Controller
{
    private const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const USERINFO_URL = 'https://www.googleapis.com/oauth2/v3/userinfo';

    private ?string $frontendBaseUrl = null;

    public function redirect(Request $request): RedirectResponse
    {
        $mode = $request->query('mode') === 'register' ? 'daftar' : 'masuk';
        $frontendOrigin = $this->resolveFrontendOrigin($request);
        $this->frontendBaseUrl = $frontendOrigin;
        $request->session()->put('google_oauth_frontend', $frontendOrigin);

        if (! $this->isConfigured()) {
            return $this->redirectToFrontend($mode, ['oauth_error' => 'unconfigured']);
        }

        $state = Str::random(40);
        $request->session()->put('google_oauth_state', $state);
        $request->session()->put('google_oauth_mode', $mode);

        $query = http_build_query([
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => config('services.google.redirect'),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'access_type' => 'online',
            'prompt' => 'select_account',
        ]);

        return redirect()->away(self::AUTH_URL.'?'.$query);
    }

    public function callback(Request $request, SeedDefaultCategories $seed): RedirectResponse
    {
        $mode = $request->session()->pull('google_oauth_mode', 'masuk');
        $modePath = $mode === 'daftar' ? 'daftar' : 'masuk';
        $storedFrontend = trim((string) $request->session()->pull('google_oauth_frontend', ''));
        $this->frontendBaseUrl = $storedFrontend !== '' && $this->isAllowedFrontendOrigin($storedFrontend)
            ? $storedFrontend
            : null;

        if ($request->filled('error')) {
            $request->session()->forget('google_oauth_state');
            $errorCode = $request->query('error') === 'access_denied' ? 'cancelled' : 'failed';

            return $this->redirectToFrontend($modePath, ['oauth_error' => $errorCode]);
        }

        $expectedState = (string) $request->session()->pull('google_oauth_state', '');
        $actualState = (string) $request->query('state', '');
        $code = (string) $request->query('code', '');

        if ($expectedState === '' || $actualState === '' || ! hash_equals($expectedState, $actualState) || $code === '') {
            return $this->redirectToFrontend($modePath, ['oauth_error' => 'invalid_state']);
        }

        if (! $this->isConfigured()) {
            return $this->redirectToFrontend($modePath, ['oauth_error' => 'unconfigured']);
        }

        try {
            $tokenResponse = Http::asForm()
                ->timeout(15)
                ->post(self::TOKEN_URL, [
                    'code' => $code,
                    'client_id' => config('services.google.client_id'),
                    'client_secret' => config('services.google.client_secret'),
                    'redirect_uri' => config('services.google.redirect'),
                    'grant_type' => 'authorization_code',
                ]);

            if (! $tokenResponse->successful()) {
                return $this->redirectToFrontend($modePath, ['oauth_error' => 'failed']);
            }

            $accessToken = (string) $tokenResponse->json('access_token', '');
            if ($accessToken === '') {
                return $this->redirectToFrontend($modePath, ['oauth_error' => 'failed']);
            }

            $userInfoResponse = Http::withToken($accessToken)
                ->timeout(15)
                ->get(self::USERINFO_URL);

            if (! $userInfoResponse->successful()) {
                return $this->redirectToFrontend($modePath, ['oauth_error' => 'failed']);
            }

            $profile = $userInfoResponse->json();
            $email = isset($profile['email']) ? Str::lower(trim((string) $profile['email'])) : '';
            $emailVerified = (bool) ($profile['email_verified'] ?? false);
            $name = trim((string) ($profile['name'] ?? ''));

            if ($email === '' || ! $emailVerified) {
                return $this->redirectToFrontend($modePath, ['oauth_error' => 'unverified_email']);
            }

            $user = DB::transaction(function () use ($email, $name, $seed) {
                $existing = User::query()
                    ->whereRaw('LOWER(email) = ?', [$email])
                    ->first();

                if ($existing) {
                    if ($existing->email_verified_at === null) {
                        $existing->forceFill(['email_verified_at' => now()])->save();
                    }

                    return $existing;
                }

                $displayName = $name !== '' ? Str::limit($name, 100, '') : Str::before($email, '@');

                $created = User::create([
                    'name' => $displayName,
                    'email' => $email,
                    'password' => Str::random(32),
                ]);

                $created->forceFill(['email_verified_at' => now()])->save();
                $seed($created);

                return $created;
            });

            Auth::guard('web')->login($user, true);
            $request->session()->regenerate();

            return redirect()->away($this->frontendBaseUrl().'/');
        } catch (Throwable) {
            return $this->redirectToFrontend($modePath, ['oauth_error' => 'failed']);
        }
    }

    private function isConfigured(): bool
    {
        return filled(config('services.google.client_id'))
            && filled(config('services.google.client_secret'))
            && filled(config('services.google.redirect'));
    }

    private function resolveFrontendOrigin(Request $request): ?string
    {
        $referer = (string) ($request->headers->get('referer') ?: $request->headers->get('origin'));
        if ($referer === '') {
            return null;
        }

        $parts = parse_url($referer);
        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }

        $origin = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');

        return $this->isAllowedFrontendOrigin($origin) ? rtrim($origin, '/') : null;
    }

    private function isAllowedFrontendOrigin(string $origin): bool
    {
        $allowed = array_map(
            static fn (string $url): string => rtrim(trim($url), '/'),
            (array) config('cors.allowed_origins', []),
        );

        return in_array(rtrim($origin, '/'), $allowed, true);
    }

    private function frontendBaseUrl(): string
    {
        return $this->frontendBaseUrl
            ?? rtrim((string) config('services.google.frontend_url', 'http://localhost:5173'), '/');
    }

    private function redirectToFrontend(string $path, array $query = []): RedirectResponse
    {
        $url = $this->frontendBaseUrl().'/'.ltrim($path, '/');
        if ($query !== []) {
            $url .= '?'.http_build_query($query);
        }

        return redirect()->away($url);
    }
}
