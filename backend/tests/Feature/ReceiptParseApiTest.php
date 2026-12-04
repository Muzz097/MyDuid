<?php

use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function receiptImageUpload(): UploadedFile
{
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lS8AAAAASUVORK5CYII=', true);

    return UploadedFile::fake()
        ->createWithContent('receipt.png', $png)
        ->mimeType('image/png');
}

function receiptAiResponse(array $overrides = []): array
{
    return array_replace([
        'transaction_type' => 'expense',
        'transaction_type_source' => 'explicit',
        'transaction_type_confidence' => 0.95,
        'merchant' => 'Kedai Kopi',
        'merchant_source' => 'explicit',
        'merchant_confidence' => 0.9,
        'transaction_date' => '2026-11-30',
        'transaction_date_confidence' => 0.9,
        'amount_text' => 'Rp 25.000',
        'amount_confidence' => 0.95,
        'tax_text' => null,
        'tax_confidence' => 0,
        'line_items' => [],
        'category_id' => null,
        'category_confidence' => 0,
        'wallet_id' => null,
        'wallet_confidence' => 0,
        'wallet_suggestion_id' => null,
        'wallet_suggestion_confidence' => 0,
    ], $overrides);
}

function fakeReceiptGemini(array $output, int $status = 200): void
{
    Http::fake([
        'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.1-flash-lite:generateContent' => Http::response([
            'candidates' => [
                ['content' => ['parts' => [['text' => json_encode($output, JSON_THROW_ON_ERROR)]]]],
            ],
        ], $status),
    ]);
}

beforeEach(function () {
    Http::preventStrayRequests();
    config([
        'services.gemini.api_key' => 'test-gemini-key',
        'services.gemini.receipt_parsing.model' => 'gemini-3.1-flash-lite',
        'services.gemini.receipt_parsing.timeout' => 60,
        'services.gemini.receipt_parsing.connect_timeout' => 10,
    ]);
    $this->withHeaders([
        'Accept' => 'application/json',
        'Origin' => 'http://localhost:5173',
    ]);
});

it('mewajibkan autentikasi dan tidak menghubungi provider untuk pengguna anonim', function () {
    $this->post('/api/smart-input/receipt/parse', [
        'image' => receiptImageUpload(),
    ], ['Accept' => 'application/json'])->assertUnauthorized();

    Http::assertNothingSent();
});

it('memvalidasi gambar struk sebelum menghubungi Gemini', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post('/api/smart-input/receipt/parse', [], ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('image');

    $this->actingAs($user)->post('/api/smart-input/receipt/parse', [
        'image' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
    ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('image');

    Http::assertNothingSent();
});

it('menghasilkan draft integer rupiah dari foto tanpa menyimpan transaksi dan hanya mengirim kandidat akun sendiri', function () {
    $user = User::factory()->create();
    $ownCategory = $user->categories()->create([
        'name' => 'Makan',
        'type' => 'expense',
        'icon_key' => 'default',
    ]);
    $ownWallet = $user->wallets()->create([
        'name' => 'Jago',
        'type' => 'bank',
        'opening_balance' => 0,
        'icon_type' => 'preset',
        'icon_key' => 'bank',
    ]);
    $other = User::factory()->create();
    $foreignCategory = $other->categories()->create([
        'name' => 'Rahasia',
        'type' => 'expense',
        'icon_key' => 'default',
    ]);
    $foreignWallet = $other->wallets()->create([
        'name' => 'Dompet Rahasia',
        'type' => 'cash',
        'opening_balance' => 0,
        'icon_type' => 'preset',
        'icon_key' => 'cash',
    ]);
    fakeReceiptGemini(receiptAiResponse([
        'category_id' => $ownCategory->id,
        'category_confidence' => 0.9,
        'wallet_id' => $foreignWallet->id,
        'wallet_confidence' => 0.99,
    ]));

    $response = $this->actingAs($user)->post('/api/smart-input/receipt/parse', [
        'image' => receiptImageUpload(),
    ], ['Accept' => 'application/json']);

    $response->assertOk()
        ->assertJsonPath('data.model', 'gemini-3.1-flash-lite')
        ->assertJsonPath('data.draft.transaction_type', 'expense')
        ->assertJsonPath('data.draft.merchant', 'Kedai Kopi')
        ->assertJsonPath('data.draft.transaction_date', '2026-11-30')
        ->assertJsonPath('data.draft.amount', 25000)
        ->assertJsonPath('data.draft.category_id', $ownCategory->id)
        ->assertJsonPath('data.draft.category_name', 'Makan')
        ->assertJsonPath('data.draft.wallet_id', null);

    Http::assertSent(function (ClientRequest $request) use ($ownCategory, $ownWallet, $foreignCategory, $foreignWallet) {
        if ($request->url() !== 'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.1-flash-lite:generateContent'
            || ! $request->hasHeader('x-goog-api-key', 'test-gemini-key')) {
            return false;
        }

        $payload = $request->data();
        $context = json_decode($payload['contents'][0]['parts'][0]['text'] ?? '', true);
        $image = $payload['contents'][0]['parts'][1]['inline_data'] ?? [];

        return ($payload['generationConfig']['responseMimeType'] ?? null) === 'application/json'
            && array_column($context['active_categories'], 'id') === [$ownCategory->id]
            && array_column($context['active_wallets'], 'id') === [$ownWallet->id]
            && ! in_array($foreignCategory->id, array_column($context['active_categories'], 'id'), true)
            && ! in_array($foreignWallet->id, array_column($context['active_wallets'], 'id'), true)
            && ($image['mime_type'] ?? null) === 'image/png'
            && is_string($image['data'] ?? null)
            && base64_decode($image['data'], true) !== false
            && ! str_contains($request->body(), 'test-gemini-key');
    });

    expect(Transaction::count())->toBe(0)
        ->and($response->getContent())->not->toContain('test-gemini-key');
});

it('tidak menggunakan kategori bertipe salah dari Gemini', function () {
    $user = User::factory()->create();
    $incomeCategory = $user->categories()->create([
        'name' => 'Gaji',
        'type' => 'income',
        'icon_key' => 'default',
    ]);
    fakeReceiptGemini(receiptAiResponse([
        'category_id' => $incomeCategory->id,
        'category_confidence' => 0.99,
    ]));

    $this->actingAs($user)->post('/api/smart-input/receipt/parse', [
        'image' => receiptImageUpload(),
    ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('data.draft.category_id', null)
        ->assertJsonPath('data.draft.category_name', null);

    expect(Transaction::count())->toBe(0);
});

it('mengembalikan error aman untuk model tidak tersedia dan kuota habis', function (int $status, string $message, int $expectedStatus) {
    Http::fake([
        'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.1-flash-lite:generateContent' => Http::response([
            'error' => ['message' => 'private provider detail'],
        ], $status),
    ]);
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post('/api/smart-input/receipt/parse', [
        'image' => receiptImageUpload(),
    ], ['Accept' => 'application/json']);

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

it('mengekstrak pajak dan rincian item hanya saat terbaca jelas', function () {
    $user = User::factory()->create();
    fakeReceiptGemini(receiptAiResponse([
        'tax_text' => 'Ppn Rp 2.500',
        'tax_confidence' => 0.9,
        'line_items' => [
            ['description' => 'Kopi Susu', 'amount_text' => 'Rp 18.000', 'amount_confidence' => 0.9],
            ['description' => 'Roti Bakar', 'amount_text' => 'Rp 7.000', 'amount_confidence' => 0.85],
            ['description' => 'Tak Terbaca', 'amount_text' => 'Rp 99.000', 'amount_confidence' => 0.3],
        ],
    ]));

    $this->actingAs($user)->post('/api/smart-input/receipt/parse', [
        'image' => receiptImageUpload(),
    ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('data.draft.tax', 2500)
        ->assertJsonPath('data.draft.field_status.tax.source', 'explicit')
        ->assertJsonCount(2, 'data.draft.line_items')
        ->assertJsonPath('data.draft.line_items.0.description', 'Kopi Susu')
        ->assertJsonPath('data.draft.line_items.0.amount', 18000)
        ->assertJsonPath('data.draft.line_items.1.amount', 7000);

    expect(Transaction::count())->toBe(0);
});

it('mengabaikan pajak dengan keyakinan rendah', function () {
    $user = User::factory()->create();
    fakeReceiptGemini(receiptAiResponse([
        'tax_text' => 'Pajak Rp 2.500',
        'tax_confidence' => 0.4,
    ]));

    $this->actingAs($user)->post('/api/smart-input/receipt/parse', [
        'image' => receiptImageUpload(),
    ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('data.draft.tax', null)
        ->assertJsonPath('data.draft.field_status.tax.source', 'missing');
});

it('mengembalikan 503 tanpa memanggil provider jika Gemini belum dikonfigurasi', function () {
    config(['services.gemini.api_key' => null]);
    $user = User::factory()->create();

    $this->actingAs($user)->post('/api/smart-input/receipt/parse', [
        'image' => receiptImageUpload(),
    ], ['Accept' => 'application/json'])
        ->assertStatus(503)
        ->assertJsonPath('message', 'Layanan pemrosesan struk belum dikonfigurasi. Hubungi administrator.');

    Http::assertNothingSent();
});

it('mengembalikan 503 saat koneksi atau SSL ke provider Gemini gagal pada struk', function () {
    Http::fake([
        'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.1-flash-lite:generateContent' => Http::failedConnection(
            'cURL error 60: SSL certificate OpenSSL verify result: unable to get local issuer certificate (20)',
        ),
    ]);
    $user = User::factory()->create();

    $this->actingAs($user)->post('/api/smart-input/receipt/parse', [
        'image' => receiptImageUpload(),
    ], ['Accept' => 'application/json'])
        ->assertStatus(503)
        ->assertJsonPath('message', 'Layanan pemrosesan struk tidak dapat dihubungi. Silakan coba lagi.');

    expect(Transaction::count())->toBe(0);
});

it('mengembalikan 504 ketika provider Gemini timeout saat memproses struk', function () {
    Http::fake([
        'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.1-flash-lite:generateContent' => Http::failedConnection(
            'cURL error 28: Operation timed out after 60001 milliseconds',
        ),
    ]);
    $user = User::factory()->create();

    $this->actingAs($user)->post('/api/smart-input/receipt/parse', [
        'image' => receiptImageUpload(),
    ], ['Accept' => 'application/json'])
        ->assertStatus(504)
        ->assertJsonPath('message', 'Layanan pemrosesan struk tidak merespons tepat waktu. Silakan coba lagi.');

    expect(Transaction::count())->toBe(0);
});

it('mengembalikan 503 dengan pesan akses ditolak saat provider struk mengembalikan 401 atau 403', function (int $status) {
    Http::fake([
        'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.1-flash-lite:generateContent' => Http::response([
            'error' => ['message' => 'private auth detail'],
        ], $status),
    ]);
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post('/api/smart-input/receipt/parse', [
        'image' => receiptImageUpload(),
    ], ['Accept' => 'application/json']);

    $response->assertStatus(503)
        ->assertJsonPath('message', 'Konfigurasi atau akses Gemini tidak valid. Administrator perlu memeriksa GEMINI_API_KEY dan izin project.');
    expect($response->getContent())->not->toContain('private auth detail')
        ->and($response->getContent())->not->toContain('test-gemini-key')
        ->and(Transaction::count())->toBe(0);
})->with([401, 403]);

it('menolak respons struk provider yang bukan JSON dengan error aman tanpa menyimpan transaksi', function () {
    Http::fake([
        'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.1-flash-lite:generateContent' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => 'bukan json']]]]],
        ]),
    ]);
    $user = User::factory()->create();

    $this->actingAs($user)->post('/api/smart-input/receipt/parse', [
        'image' => receiptImageUpload(),
    ], ['Accept' => 'application/json'])
        ->assertStatus(502)
        ->assertJsonPath('message', 'Respons layanan AI tidak valid. Silakan coba lagi.');

    expect(Transaction::count())->toBe(0);
});
