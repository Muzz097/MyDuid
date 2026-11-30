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
        'services.openai.api_key' => 'test-openai-key',
        'services.openai.base_url' => 'https://api.openai.com/v1',
        'services.openai.transcription.model' => 'gpt-transcribe',
        'services.openai.transcription.language' => 'id',
        'services.openai.transcription.timeout' => 60,
        'services.openai.transcription.connect_timeout' => 10,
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

it('menerima semua format audio yang didukung OpenAI', function (string $extension) {
    Http::fake([
        'https://api.openai.com/v1/audio/transcriptions' => Http::response(['text' => 'Halo'], 200),
    ]);

    $user = User::factory()->create();

    postVoiceTranscription($this, $user, makeVoiceAudioUpload($extension))->assertOk();
})->with(['flac', 'mp3', 'mp4', 'mpeg', 'mpga', 'm4a', 'ogg', 'wav', 'webm']);

it('mengirim audio ke OpenAI dan mengembalikan transkrip tanpa membuat transaksi', function () {
    Http::fake([
        'https://api.openai.com/v1/audio/transcriptions' => Http::response([
            'text' => 'Beli kopi dua puluh ribu rupiah',
            'languages' => [['code' => 'id']],
            'duration' => 4.2,
            'usage' => [
                'type' => 'tokens',
                'input_tokens' => 14,
                'output_tokens' => 12,
                'total_tokens' => 26,
            ],
        ], 200),
    ]);

    $user = User::factory()->create();

    $response = postVoiceTranscription($this, $user, makeVoiceAudioUpload('mp3'));

    $response->assertOk()
        ->assertJsonPath('message', 'Transkripsi berhasil.')
        ->assertJsonPath('data.transcript', 'Beli kopi dua puluh ribu rupiah')
        ->assertJsonPath('data.language', 'id')
        ->assertJsonPath('data.duration_seconds', 4.2)
        ->assertJsonPath('data.model', 'gpt-transcribe');

    Http::assertSent(function (ClientRequest $request) {
        if ($request->url() !== 'https://api.openai.com/v1/audio/transcriptions') {
            return false;
        }

        if (! $request->hasHeader('Authorization', 'Bearer test-openai-key')) {
            return false;
        }

        if (! $request->hasFile('file')) {
            return false;
        }

        $parts = collect($request->data());

        return $parts->contains(fn ($part) => ($part['name'] ?? null) === 'model'
                && ($part['contents'] ?? null) === 'gpt-transcribe')
            && $parts->contains(fn ($part) => ($part['name'] ?? null) === 'languages[]'
                && ($part['contents'] ?? null) === 'id');
    });

    expect(Transaction::count())->toBe(0)
        ->and(Storage::disk('local')->allFiles('tmp/voice-transcriptions'))->toBe([]);
});

it('mengembalikan error aman saat provider gagal', function () {
    Http::fake([
        'https://api.openai.com/v1/audio/transcriptions' => Http::response([
            'error' => ['message' => 'provider secret detail'],
        ], 500),
    ]);

    $user = User::factory()->create();

    $response = postVoiceTranscription($this, $user, makeVoiceAudioUpload());

    $response->assertStatus(502)
        ->assertJsonPath('message', 'Layanan transkripsi gagal memproses audio. Silakan coba lagi.');

    expect($response->json('message'))->not->toContain('provider secret detail')
        ->and(Transaction::count())->toBe(0)
        ->and(Storage::disk('local')->allFiles('tmp/voice-transcriptions'))->toBe([]);
});

it('mengembalikan 504 saat provider timeout', function () {
    Http::fake([
        'https://api.openai.com/v1/audio/transcriptions' => Http::failedConnection(
            'cURL error 28: Operation timed out after 60001 milliseconds',
        ),
    ]);

    $user = User::factory()->create();

    postVoiceTranscription($this, $user, makeVoiceAudioUpload())
        ->assertStatus(504)
        ->assertJsonPath('message', 'Layanan transkripsi tidak merespons tepat waktu. Silakan coba lagi.');
});

it('mengembalikan 503 saat provider tidak dapat dihubungi', function () {
    Http::fake([
        'https://api.openai.com/v1/audio/transcriptions' => Http::failedConnection(),
    ]);

    $user = User::factory()->create();

    postVoiceTranscription($this, $user, makeVoiceAudioUpload())
        ->assertStatus(503)
        ->assertJsonPath('message', 'Layanan transkripsi tidak dapat dihubungi. Silakan coba lagi.');
});

it('mengembalikan 503 saat provider membatasi permintaan', function () {
    Http::fake([
        'https://api.openai.com/v1/audio/transcriptions' => Http::response(['error' => []], 429),
    ]);

    $user = User::factory()->create();

    postVoiceTranscription($this, $user, makeVoiceAudioUpload())
        ->assertStatus(503)
        ->assertJsonPath('message', 'Layanan transkripsi sedang sibuk. Silakan coba lagi beberapa saat lagi.');
});

it('mengembalikan 502 saat respons provider bukan JSON yang valid', function () {
    Http::fake([
        'https://api.openai.com/v1/audio/transcriptions' => Http::response('bukan json', 200),
    ]);

    $user = User::factory()->create();

    postVoiceTranscription($this, $user, makeVoiceAudioUpload())
        ->assertStatus(502)
        ->assertJsonPath('message', 'Respons layanan transkripsi tidak valid. Silakan coba lagi.');
});

it('mengembalikan 502 saat respons provider tidak memiliki transkrip', function () {
    Http::fake([
        'https://api.openai.com/v1/audio/transcriptions' => Http::response([
            'languages' => [['code' => 'id']],
        ], 200),
    ]);

    $user = User::factory()->create();

    postVoiceTranscription($this, $user, makeVoiceAudioUpload())
        ->assertStatus(502)
        ->assertJsonPath('message', 'Respons layanan transkripsi tidak valid. Silakan coba lagi.');
});

it('mengembalikan 422 saat provider tidak mendeteksi ucapan', function () {
    Http::fake([
        'https://api.openai.com/v1/audio/transcriptions' => Http::response(['text' => '   '], 200),
    ]);

    $user = User::factory()->create();

    postVoiceTranscription($this, $user, makeVoiceAudioUpload())
        ->assertStatus(422)
        ->assertJsonPath('message', 'Tidak ada ucapan yang terdeteksi dalam rekaman.');
});

it('mengembalikan 503 tanpa memanggil provider saat API key belum dikonfigurasi', function () {
    config(['services.openai.api_key' => null]);
    Http::fake();

    $user = User::factory()->create();

    postVoiceTranscription($this, $user, makeVoiceAudioUpload())
        ->assertStatus(503)
        ->assertJsonPath('message', 'Layanan transkripsi belum dikonfigurasi. Hubungi administrator.');

    Http::assertNothingSent();
});

it('membatasi permintaan transkripsi menjadi lima per menit per pengguna', function () {
    Http::fake([
        'https://api.openai.com/v1/audio/transcriptions' => Http::response(['text' => 'Halo'], 200),
    ]);

    $user = User::factory()->create();
    RateLimiter::clear(md5('voice-transcription'.$user->id));

    for ($i = 0; $i < 5; $i++) {
        postVoiceTranscription($this, $user, makeVoiceAudioUpload())->assertOk();
    }

    postVoiceTranscription($this, $user, makeVoiceAudioUpload())->assertStatus(429);
});
