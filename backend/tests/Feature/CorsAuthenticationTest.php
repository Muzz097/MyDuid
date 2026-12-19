<?php

it('mengizinkan origin frontend dev pada csrf-cookie tanpa wildcard', function () {
    foreach (['http://localhost:5173', 'http://localhost:5174'] as $origin) {
        $this->withHeaders(['Origin' => $origin])
            ->get('/sanctum/csrf-cookie')
            ->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', $origin)
            ->assertHeader('Access-Control-Allow-Credentials', 'true');
    }

    $this->withHeaders(['Origin' => 'http://evil.example'])
        ->get('/sanctum/csrf-cookie')
        ->assertNoContent()
        ->assertHeaderMissing('Access-Control-Allow-Origin');
});

it('google oauth kembali ke origin frontend yang diizinkan', function () {
    config()->set('services.google.frontend_url', 'http://localhost:5173');
    config()->set('services.google.client_id', 'test-client-id');
    config()->set('services.google.client_secret', 'test-client-secret');
    config()->set('services.google.redirect', 'http://localhost:8000/auth/google/callback');

    $this->withHeaders(['Origin' => 'http://localhost:5174'])
        ->get('/auth/google/redirect?mode=login')
        ->assertRedirect();

    expect(session('google_oauth_frontend'))->toBe('http://localhost:5174');

    $this->withSession([
        'google_oauth_mode' => 'masuk',
        'google_oauth_frontend' => 'http://localhost:5174',
    ])->get('/auth/google/callback?error=access_denied')
        ->assertRedirect('http://localhost:5174/masuk?oauth_error=cancelled');

    $this->withHeaders(['Origin' => 'http://evil.example'])
        ->get('/auth/google/redirect?mode=login')
        ->assertRedirect();

    expect(session('google_oauth_frontend'))->toBeNull();

    $this->withSession([
        'google_oauth_mode' => 'masuk',
        'google_oauth_frontend' => 'http://evil.example',
    ])->get('/auth/google/callback?error=access_denied')
        ->assertRedirect('http://localhost:5173/masuk?oauth_error=cancelled');
});
