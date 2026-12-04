<?php

use App\Models\Transaction;
use App\Models\User;
use App\Services\IndonesianRupiahParser;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

uses(RefreshDatabase::class);

function voiceParseAiResponse(array $overrides = []): array
{
    return array_replace([
        'transaction_type' => 'expense',
        'transaction_type_source' => 'explicit',
        'transaction_type_confidence' => 0.96,
        'merchant' => 'Kopi Kenangan',
        'merchant_source' => 'explicit',
        'merchant_confidence' => 0.9,
        'transaction_date' => null,
        'transaction_date_source' => 'missing',
        'transaction_date_confidence' => 0,
        'category_id' => null,
        'category_confidence' => 0,
        'wallet_id' => null,
        'wallet_confidence' => 0,
        'wallet_suggestion_id' => null,
        'wallet_suggestion_confidence' => 0,
    ], $overrides);
}

function fakeVoiceParseProvider(array $output): void
{
    Http::fake([
        'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.1-flash-lite:generateContent' => Http::response([
            'candidates' => [
                ['content' => ['parts' => [['text' => json_encode($output, JSON_THROW_ON_ERROR)]]]],
            ],
        ]),
    ]);
}

function voiceParseCategory(User $user, string $name = 'Makan', string $type = 'expense')
{
    return $user->categories()->create([
        'name' => $name,
        'type' => $type,
        'icon_key' => 'default',
    ]);
}

function voiceParseWallet(User $user, string $name = 'BCA')
{
    return $user->wallets()->create([
        'name' => $name,
        'type' => 'bank',
        'opening_balance' => 0,
        'icon_type' => 'preset',
        'icon_key' => 'bank',
    ]);
}

beforeEach(function () {
    Http::preventStrayRequests();
    config([
        'services.gemini.api_key' => 'test-gemini-key',
        'services.gemini.voice_parsing.model' => 'gemini-3.1-flash-lite',
        'services.gemini.voice_parsing.timeout' => 30,
        'services.gemini.voice_parsing.connect_timeout' => 10,
    ]);
    $this->withHeaders([
        'Accept' => 'application/json',
        'Origin' => 'http://localhost:5173',
    ]);
});

it('mewajibkan autentikasi dan tidak menghubungi provider untuk pengguna anonim', function () {
    $this->postJson('/api/smart-input/voice/parse', [
        'transcript' => 'Beli kopi dua puluh ribu',
    ])->assertUnauthorized();

    Http::assertNothingSent();
});

it('memvalidasi transkrip wajib dan batas panjangnya', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/smart-input/voice/parse', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('transcript');

    $this->actingAs($user)->postJson('/api/smart-input/voice/parse', [
        'transcript' => str_repeat('a', 2001),
    ])->assertUnprocessable()->assertJsonValidationErrors('transcript');

    Http::assertNothingSent();
});

it('menyusun draft pengeluaran dan mengubah nominal Bahasa Indonesia menjadi Rupiah integer', function () {
    $user = User::factory()->create();
    $category = voiceParseCategory($user);
    $wallet = voiceParseWallet($user);
    fakeVoiceParseProvider(voiceParseAiResponse([
        'category_id' => $category->id,
        'category_confidence' => 0.91,
        'wallet_id' => $wallet->id,
        'wallet_confidence' => 0.97,
    ]));

    $response = $this->actingAs($user)->postJson('/api/smart-input/voice/parse', [
        'transcript' => 'Beli kopi Kenangan dua puluh lima ribu pakai BCA hari ini',
    ]);

    $response->assertOk()
        ->assertJsonPath('data.model', 'gemini-3.1-flash-lite')
        ->assertJsonPath('data.draft.transaction_type', 'expense')
        ->assertJsonPath('data.draft.amount', 25000)
        ->assertJsonPath('data.draft.merchant', 'Kopi Kenangan')
        ->assertJsonPath('data.draft.category_id', $category->id)
        ->assertJsonPath('data.draft.category_name', 'Makan')
        ->assertJsonPath('data.draft.wallet_id', $wallet->id)
        ->assertJsonPath('data.draft.wallet_name', 'BCA')
        ->assertJsonPath('data.draft.field_status.amount.source', 'explicit')
        ->assertJsonPath('data.draft.field_status.category_id.source', 'inferred')
        ->assertJsonPath('data.draft.field_status.wallet_id.source', 'explicit')
        ->assertJsonPath('data.draft.missing_fields', [])
        ->assertJsonPath('data.draft.clarification_question', null);

    expect(Transaction::count())->toBe(0);
});

it('menyusun draft pemasukan dan membaca nominal digit dengan pemisah ribuan', function () {
    $user = User::factory()->create();
    $category = voiceParseCategory($user, 'Gaji', 'income');
    fakeVoiceParseProvider(voiceParseAiResponse([
        'transaction_type' => 'income',
        'category_id' => $category->id,
        'category_confidence' => 0.95,
    ]));

    $this->actingAs($user)->postJson('/api/smart-input/voice/parse', [
        'transcript' => 'Saya menerima gaji Rp 5.000.000 hari ini',
    ])->assertOk()
        ->assertJsonPath('data.draft.transaction_type', 'income')
        ->assertJsonPath('data.draft.amount', 5000000)
        ->assertJsonPath('data.draft.transaction_date', Carbon::now('Asia/Jakarta')->toDateString());
});

it('menghitung tanggal kemarin menurut timezone Asia Jakarta', function () {
    $this->travelTo(Carbon::parse('2026-11-29 17:30:00', 'UTC'));
    $user = User::factory()->create();
    fakeVoiceParseProvider(voiceParseAiResponse());

    $this->actingAs($user)->postJson('/api/smart-input/voice/parse', [
        'transcript' => 'Kemarin beli makan dua puluh ribu',
    ])->assertOk()
        ->assertJsonPath('data.draft.transaction_date', '2026-11-29')
        ->assertJsonPath('data.draft.field_status.transaction_date.source', 'explicit');
});

it('mengembalikan tanggal kosong bila tanggal tidak disebut', function () {
    $user = User::factory()->create();
    fakeVoiceParseProvider(voiceParseAiResponse());

    $response = $this->actingAs($user)->postJson('/api/smart-input/voice/parse', [
        'transcript' => 'Beli kopi dua puluh ribu',
    ]);

    $response->assertOk()
        ->assertJsonPath('data.draft.transaction_date', null)
        ->assertJsonPath('data.draft.field_status.transaction_date.source', 'missing')
        ->assertJsonPath('data.draft.field_status.transaction_date.confidence', 0);
});

it('menggunakan tanggal absolut yang disebut dan divalidasi model', function () {
    $user = User::factory()->create();
    fakeVoiceParseProvider(voiceParseAiResponse([
        'transaction_date' => '2026-11-28',
        'transaction_date_source' => 'explicit',
        'transaction_date_confidence' => 0.95,
    ]));

    $this->actingAs($user)->postJson('/api/smart-input/voice/parse', [
        'transcript' => 'Beli makan tanggal 28 November',
    ])->assertOk()->assertJsonPath('data.draft.transaction_date', '2026-11-28');
});

it('tidak menerima tanggal hasil tebakan ketika transkrip hanya menyebut bulan', function () {
    $user = User::factory()->create();
    fakeVoiceParseProvider(voiceParseAiResponse([
        'transaction_date' => '2026-11-28',
        'transaction_date_source' => 'inferred',
        'transaction_date_confidence' => 0.99,
    ]));

    $this->actingAs($user)->postJson('/api/smart-input/voice/parse', [
        'transcript' => 'Beli makan bulan November',
    ])->assertOk()
        ->assertJsonPath('data.draft.transaction_date', null)
        ->assertJsonPath('data.draft.field_status.transaction_date.source', 'missing');
});

it('membiarkan wallet_id kosong dan menyertakan saran bila nama dompet parsial ambigu', function () {
    $user = User::factory()->create();
    $firstWallet = voiceParseWallet($user, 'BCA');
    voiceParseWallet($user, 'BCA Digital');
    fakeVoiceParseProvider(voiceParseAiResponse([
        'wallet_id' => $firstWallet->id,
        'wallet_confidence' => 0.9,
    ]));

    $this->actingAs($user)->postJson('/api/smart-input/voice/parse', [
        'transcript' => 'Beli kopi dua puluh ribu pakai BCA',
    ])->assertOk()
        ->assertJsonPath('data.draft.wallet_id', null)
        ->assertJsonPath('data.draft.wallet_suggestion.id', $firstWallet->id)
        ->assertJsonPath('data.draft.field_status.wallet_id.source', 'missing');
});

it('memilih dompet yang cocok secara parsial hanya bila cocokannya unik', function () {
    $user = User::factory()->create();
    $wallet = voiceParseWallet($user, 'Jago Syariah');
    fakeVoiceParseProvider(voiceParseAiResponse());

    $this->actingAs($user)->postJson('/api/smart-input/voice/parse', [
        'transcript' => 'Beli kopi dua puluh ribu pakai Jago',
    ])->assertOk()
        ->assertJsonPath('data.draft.wallet_id', $wallet->id)
        ->assertJsonPath('data.draft.wallet_name', 'Jago Syariah')
        ->assertJsonPath('data.draft.field_status.wallet_id.source', 'explicit');
});

it('tidak memilih dompet tanpa penyebutan eksplisit dan tetap dapat memberi saran', function () {
    $user = User::factory()->create();
    $wallet = voiceParseWallet($user);
    fakeVoiceParseProvider(voiceParseAiResponse([
        'wallet_id' => $wallet->id,
        'wallet_confidence' => 0.99,
        'wallet_suggestion_id' => $wallet->id,
        'wallet_suggestion_confidence' => 0.82,
    ]));

    $this->actingAs($user)->postJson('/api/smart-input/voice/parse', [
        'transcript' => 'Beli kopi dua puluh ribu',
    ])->assertOk()
        ->assertJsonPath('data.draft.wallet_id', null)
        ->assertJsonPath('data.draft.wallet_name', null)
        ->assertJsonPath('data.draft.wallet_suggestion.id', $wallet->id)
        ->assertJsonPath('data.draft.field_status.wallet_id.source', 'missing')
        ->assertJsonPath('data.draft.missing_fields', fn ($fields) => in_array('wallet_id', $fields, true))
        ->assertJsonPath('data.draft.clarification_question', 'Mohon lengkapi tanggal transaksinya, kategori yang sesuai, dompet yang digunakan.');
});

it('mengembalikan draft parsial dan pertanyaan saat nominal tidak jelas atau informasi kurang', function () {
    $user = User::factory()->create();
    fakeVoiceParseProvider(voiceParseAiResponse());

    $this->actingAs($user)->postJson('/api/smart-input/voice/parse', [
        'transcript' => 'Beli kopi sekitar dua puluh ribu atau tiga puluh ribu',
    ])->assertOk()
        ->assertJsonPath('data.draft.amount', null)
        ->assertJsonPath('data.draft.field_status.amount.source', 'missing')
        ->assertJsonPath('data.draft.clarification_question', fn ($question) => is_string($question) && str_contains($question, 'nominalnya'));

    fakeVoiceParseProvider(voiceParseAiResponse([
        'merchant' => null,
        'merchant_source' => 'missing',
        'merchant_confidence' => 0,
    ]));

    $this->actingAs($user)->postJson('/api/smart-input/voice/parse', [
        'transcript' => 'Transaksi',
    ])->assertOk()
        ->assertJsonPath('data.draft.amount', null)
        ->assertJsonPath('data.draft.missing_fields', fn ($fields) => in_array('amount', $fields, true))
        ->assertJsonPath('data.draft.clarification_question', fn ($question) => is_string($question) && str_contains($question, 'nominalnya'));

    $this->assertSame(
        null,
        app(IndonesianRupiahParser::class)->parse('Bayar kopi Rp 25,5'),
    );
    $this->assertSame(
        25000,
        app(IndonesianRupiahParser::class)->parse('Beli 2 kopi seharga dua puluh lima ribu'),
    );
    $parser = app(IndonesianRupiahParser::class);
    $this->assertSame(25000, $parser->parse('Bayar dua puluh lima rebu'));
    $this->assertSame(25000, $parser->parse('Bayar 25rb'));
    $this->assertSame(25000, $parser->parse('Bayar 25k'));
    $this->assertSame(150000, $parser->parse('Bayar seratus lima puluh ribu'));
    $this->assertSame(null, $parser->parse('Bayar dua juta setengah'));
});

it('tidak menebak jenis transaksi saat konteks tidak cukup', function () {
    $user = User::factory()->create();
    fakeVoiceParseProvider(voiceParseAiResponse([
        'transaction_type' => 'expense',
        'transaction_type_source' => 'inferred',
        'transaction_type_confidence' => 0.99,
    ]));

    $this->actingAs($user)->postJson('/api/smart-input/voice/parse', [
        'transcript' => 'Tadi ada transaksi dua puluh ribu',
    ])->assertOk()
        ->assertJsonPath('data.draft.transaction_type', null)
        ->assertJsonPath('data.draft.field_status.transaction_type.source', 'missing');
});

it('membaca transfer sebagai pengeluaran dan tidak mencampur nama dompet dengan merchant', function () {
    $user = User::factory()->create();
    $jago = voiceParseWallet($user, 'Jago');
    $bca = voiceParseWallet($user, 'BCA');
    fakeVoiceParseProvider(voiceParseAiResponse([
        'merchant' => 'Jago',
        'merchant_source' => 'explicit',
        'merchant_confidence' => 0.95,
        'wallet_id' => $jago->id,
        'wallet_confidence' => 0.99,
    ]));

    $response = $this->actingAs($user)->postJson('/api/smart-input/voice/parse', [
        'transcript' => 'Transfer seratus ribu dari Jago ke BCA',
    ]);

    $response->assertOk()
        ->assertJsonPath('data.draft.transaction_type', 'expense')
        ->assertJsonPath('data.draft.amount', 100000)
        ->assertJsonPath('data.draft.merchant', null)
        ->assertJsonPath('data.draft.wallet_id', null)
        ->assertJsonPath('data.draft.wallet_suggestion.id', $jago->id);
});

it('menolak respons provider yang bukan JSON dengan error aman', function () {
    Http::fake([
        'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.1-flash-lite:generateContent' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => 'bukan json']]]]],
        ]),
    ]);
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/smart-input/voice/parse', [
        'transcript' => 'Beli kopi dua puluh ribu',
    ])->assertStatus(502)
        ->assertJsonPath('message', 'Respons layanan AI tidak valid. Silakan coba lagi.');

    expect(Transaction::count())->toBe(0);
});

it('mengembalikan error aman saat provider gagal', function () {
    Http::fake([
        'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.1-flash-lite:generateContent' => Http::response([
            'error' => ['message' => 'private provider detail'],
        ], 500),
    ]);
    $user = User::factory()->create();

    $response = $this->actingAs($user)->postJson('/api/smart-input/voice/parse', [
        'transcript' => 'Beli kopi dua puluh ribu',
    ]);

    $response->assertStatus(502)
        ->assertJsonPath('message', 'Layanan AI gagal memproses transkrip. Silakan coba lagi.');
    expect($response->json('message'))->not->toContain('private provider detail')
        ->and(Transaction::count())->toBe(0);
});

it('membedakan model Gemini tidak tersedia dan kuota habis dengan pesan aman', function (int $status, string $message, int $expectedStatus) {
    Http::fake([
        'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.1-flash-lite:generateContent' => Http::response([
            'error' => ['message' => 'private provider detail'],
        ], $status),
    ]);
    $user = User::factory()->create();

    $response = $this->actingAs($user)->postJson('/api/smart-input/voice/parse', [
        'transcript' => 'Beli kopi dua puluh ribu',
    ]);

    $response->assertStatus($expectedStatus)->assertJsonPath('message', $message);
    expect($response->getContent())->not->toContain('private provider detail')
        ->and($response->getContent())->not->toContain('test-gemini-key')
        ->and(Transaction::count())->toBe(0);
})->with([
    'model tidak tersedia' => [
        404,
        'Model Gemini tidak tersedia atau tidak valid. Administrator perlu memeriksa ID model dan akses project.',
        502,
    ],
    'kuota habis' => [
        429,
        'Kuota layanan Gemini tercapai. Administrator dapat memeriksa kuota project.',
        503,
    ],
]);

it('mengembalikan 504 ketika provider AI timeout', function () {
    Http::fake([
        'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.1-flash-lite:generateContent' => Http::failedConnection(
            'cURL error 28: Operation timed out after 30001 milliseconds',
        ),
    ]);
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/smart-input/voice/parse', [
        'transcript' => 'Beli kopi dua puluh ribu',
    ])->assertStatus(504)
        ->assertJsonPath('message', 'Layanan pemrosesan transkrip tidak merespons tepat waktu. Silakan coba lagi.');
});

it('membatasi permintaan parse menjadi lima per menit per pengguna', function () {
    $user = User::factory()->create();
    RateLimiter::clear(md5('voice-parse'.$user->id));
    fakeVoiceParseProvider(voiceParseAiResponse());

    for ($index = 0; $index < 5; $index++) {
        $this->actingAs($user)->postJson('/api/smart-input/voice/parse', [
            'transcript' => 'Beli kopi dua puluh ribu',
        ])->assertOk();
    }

    $this->actingAs($user)->postJson('/api/smart-input/voice/parse', [
        'transcript' => 'Beli kopi dua puluh ribu',
    ])->assertStatus(429);
});

it('mengisolasi kategori dan dompet antarpengguna dan memvalidasi id dari AI', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $ownCategory = voiceParseCategory($user, 'Makan');
    $ownWallet = voiceParseWallet($user, 'Tunai');
    $foreignCategory = voiceParseCategory($other);
    $foreignWallet = voiceParseWallet($other);
    fakeVoiceParseProvider(voiceParseAiResponse([
        'category_id' => $foreignCategory->id,
        'category_confidence' => 0.99,
        'wallet_id' => $foreignWallet->id,
        'wallet_confidence' => 0.99,
    ]));

    $response = $this->actingAs($user)->postJson('/api/smart-input/voice/parse', [
        'transcript' => 'Beli kopi BCA dua puluh ribu',
    ]);

    $response->assertOk()
        ->assertJsonPath('data.draft.category_id', $ownCategory->id)
        ->assertJsonPath('data.draft.category_name', 'Makan')
        ->assertJsonPath('data.draft.wallet_id', null)
        ->assertJsonPath('data.draft.wallet_name', null);
    Http::assertSent(function (ClientRequest $request) use ($ownCategory, $ownWallet, $foreignCategory, $foreignWallet) {
        $payload = $request->data();
        $input = json_decode($payload['contents'][0]['parts'][0]['text'], true);

        return $request->url() === 'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.1-flash-lite:generateContent'
            && $request->hasHeader('x-goog-api-key', 'test-gemini-key')
            && ($payload['generationConfig']['responseMimeType'] ?? null) === 'application/json'
            && array_column($input['categories'], 'id') === [$ownCategory->id]
            && array_column($input['wallets'], 'id') === [$ownWallet->id]
            && ! in_array($foreignCategory->id, array_column($input['categories'], 'id'), true)
            && ! in_array($foreignWallet->id, array_column($input['wallets'], 'id'), true)
            && ! str_contains($request->body(), 'test-gemini-key')
            && ! str_contains($request->body(), 'private');
    });
});

it('menggunakan fallback kategori deterministik hanya untuk kategori aktif milik user dengan tipe cocok', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $ownCategory = voiceParseCategory($user, 'Makan', 'expense');
    $foreignCategory = voiceParseCategory($other, 'Minum', 'expense');
    $wrongTypeCategory = voiceParseCategory($user, 'Gaji', 'income');
    fakeVoiceParseProvider(voiceParseAiResponse([
        'category_id' => $foreignCategory->id,
        'category_confidence' => 0.2,
    ]));

    $response = $this->actingAs($user)->postJson('/api/smart-input/voice/parse', [
        'transcript' => 'Beli kopi dua puluh ribu',
    ]);

    $response->assertOk()
        ->assertJsonPath('data.draft.category_id', $ownCategory->id)
        ->assertJsonPath('data.draft.category_name', 'Makan')
        ->assertJsonPath('data.draft.field_status.category_id.source', 'inferred')
        ->assertJsonPath('data.draft.field_status.category_id.confidence', 0.7);

    fakeVoiceParseProvider(voiceParseAiResponse([
        'transaction_type' => 'expense',
        'category_id' => $wrongTypeCategory->id,
        'category_confidence' => 0.99,
    ]));

    $this->actingAs($user)->postJson('/api/smart-input/voice/parse', [
        'transcript' => 'Bayar parkir dua puluh ribu',
    ])->assertOk()
        ->assertJsonPath('data.draft.category_id', null)
        ->assertJsonPath('data.draft.category_name', null);

    expect(Transaction::count())->toBe(0);
});

it('tidak mempercayai id kategori bertipe salah dan tidak pernah menyimpan transaksi', function () {
    $user = User::factory()->create();
    $expenseCategory = voiceParseCategory($user);
    fakeVoiceParseProvider(voiceParseAiResponse([
        'transaction_type' => 'income',
        'category_id' => $expenseCategory->id,
        'category_confidence' => 0.99,
    ]));

    $this->actingAs($user)->postJson('/api/smart-input/voice/parse', [
        'transcript' => 'Menerima uang dua puluh ribu',
    ])->assertOk()
        ->assertJsonPath('data.draft.category_id', null)
        ->assertJsonPath('data.draft.category_name', null);

    expect(Transaction::count())->toBe(0);
});

it('mengembalikan 503 tanpa memanggil provider jika API key tidak tersedia', function () {
    config(['services.gemini.api_key' => null]);
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/smart-input/voice/parse', [
        'transcript' => 'Beli kopi dua puluh ribu',
    ])->assertStatus(503)
        ->assertJsonPath('message', 'Layanan pemrosesan transkrip belum dikonfigurasi. Hubungi administrator.');

    Http::assertNothingSent();
});

it('memproses transkrip kopi di dompet uang darurat dengan tepat tanpa menjadikan dompet sebagai merchant', function () {
    $user = User::factory()->create();
    $category = voiceParseCategory($user, 'Makan & Minum', 'expense');
    $uangDarurat = voiceParseWallet($user, 'Uang Darurat');
    voiceParseWallet($user, 'Dompet Utama');
    voiceParseWallet($user, 'Uang Tunai');

    fakeVoiceParseProvider(voiceParseAiResponse([
        'transaction_type' => 'expense',
        'merchant' => 'Dompet Uang Darurat',
        'merchant_source' => 'explicit',
        'merchant_confidence' => 0.92,
        'category_id' => $category->id,
        'category_confidence' => 0.93,
        'wallet_id' => $uangDarurat->id,
        'wallet_confidence' => 0.98,
    ]));

    $response = $this->actingAs($user)->postJson('/api/smart-input/voice/parse', [
        'transcript' => 'Hari ini saya beli kopi Rp25.000 di dompet uang darurat.',
    ]);

    $response->assertOk()
        ->assertJsonPath('data.draft.transaction_type', 'expense')
        ->assertJsonPath('data.draft.amount', 25000)
        ->assertJsonPath('data.draft.transaction_date', Carbon::now('Asia/Jakarta')->toDateString())
        ->assertJsonPath('data.draft.wallet_id', $uangDarurat->id)
        ->assertJsonPath('data.draft.wallet_name', 'Uang Darurat')
        ->assertJsonPath('data.draft.merchant', null)
        ->assertJsonPath('data.draft.category_id', $category->id)
        ->assertJsonPath('data.draft.missing_fields', []);

    expect(Transaction::count())->toBe(0);
});

it('mengembalikan 503 saat koneksi atau SSL ke provider Gemini gagal', function () {
    Http::fake([
        'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.1-flash-lite:generateContent' => Http::failedConnection(
            'cURL error 60: SSL certificate OpenSSL verify result: unable to get local issuer certificate (20)',
        ),
    ]);
    $user = User::factory()->create();

    $response = $this->actingAs($user)->postJson('/api/smart-input/voice/parse', [
        'transcript' => 'Beli kopi dua puluh ribu',
    ]);

    $response->assertStatus(503)
        ->assertJsonPath('message', 'Layanan pemrosesan transkrip tidak dapat dihubungi. Silakan coba lagi.');
    expect($response->getContent())->not->toContain('test-gemini-key')
        ->and(Transaction::count())->toBe(0);
});

it('mengembalikan 503 dengan pesan akses ditolak saat provider mengembalikan 401 atau 403', function (int $status) {
    Http::fake([
        'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.1-flash-lite:generateContent' => Http::response([
            'error' => ['message' => 'API key not valid'],
        ], $status),
    ]);
    $user = User::factory()->create();

    $response = $this->actingAs($user)->postJson('/api/smart-input/voice/parse', [
        'transcript' => 'Beli kopi dua puluh ribu',
    ]);

    $response->assertStatus(503)
        ->assertJsonPath('message', 'Konfigurasi atau akses Gemini tidak valid. Administrator perlu memeriksa GEMINI_API_KEY dan izin project.');
    expect($response->getContent())->not->toContain('API key not valid')
        ->and($response->getContent())->not->toContain('test-gemini-key')
        ->and(Transaction::count())->toBe(0);
})->with([401, 403]);
