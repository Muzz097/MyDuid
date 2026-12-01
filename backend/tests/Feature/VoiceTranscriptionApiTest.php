<?php

use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function makeVoiceAudioUpload(string $extension = 'mp3', int $kilobytes = 1): UploadedFile
{
    $signature = match ($extension) {
        'flac' => 'fLaC',
        'ogg' => 'OggS',
        'wav' => 'RIFF'.pack('V', 36).'WAVE',
        'webm' => "\x1A\x45\xDF\xA3",
        'mp4' => "\x00\x00\x00\x18ftypisom",
        'm4a' => "\x00\x00\x00\x18ftypM4A ",
        default => 'ID3',
    };

    $mime = match ($extension) {
        'flac' => 'audio/flac',
        'ogg' => 'audio/ogg',
        'wav' => 'audio/wav',
        'webm' => 'audio/webm',
        'mp4', 'm4a' => 'audio/mp4',
        default => 'audio/mpeg',
    };

    return UploadedFile::fake()
        ->createWithContent('voice.'.$extension, $signature.str_repeat("\0", max(1, $kilobytes) * 1024))
        ->mimeType($mime);
}

function fakeGeminiTranscriptionProvider(mixed $interactionResponse, int $status = 200): void
{
    Http::fake([
        'https://generativelanguage.googleapis.com/upload/v1beta/files' => Http::response([], 200, [
            'x-goog-upload-url' => 'https://upload.googleapis.com/upload/test-session',
        ]),
        'https://upload.googleapis.com/upload/test-session' => Http::response([
            'file' => [
                'name' => 'files/test-voice',
                'uri' => 'https://generativelanguage.googleapis.com/v1beta/files/test-voice',
                'state' => 'ACTIVE',
            ],
        ]),
        'https://generativelanguage.googleapis.com/v1beta/interactions' => Http::response($interactionResponse, $status),
        'https://generativelanguage.googleapis.com/v1beta/files/files/test-voice' => Http::response([], 200),
    ]);
}

function postVoiceTranscription(mixed $test, User $user, UploadedFile $audio)
{
    return $test->actingAs($user)->post(
        '/api/smart-input/voice/transcribe',
        ['audio' => $audio],
        ['Accept' => 'application/json'],
    );
}

beforeEach(function () {
    Storage::fake('local');
    Http::preventStrayRequests();

    config([
        'services.gemini.api_key' => 'test-gemini-key',
        'services.gemini.transcription.model' => 'gemini-3.5-transcribe',
        'services.gemini.transcription.language' => 'id-ID',
        'services.gemini.transcription.timeout' => 90,
        'services.gemini.transcription.connect_timeout' => 10,
    ]);

    $this->withHeaders([
        'Accept' => 'application/json',
        'Origin' => 'http://localhost:5173',
    ]);
});

it('menolak permintaan tanpa autentikasi', function () {
    $this->post('/api/smart-input/voice/transcribe', [
        'audio' => makeVoiceAudioUpload(),
    ], ['Accept' => 'application/json'])->assertUnauthorized();

    Http::assertNothingSent();
});

it('mewajibkan file audio', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post('/api/smart-input/voice/transcribe', [], [
        'Accept' => 'application/json',
    ])->assertStatus(422)->assertJsonValidationErrors('audio');
});

it('menolak file dengan format yang tidak didukung', function () {
    $user = User::factory()->create();
    $pdf = UploadedFile::fake()->create('dokumen.pdf', 10, 'application/pdf');

    $this->actingAs($user)->post('/api/smart-input/voice/transcribe', [
        'audio' => $pdf,
    ], ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('audio');

    Http::assertNothingSent();
});

it('menolak file dengan ekstensi audio tetapi isi bukan audio', function () {
    $user = User::factory()->create();
    $spoofed = UploadedFile::fake()
        ->createWithContent('voice.mp3', '<?php echo "bukan audio"; ?>')
        ->mimeType('audio/mpeg');

    $response = $this->actingAs($user)->post('/api/smart-input/voice/transcribe', [
        'audio' => $spoofed,
    ], ['Accept' => 'application/json']);

    $response->assertStatus(422)->assertJsonValidationErrors('audio');
    expect($response->json('errors.audio.0'))->toContain('Isi file tidak sesuai');

    Http::assertNothingSent();
});

it('menolak file audio lebih dari 25 MB', function () {
    $user = User::factory()->create();
    $tooLarge = UploadedFile::fake()->create('voice.mp3', 25601, 'audio/mpeg');

    $response = $this->actingAs($user)->post('/api/smart-input/voice/transcribe', [
        'audio' => $tooLarge,
    ], ['Accept' => 'application/json']);

    $response->assertStatus(422)->assertJsonValidationErrors('audio');
    expect($response->json('errors.audio.0'))->toContain('25 MB');

    Http::assertNothingSent();
});

it('menerima semua format audio yang didukung Gemini', function (string $extension) {
    fakeGeminiTranscriptionProvider(['output_text' => 'Halo']);

    $user = User::factory()->create();

    postVoiceTranscription($this, $user, makeVoiceAudioUpload($extension))->assertOk();
})->with(['flac', 'mp3', 'mp4', 'mpeg', 'mpga', 'm4a', 'ogg', 'wav', 'webm']);

it('mengirim audio dan konteks milik pengguna ke Gemini tanpa membuat transaksi', function () {
    $user = User::factory()->create();
    $wallet = $user->wallets()->create([
        'name' => 'Jago',
        'type' => 'bank',
        'opening_balance' => 0,
        'icon_type' => 'preset',
        'icon_key' => 'bank',
    ]);
    $category = $user->categories()->create([
        'name' => 'Makan',
        'type' => 'expense',
        'icon_key' => 'default',
    ]);
    $other = User::factory()->create();
    $otherWallet = $other->wallets()->create([
        'name' => 'Dompet Rahasia',
        'type' => 'cash',
        'opening_balance' => 0,
        'icon_type' => 'preset',
        'icon_key' => 'cash',
    ]);
    $other->categories()->create([
        'name' => 'Investasi Rahasia',
        'type' => 'income',
        'icon_key' => 'default',
    ]);
    fakeGeminiTranscriptionProvider(['output_text' => 'Beli kopi dua puluh ribu rupiah']);

    $response = postVoiceTranscription($this, $user, makeVoiceAudioUpload('mp3'));

    $response->assertOk()
        ->assertJsonPath('message', 'Transkripsi berhasil.')
        ->assertJsonPath('data.transcript', 'Beli kopi dua puluh ribu rupiah')
        ->assertJsonPath('data.language', 'id-ID')
        ->assertJsonPath('data.duration_seconds', null)
        ->assertJsonPath('data.model', 'gemini-3.5-transcribe');

    Http::assertSent(function (ClientRequest $request) use ($wallet, $category, $otherWallet) {
        if ($request->url() !== 'https://generativelanguage.googleapis.com/v1beta/interactions') {
            return false;
        }

        $payload = $request->data();
        $vocabulary = $payload['generation_config']['transcription_config']['custom_vocabulary'] ?? [];

        return $request->hasHeader('x-goog-api-key', 'test-gemini-key')
            && ($payload['model'] ?? null) === 'models/gemini-3.5-transcribe'
            && ($payload['generation_config']['transcription_config']['language_codes'] ?? []) === ['id-ID']
            && in_array($wallet->name, $vocabulary, true)
            && in_array($category->name, $vocabulary, true)
            && ! in_array($otherWallet->name, $vocabulary, true)
            && ! in_array('Investasi Rahasia', $vocabulary, true)
            && ($payload['input'][0]['type'] ?? null) === 'file'
            && str_contains($payload['input'][0]['file_uri'] ?? '', 'test-voice');
    });

    Http::assertSent(function (ClientRequest $request) {
        if ($request->url() !== 'https://generativelanguage.googleapis.com/upload/v1beta/files') {
            return false;
        }

        return $request->hasHeader('x-goog-api-key', 'test-gemini-key')
            && ($request->data()['file']['display_name'] ?? null) !== null;
    });

    expect(Transaction::count())->toBe(0)
        ->and($response->getContent())->not->toContain('test-gemini-key')
        ->and(Storage::disk('local')->allFiles('tmp/voice-transcriptions'))->toBe([]);
});

it('mengembalikan error aman saat provider gagal', function () {
    fakeGeminiTranscriptionProvider(['error' => ['message' => 'provider secret detail']], 500);

    $user = User::factory()->create();

    $response = postVoiceTranscription($this, $user, makeVoiceAudioUpload());

    $response->assertStatus(502)
        ->assertJsonPath('message', 'Layanan transkripsi gagal memproses audio. Silakan coba lagi.');

    expect($response->json('message'))->not->toContain('provider secret detail')
        ->and(Transaction::count())->toBe(0)
        ->and(Storage::disk('local')->allFiles('tmp/voice-transcriptions'))->toBe([]);
});

it('memberi pesan admin yang aman saat model Gemini tidak tersedia', function () {
    fakeGeminiTranscriptionProvider(['error' => ['message' => 'private model detail']], 404);
    $user = User::factory()->create();

    $response = postVoiceTranscription($this, $user, makeVoiceAudioUpload());

    $response->assertStatus(502)
        ->assertJsonPath('message', 'Model Gemini tidak tersedia atau tidak valid. Administrator perlu memeriksa ID model dan akses project.');
    expect($response->getContent())->not->toContain('private model detail')
        ->and($response->getContent())->not->toContain('test-gemini-key');
});

it('mengembalikan 504 saat Gemini timeout', function () {
    Http::fake([
        'https://generativelanguage.googleapis.com/upload/v1beta/files' => Http::response([], 200, [
            'x-goog-upload-url' => 'https://upload.googleapis.com/upload/test-session',
        ]),
        'https://upload.googleapis.com/upload/test-session' => Http::response([
            'file' => [
                'name' => 'files/test-voice',
                'uri' => 'https://generativelanguage.googleapis.com/v1beta/files/test-voice',
                'state' => 'ACTIVE',
            ],
        ]),
        'https://generativelanguage.googleapis.com/v1beta/interactions' => Http::failedConnection(
            'cURL error 28: Operation timed out after 60001 milliseconds',
        ),
        'https://generativelanguage.googleapis.com/v1beta/files/files/test-voice' => Http::response([], 200),
    ]);

    $user = User::factory()->create();

    postVoiceTranscription($this, $user, makeVoiceAudioUpload())
        ->assertStatus(504)
        ->assertJsonPath('message', 'Layanan transkripsi tidak merespons tepat waktu. Silakan coba lagi.');
});

it('mengembalikan 503 saat Gemini tidak dapat dihubungi', function () {
    Http::fake([
        'https://generativelanguage.googleapis.com/upload/v1beta/files' => Http::failedConnection(),
    ]);

    $user = User::factory()->create();

    postVoiceTranscription($this, $user, makeVoiceAudioUpload())
        ->assertStatus(503)
        ->assertJsonPath('message', 'Layanan transkripsi tidak dapat dihubungi. Silakan coba lagi.');
});

it('mengembalikan 503 saat Gemini membatasi permintaan', function () {
    fakeGeminiTranscriptionProvider(['error' => []], 429);

    $user = User::factory()->create();

    postVoiceTranscription($this, $user, makeVoiceAudioUpload())
        ->assertStatus(503)
        ->assertJsonPath('message', 'Kuota layanan Gemini tercapai. Administrator dapat memeriksa kuota project.');
});

it('mengembalikan 502 saat respons Gemini tidak valid atau tidak memiliki transkrip', function (mixed $payload) {
    fakeGeminiTranscriptionProvider($payload);
    $user = User::factory()->create();

    postVoiceTranscription($this, $user, makeVoiceAudioUpload())
        ->assertStatus(502)
        ->assertJsonPath('message', 'Respons layanan transkripsi tidak valid. Silakan coba lagi.');
})->with([
    'bukan JSON' => 'bukan json',
    'tanpa teks' => [['outputs' => []]],
]);

it('mengembalikan 422 saat Gemini tidak mendeteksi ucapan', function () {
    fakeGeminiTranscriptionProvider(['output_text' => '   ']);
    $user = User::factory()->create();

    postVoiceTranscription($this, $user, makeVoiceAudioUpload())
        ->assertStatus(422)
        ->assertJsonPath('message', 'Tidak ada ucapan yang terdeteksi dalam rekaman.');
});

it('mengembalikan 503 tanpa memanggil Gemini saat API key belum dikonfigurasi', function () {
    config(['services.gemini.api_key' => null]);
    Http::fake();

    $user = User::factory()->create();

    postVoiceTranscription($this, $user, makeVoiceAudioUpload())
        ->assertStatus(503)
        ->assertJsonPath('message', 'Layanan transkripsi belum dikonfigurasi. Hubungi administrator.');

    Http::assertNothingSent();
});

it('membatasi permintaan transkripsi menjadi lima per menit per pengguna', function () {
    fakeGeminiTranscriptionProvider(['output_text' => 'Halo']);

    $user = User::factory()->create();
    RateLimiter::clear(md5('voice-transcription'.$user->id));

    for ($i = 0; $i < 5; $i++) {
        postVoiceTranscription($this, $user, makeVoiceAudioUpload())->assertOk();
    }

    postVoiceTranscription($this, $user, makeVoiceAudioUpload())->assertStatus(429);
});
