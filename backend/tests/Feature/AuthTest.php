<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

uses(RefreshDatabase::class);

beforeEach(function () {
    RateLimiter::clear('login');
    $this->withHeaders(['Origin' => 'http://localhost:5173', 'Accept' => 'application/json']);
});

it('register membuat user dan 6 kategori bawaan', function () {
    $this->postJson('/api/register', [
        'name' => 'Rani', 'email' => 'rani@example.com',
        'password' => 'rahasia123', 'password_confirmation' => 'rahasia123',
    ])->assertCreated()->assertJsonPath('data.email', 'rani@example.com');

    $user = User::where('email', 'rani@example.com')->first();
    expect($user->categories()->count())->toBe(6)
        ->and($user->categories()->where('type', 'income')->count())->toBe(2);
});

it('menolak email duplikat', function () {
    User::factory()->create(['email' => 'a@example.com']);
    $this->postJson('/api/register', [
        'name' => 'X', 'email' => 'a@example.com',
        'password' => 'rahasia123', 'password_confirmation' => 'rahasia123',
    ])->assertStatus(422)->assertJsonValidationErrors('email');
});

it('login sukses lalu bisa membaca /api/user', function () {
    User::factory()->create(['email' => 'b@example.com', 'password' => 'rahasia123']);

    $this->postJson('/api/login', ['email' => 'b@example.com', 'password' => 'rahasia123'])->assertOk();
    $this->getJson('/api/user')->assertOk()->assertJsonPath('data.email', 'b@example.com');
});

it('login salah memberi 422 dengan pesan generik', function () {
    User::factory()->create(['email' => 'c@example.com', 'password' => 'rahasia123']);

    $salah = $this->postJson('/api/login', ['email' => 'c@example.com', 'password' => 'salah']);
    $takAda = $this->postJson('/api/login', ['email' => 'tidakada@example.com', 'password' => 'salah']);

    $salah->assertStatus(422);
    expect($salah->json('errors.email.0'))->toBe($takAda->json('errors.email.0'))
        ->and($salah->json('errors.email.0'))->toBe('Email atau kata sandi salah.');
});

it('/api/user butuh login', function () {
    $this->getJson('/api/user')->assertUnauthorized();
});

it('logout membuat /api/user kembali 401', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/logout')->assertNoContent();
    $this->app['auth']->forgetGuards();

    $this->getJson('/api/user')->assertUnauthorized();
});

it('rate limit memblokir percobaan ke-6', function () {
    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/login', ['email' => 'd@example.com', 'password' => 'x'])->assertStatus(422);
    }
    $this->postJson('/api/login', ['email' => 'd@example.com', 'password' => 'x'])->assertStatus(429);
});

it('login dengan remember me menyimpan remember token', function () {
    $user = User::factory()->create([
        'email' => 'remember@example.com',
        'password' => 'rahasia123',
        'remember_token' => null,
    ]);

    $this->postJson('/api/login', [
        'email' => 'remember@example.com',
        'password' => 'rahasia123',
        'remember' => true,
    ])->assertOk();

    expect($user->fresh()->remember_token)->not->toBeNull();
});

it('google oauth redirect mengembalikan oauth_error=unconfigured jika kredensial belum diatur', function () {
    config()->set('services.google.client_id', null);
    config()->set('services.google.client_secret', null);
    config()->set('services.google.frontend_url', 'http://localhost:5173');

    $this->get('/auth/google/redirect?mode=login')
        ->assertRedirect('http://localhost:5173/masuk?oauth_error=unconfigured');
});

it('google oauth redirect mengarah ke accounts.google.com dan menyimpan state', function () {
    config()->set('services.google.client_id', 'test-client-id');
    config()->set('services.google.client_secret', 'test-client-secret');
    config()->set('services.google.redirect', 'http://localhost:8000/auth/google/callback');

    $response = $this->get('/auth/google/redirect?mode=register');

    $response->assertRedirect();
    expect($response->headers->get('Location'))->toStartWith('https://accounts.google.com/o/oauth2/v2/auth')
        ->and(session('google_oauth_state'))->not->toBeEmpty()
        ->and(session('google_oauth_mode'))->toBe('daftar');
});

it('google oauth callback menangani pembatalan pengguna', function () {
    config()->set('services.google.frontend_url', 'http://localhost:5173');

    $this->withSession([
        'google_oauth_state' => 'state-123',
        'google_oauth_mode' => 'masuk',
    ])->get('/auth/google/callback?error=access_denied')
        ->assertRedirect('http://localhost:5173/masuk?oauth_error=cancelled');
});

it('google oauth callback menolak state tidak valid', function () {
    config()->set('services.google.frontend_url', 'http://localhost:5173');

    $this->withSession([
        'google_oauth_state' => 'expected-state',
        'google_oauth_mode' => 'daftar',
    ])->get('/auth/google/callback?state=wrong-state&code=auth-code')
        ->assertRedirect('http://localhost:5173/daftar?oauth_error=invalid_state');
});

it('google oauth callback membuat user baru beserta kategori bawaan dan login', function () {
    config()->set('services.google.client_id', 'test-client-id');
    config()->set('services.google.client_secret', 'test-client-secret');
    config()->set('services.google.redirect', 'http://localhost:8000/auth/google/callback');
    config()->set('services.google.frontend_url', 'http://localhost:5173');

    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'google-access-token'], 200),
        'https://www.googleapis.com/oauth2/v3/userinfo' => Http::response([
            'email' => 'Siti.Google@Example.com',
            'email_verified' => true,
            'name' => 'Siti Rahma',
        ], 200),
    ]);

    $this->withSession([
        'google_oauth_state' => 'valid-state',
        'google_oauth_mode' => 'daftar',
    ])->get('/auth/google/callback?state=valid-state&code=valid-code')
        ->assertRedirect('http://localhost:5173/');

    $user = User::where('email', 'siti.google@example.com')->first();
    expect($user)->not->toBeNull()
        ->and($user->name)->toBe('Siti Rahma')
        ->and($user->categories()->count())->toBe(6);

    $this->assertAuthenticatedAs($user, 'web');
    $this->getJson('/api/user')
        ->assertOk()
        ->assertJsonPath('data.email', 'siti.google@example.com');
});

it('google oauth callback login ke user yang sudah ada tanpa membuat duplikat', function () {
    config()->set('services.google.client_id', 'test-client-id');
    config()->set('services.google.client_secret', 'test-client-secret');
    config()->set('services.google.redirect', 'http://localhost:8000/auth/google/callback');
    config()->set('services.google.frontend_url', 'http://localhost:5173');

    $existing = User::factory()->create([
        'email' => 'budi@example.com',
        'name' => 'Budi',
    ]);

    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'google-access-token'], 200),
        'https://www.googleapis.com/oauth2/v3/userinfo' => Http::response([
            'email' => 'budi@example.com',
            'email_verified' => true,
            'name' => 'Budi Google',
        ], 200),
    ]);

    $this->withSession([
        'google_oauth_state' => 'valid-state-2',
        'google_oauth_mode' => 'masuk',
    ])->get('/auth/google/callback?state=valid-state-2&code=valid-code-2')
        ->assertRedirect('http://localhost:5173/');

    expect(User::where('email', 'budi@example.com')->count())->toBe(1);
    $this->assertAuthenticatedAs($existing, 'web');
});
