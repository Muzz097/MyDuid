<?php

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withHeaders(['Origin' => 'http://localhost:5173', 'Accept' => 'application/json']);
    $this->user = User::factory()->create();
    $this->other = User::factory()->create();

    config([
        'ai.provider' => 'openai',
        'ai.model' => 'gpt-test',
        'ai.openai.api_key' => 'test-openai-key',
        'ai.openai.base_url' => 'https://api.openai.com/v1',
        'ai.max_context_messages' => 20,
        'ai.rate_limit_per_minute' => 20,
    ]);

    Http::preventStrayRequests();
});

function aiChatConversationFor(User $user, array $attributes = []): AiConversation
{
    return $user->aiConversations()->create(array_merge([
        'title' => 'Percakapan baru',
    ], $attributes));
}

/**
 * @return array<string, mixed>
 */
function aiChatProviderResponse(string $text = 'Halo! Aku i-AI, siap membantu soal keuanganmu.'): array
{
    return [
        'id' => 'resp_test',
        'object' => 'response',
        'model' => 'gpt-test',
        'output' => [[
            'type' => 'message',
            'role' => 'assistant',
            'content' => [[
                'type' => 'output_text',
                'text' => $text,
            ]],
        ]],
        'usage' => [
            'input_tokens' => 10,
            'output_tokens' => 5,
            'total_tokens' => 15,
        ],
    ];
}

function fakeAiChatProvider(string $text = 'Halo! Aku i-AI, siap membantu soal keuanganmu.'): void
{
    Http::fake([
        'https://api.openai.com/v1/responses' => Http::response(aiChatProviderResponse($text)),
    ]);
}

it('memerlukan autentikasi untuk mengirim pesan ke i-AI', function () {
    $conversation = aiChatConversationFor($this->user);

    $this->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Halo i-AI',
    ])->assertUnauthorized();

    Http::assertNothingSent();
    expect($conversation->messages()->count())->toBe(0);
});

it('tidak dapat mengirim pesan ke percakapan pengguna lain', function () {
    $otherConversation = aiChatConversationFor($this->other);

    $this->actingAs($this->user)->postJson("/api/ai/conversations/{$otherConversation->id}/chat", [
        'content' => 'Pesan ilegal',
    ])->assertNotFound();

    Http::assertNothingSent();
    expect($otherConversation->messages()->count())->toBe(0);
});

it('memvalidasi pesan sebelum memanggil provider', function () {
    $conversation = aiChatConversationFor($this->user);

    $this->actingAs($this->user)
        ->postJson("/api/ai/conversations/{$conversation->id}/chat", ['content' => '   '])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('content');

    $this->actingAs($this->user)
        ->postJson("/api/ai/conversations/{$conversation->id}/chat", [
            'content' => str_repeat('a', 4001),
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('content');

    $this->actingAs($this->user)
        ->postJson("/api/ai/conversations/{$conversation->id}/chat", [
            'content' => 'Halo',
            'client_message_id' => 'id dengan spasi',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('client_message_id');

    Http::assertNothingSent();
    expect($conversation->messages()->count())->toBe(0);
});

it('memanggil provider dan menyimpan pesan user serta jawaban assistant', function () {
    $conversation = aiChatConversationFor($this->user);
    fakeAiChatProvider('Tentu, aku bisa bantu menjelaskan konsep anggaran.');

    $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => '  Halo i-AI, apa yang bisa kamu bantu?  ',
        'user_id' => $this->other->id, // harus diabaikan
    ])
        ->assertOk()
        ->assertJsonPath('data.user_message.role', AiMessage::ROLE_USER)
        ->assertJsonPath('data.user_message.content', 'Halo i-AI, apa yang bisa kamu bantu?')
        ->assertJsonPath('data.assistant_message.role', AiMessage::ROLE_ASSISTANT)
        ->assertJsonPath('data.assistant_message.content', 'Tentu, aku bisa bantu menjelaskan konsep anggaran.')
        ->assertJsonPath('data.assistant_message.metadata.provider', 'openai')
        ->assertJsonPath('data.assistant_message.metadata.model', 'gpt-test')
        ->assertJsonPath('data.assistant_message.metadata.usage.total_tokens', 15)
        ->assertJsonPath('data.conversation.title', 'Tentu, aku bisa bantu menjelaskan konsep anggaran')
        ->assertJsonPath('data.conversation.message_count', 2)
        ->assertJsonPath('data.conversation.preview', 'Tentu, aku bisa bantu menjelaskan konsep anggaran.');

    $conversation->refresh();

    expect($conversation->user_id)->toBe($this->user->id)
        ->and($conversation->messages()->count())->toBe(2)
        ->and($conversation->messages()->where('role', AiMessage::ROLE_USER)->count())->toBe(1)
        ->and($conversation->messages()->where('role', AiMessage::ROLE_ASSISTANT)->count())->toBe(1);

    Http::assertSent(function (ClientRequest $request) {
        if ($request->url() !== 'https://api.openai.com/v1/responses'
            || ! $request->hasHeader('Authorization', 'Bearer test-openai-key')) {
            return false;
        }

        $payload = $request->data();

        return ($payload['model'] ?? null) === 'gpt-test'
            && is_string($payload['instructions'] ?? null)
            && str_contains($payload['instructions'], 'i-AI')
            && ($payload['input'] ?? null) === [[
                'role' => AiMessage::ROLE_USER,
                'content' => 'Halo i-AI, apa yang bisa kamu bantu?',
            ]]
            && ! str_contains($request->body(), 'test-openai-key');
    });
});

it('memilih Gemini saat AI_PROVIDER dikonfigurasi sebagai gemini', function () {
    config([
        'ai.provider' => 'gemini',
        'ai.gemini.api_key' => 'test-gemini-key',
        'ai.gemini.model' => 'gemini-test',
        'ai.gemini.base_url' => 'https://generativelanguage.googleapis.com/v1beta',
    ]);
    Http::fake([
        'https://generativelanguage.googleapis.com/v1beta/models/gemini-test:generateContent' => Http::response([
            'candidates' => [[
                'content' => [
                    'role' => 'model',
                    'parts' => [['text' => 'Jawaban dari Gemini.']],
                ],
            ]],
        ]),
    ]);
    $conversation = aiChatConversationFor($this->user);

    $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Halo i-AI',
    ])
        ->assertOk()
        ->assertJsonPath('data.assistant_message.content', 'Jawaban dari Gemini.')
        ->assertJsonPath('data.assistant_message.metadata.provider', 'gemini')
        ->assertJsonPath('data.assistant_message.metadata.model', 'gemini-test');

    Http::assertSent(fn (ClientRequest $request) => $request->url()
        === 'https://generativelanguage.googleapis.com/v1beta/models/gemini-test:generateContent'
        && $request->hasHeader('x-goog-api-key', 'test-gemini-key'));
});

it('gagal sebelum menyimpan pesan bila API key Gemini belum dikonfigurasi', function () {
    config([
        'ai.provider' => 'gemini',
        'ai.gemini.api_key' => '',
        'ai.gemini.model' => 'gemini-test',
    ]);
    $conversation = aiChatConversationFor($this->user);

    $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Halo i-AI',
    ])
        ->assertStatus(503)
        ->assertJsonPath('message', 'Layanan i-AI belum dikonfigurasi. Administrator perlu mengatur GEMINI_API_KEY.');

    Http::assertNothingSent();
    expect($conversation->messages()->count())->toBe(0);
});

it('mengembalikan error konfigurasi untuk provider yang tidak dikenal', function () {
    config(['ai.provider' => 'custom-provider']);
    $conversation = aiChatConversationFor($this->user);

    $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Halo i-AI',
    ])
        ->assertStatus(503)
        ->assertJsonPath(
            'message',
            "Provider AI 'custom-provider' belum didukung. Administrator perlu memeriksa AI_PROVIDER.",
        );

    Http::assertNothingSent();
    expect($conversation->messages()->count())->toBe(0);
});

it('mengirim riwayat percakapan terbaru secara kronologis dan terbatas', function () {
    $conversation = aiChatConversationFor($this->user);
    $conversation->messages()->create(['role' => AiMessage::ROLE_USER, 'content' => 'Pesan lama satu']);
    $conversation->messages()->create(['role' => AiMessage::ROLE_ASSISTANT, 'content' => 'Jawaban lama satu']);
    $conversation->messages()->create(['role' => AiMessage::ROLE_USER, 'content' => 'Pesan lama dua']);
    $conversation->messages()->create(['role' => AiMessage::ROLE_ASSISTANT, 'content' => 'Jawaban lama dua']);

    config(['ai.max_context_messages' => 3]);
    fakeAiChatProvider('Jawaban baru');

    $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Pesan baru',
    ])->assertOk();

    Http::assertSent(function (ClientRequest $request) {
        return ($request->data()['input'] ?? null) === [
            ['role' => AiMessage::ROLE_USER, 'content' => 'Pesan lama dua'],
            ['role' => AiMessage::ROLE_ASSISTANT, 'content' => 'Jawaban lama dua'],
            ['role' => AiMessage::ROLE_USER, 'content' => 'Pesan baru'],
        ];
    });
});

it('mengembalikan error jelas tanpa memanggil provider bila API key belum dikonfigurasi', function () {
    config(['ai.openai.api_key' => null]);
    $conversation = aiChatConversationFor($this->user);

    $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Halo i-AI',
    ])
        ->assertStatus(503)
        ->assertJsonPath('message', 'Layanan i-AI belum dikonfigurasi. Administrator perlu mengatur OPENAI_API_KEY.');

    Http::assertNothingSent();
    expect($conversation->messages()->count())->toBe(0);
});

it('mengembalikan 504 saat provider timeout dan tetap menyimpan pesan pengguna', function () {
    Http::fake([
        'https://api.openai.com/v1/responses' => Http::failedConnection(
            'cURL error 28: Operation timed out after 60001 milliseconds',
        ),
    ]);
    $conversation = aiChatConversationFor($this->user);

    $response = $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Halo i-AI',
    ]);

    $response->assertStatus(504)
        ->assertJsonPath('message', 'Layanan i-AI tidak merespons tepat waktu. Silakan coba lagi.')
        ->assertJsonPath('data.user_message.role', AiMessage::ROLE_USER)
        ->assertJsonPath('data.user_message.content', 'Halo i-AI');

    expect($conversation->messages()->count())->toBe(1)
        ->and($conversation->messages()->where('role', AiMessage::ROLE_ASSISTANT)->count())->toBe(0);
});

it('mengembalikan error aman saat provider gagal atau membatasi permintaan', function () {
    $conversation = aiChatConversationFor($this->user);

    Http::fakeSequence('https://api.openai.com/v1/responses')
        ->push(['error' => ['message' => 'server error']], 500)
        ->push(['error' => ['message' => 'rate limited']], 429);

    $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Halo i-AI',
    ])
        ->assertStatus(502)
        ->assertJsonPath('message', 'Layanan i-AI sedang bermasalah. Silakan coba lagi.');

    $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Halo lagi',
    ])
        ->assertStatus(503)
        ->assertJsonPath('message', 'Layanan i-AI sedang sibuk. Silakan coba lagi beberapa saat lagi.');

    expect($conversation->messages()->where('role', AiMessage::ROLE_ASSISTANT)->count())->toBe(0);
});

it('mengembalikan error saat respons provider kosong atau tidak valid', function () {
    Http::fake([
        'https://api.openai.com/v1/responses' => Http::response([
            'id' => 'resp_empty',
            'output' => [],
        ]),
    ]);
    $conversation = aiChatConversationFor($this->user);

    $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Halo i-AI',
    ])
        ->assertStatus(502)
        ->assertJsonPath('message', 'Respons layanan i-AI tidak valid. Silakan coba lagi.');

    expect($conversation->messages()->where('role', AiMessage::ROLE_ASSISTANT)->count())->toBe(0);
});

it('tidak membuat pesan ganda saat request yang sama diulang', function () {
    $conversation = aiChatConversationFor($this->user);
    fakeAiChatProvider('Jawaban untuk satu permintaan.');

    $first = $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Halo i-AI',
        'client_message_id' => 'request-123',
    ])->assertOk();

    $second = $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Halo i-AI',
        'client_message_id' => 'request-123',
    ])->assertOk();

    expect($second->json('data.user_message.id'))->toBe($first->json('data.user_message.id'))
        ->and($second->json('data.assistant_message.id'))->toBe($first->json('data.assistant_message.id'))
        ->and($conversation->messages()->count())->toBe(2);

    Http::assertSentCount(2);
});

it('memakai kembali pesan pengguna setelah provider gagal saat request diulang', function () {
    $conversation = aiChatConversationFor($this->user);

    Http::fakeSequence()
        ->push(['error' => ['message' => 'temporary failure']], 500)
        ->push(aiChatProviderResponse('Akhirnya berhasil.'), 200);

    $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Halo i-AI',
        'client_message_id' => 'retry-001',
    ])->assertStatus(502);

    $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Halo i-AI',
        'client_message_id' => 'retry-001',
    ])
        ->assertOk()
        ->assertJsonPath('data.assistant_message.content', 'Akhirnya berhasil.');

    expect($conversation->messages()->count())->toBe(2)
        ->and($conversation->messages()->where('role', AiMessage::ROLE_USER)->count())->toBe(1)
        ->and($conversation->messages()->where('role', AiMessage::ROLE_ASSISTANT)->count())->toBe(1);

    Http::assertSentCount(2);
});

it('membatasi permintaan chat per pengguna', function () {
    config(['ai.rate_limit_per_minute' => 2]);
    RateLimiter::clear(md5('ai-chat'.$this->user->id));
    fakeAiChatProvider('Jawaban singkat.');
    $conversation = aiChatConversationFor($this->user);

    foreach (['Pesan satu', 'Pesan dua'] as $content) {
        $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
            'content' => $content,
        ])->assertOk();
    }

    $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Pesan tiga',
    ])->assertStatus(429);
});
