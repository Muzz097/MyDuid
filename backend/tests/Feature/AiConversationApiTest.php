<?php

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withHeaders(['Origin' => 'http://localhost:5173', 'Accept' => 'application/json']);
    $this->user = User::factory()->create();
    $this->other = User::factory()->create();
});

function aiConversationFor(User $user, array $attributes = []): AiConversation
{
    return $user->aiConversations()->create(array_merge([
        'title' => 'Percakapan baru',
    ], $attributes));
}

// ─── CRUD dasar ────────────────────────────────────────────────────────────

it('membuat percakapan dengan judul default', function () {
    $this->actingAs($this->user);

    $this->postJson('/api/ai/conversations')
        ->assertCreated()
        ->assertJsonPath('data.title', 'Percakapan baru')
        ->assertJsonPath('data.pinned', false)
        ->assertJsonPath('data.pinned_at', null)
        ->assertJsonPath('data.message_count', 0)
        ->assertJsonPath('data.preview', null);

    expect($this->user->aiConversations()->count())->toBe(1)
        ->and($this->user->aiConversations()->firstOrFail()->title)->toBe('Percakapan baru');
});

it('membuat percakapan dengan pesan pertama dan judul otomatis', function () {
    $this->actingAs($this->user);

    $response = $this->postJson('/api/ai/conversations', [
        'message' => '  Apa pengeluaran terbesar saya bulan ini?  ',
        'user_id' => $this->other->id, // harus diabaikan
    ])
        ->assertCreated()
        ->assertJsonPath('data.title', 'Apa pengeluaran terbesar saya bulan ini?')
        ->assertJsonPath('data.message_count', 1)
        ->assertJsonPath('data.preview', 'Apa pengeluaran terbesar saya bulan ini?');

    $conversation = AiConversation::findOrFail($response->json('data.id'));

    expect($conversation->user_id)->toBe($this->user->id)
        ->and($conversation->messages()->count())->toBe(1)
        ->and($conversation->messages()->firstOrFail()->role)->toBe(AiMessage::ROLE_USER)
        ->and($conversation->messages()->firstOrFail()->content)->toBe('Apa pengeluaran terbesar saya bulan ini?');
});

it('memakai judul manual bila diberikan saat membuat percakapan', function () {
    $this->actingAs($this->user);

    $this->postJson('/api/ai/conversations', [
        'title' => '  Rencana anggaran makan  ',
        'message' => 'Bantu buat anggaran makan bulanan.',
    ])
        ->assertCreated()
        ->assertJsonPath('data.title', 'Rencana anggaran makan');
});

it('melihat daftar percakapan milik sendiri dengan yang disematkan lebih dulu', function () {
    $regular = aiConversationFor($this->user, ['title' => 'Biasa']);
    $pinned = aiConversationFor($this->user, ['title' => 'Penting']);
    $pinned->update(['pinned_at' => now()]);
    aiConversationFor($this->other, ['title' => 'Milik orang lain']);

    $this->actingAs($this->user);

    $this->getJson('/api/ai/conversations')
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.0.id', $pinned->id)
        ->assertJsonPath('data.0.title', 'Penting')
        ->assertJsonPath('data.0.pinned', true)
        ->assertJsonPath('data.1.id', $regular->id);
});

it('mencari percakapan berdasarkan judul atau isi pesan', function () {
    $byTitle = aiConversationFor($this->user, ['title' => 'Anggaran makan']);
    $byMessage = aiConversationFor($this->user, ['title' => 'Catatan']);
    $byMessage->messages()->create([
        'role' => AiMessage::ROLE_USER,
        'content' => 'Berapa pengeluaran transportasi saya?',
    ]);
    aiConversationFor($this->user, ['title' => 'Tidak cocok']);

    $this->actingAs($this->user);

    $this->getJson('/api/ai/conversations?search=makan')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $byTitle->id);

    $this->getJson('/api/ai/conversations?search=transportasi')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $byMessage->id);
});

it('menampilkan detail percakapan beserta pesan berurutan', function () {
    $conversation = aiConversationFor($this->user, ['title' => 'Detail']);
    $first = $conversation->messages()->create([
        'role' => AiMessage::ROLE_USER,
        'content' => 'Pesan pertama',
    ]);
    $second = $conversation->messages()->create([
        'role' => AiMessage::ROLE_ASSISTANT,
        'content' => 'Pesan kedua',
    ]);

    $this->actingAs($this->user);

    $this->getJson("/api/ai/conversations/{$conversation->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $conversation->id)
        ->assertJsonPath('data.title', 'Detail')
        ->assertJsonPath('data.message_count', 2)
        ->assertJsonPath('data.preview', 'Pesan kedua')
        ->assertJsonPath('data.messages.0.id', $first->id)
        ->assertJsonPath('data.messages.0.role', AiMessage::ROLE_USER)
        ->assertJsonPath('data.messages.1.id', $second->id)
        ->assertJsonPath('meta.messages.total', 2)
        ->assertJsonPath('meta.messages.has_more', false);
});

it('mengubah judul percakapan', function () {
    $conversation = aiConversationFor($this->user);
    $this->actingAs($this->user);

    $this->patchJson("/api/ai/conversations/{$conversation->id}", [
        'title' => '  Judul baru  ',
    ])
        ->assertOk()
        ->assertJsonPath('data.title', 'Judul baru');

    expect($conversation->fresh()->title)->toBe('Judul baru');
});

it('menghapus percakapan beserta seluruh pesannya', function () {
    $conversation = aiConversationFor($this->user);
    $conversation->messages()->create([
        'role' => AiMessage::ROLE_USER,
        'content' => 'Akan ikut terhapus',
    ]);

    $this->actingAs($this->user);

    $this->deleteJson("/api/ai/conversations/{$conversation->id}")->assertNoContent();

    expect(AiConversation::find($conversation->id))->toBeNull()
        ->and(AiMessage::where('conversation_id', $conversation->id)->count())->toBe(0);
});

// ─── Pesan ─────────────────────────────────────────────────────────────────

it('menyimpan pesan pengguna dan mengisi judul dari pesan pertama', function () {
    $conversation = aiConversationFor($this->user);
    $this->actingAs($this->user);

    $this->postJson("/api/ai/conversations/{$conversation->id}/messages", [
        'content' => '  Bagaimana kondisi keuanganku?  ',
        'role' => AiMessage::ROLE_ASSISTANT, // role dari klien harus diabaikan
    ])
        ->assertCreated()
        ->assertJsonPath('data.role', AiMessage::ROLE_USER)
        ->assertJsonPath('data.content', 'Bagaimana kondisi keuanganku?');

    expect($conversation->fresh()->title)->toBe('Bagaimana kondisi keuanganku?')
        ->and($conversation->messages()->count())->toBe(1)
        ->and($conversation->messages()->firstOrFail()->role)->toBe(AiMessage::ROLE_USER);

    $this->postJson("/api/ai/conversations/{$conversation->id}/messages", [
        'content' => 'Pesan kedua',
    ])->assertCreated();

    expect($conversation->fresh()->title)->toBe('Bagaimana kondisi keuanganku?');
});

it('membatasi judul otomatis agar tidak menyalin pesan panjang secara utuh', function () {
    $conversation = aiConversationFor($this->user);
    $this->actingAs($this->user);

    $longMessage = str_repeat('pengeluaran ', 10).'yang sangat panjang';

    $this->postJson("/api/ai/conversations/{$conversation->id}/messages", [
        'content' => $longMessage,
    ])->assertCreated();

    $title = $conversation->fresh()->title;

    expect(mb_strlen($title))->toBeLessThanOrEqual(60)
        ->and($title)->toEndWith('…')
        ->and($conversation->messages()->firstOrFail()->content)->toBe(trim($longMessage));
});

// ─── Pin ───────────────────────────────────────────────────────────────────

it('menyematkan dan melepas sematan percakapan', function () {
    $conversation = aiConversationFor($this->user);
    $this->actingAs($this->user);

    $this->postJson("/api/ai/conversations/{$conversation->id}/pin", ['pinned' => true])
        ->assertOk()
        ->assertJsonPath('data.pinned', true);

    expect($conversation->fresh()->pinned_at)->not->toBeNull();

    $this->postJson("/api/ai/conversations/{$conversation->id}/pin", ['pinned' => false])
        ->assertOk()
        ->assertJsonPath('data.pinned', false)
        ->assertJsonPath('data.pinned_at', null);

    expect($conversation->fresh()->pinned_at)->toBeNull();
});

// ─── Isolasi data antar pengguna ──────────────────────────────────────────

it('tidak dapat membaca percakapan pengguna lain', function () {
    $otherConversation = aiConversationFor($this->other);
    $this->actingAs($this->user);

    $this->getJson("/api/ai/conversations/{$otherConversation->id}")->assertNotFound();
    $this->getJson('/api/ai/conversations')
        ->assertOk()
        ->assertJsonPath('meta.total', 0);
});

it('tidak dapat mengubah judul percakapan pengguna lain', function () {
    $otherConversation = aiConversationFor($this->other, ['title' => 'Asli']);
    $this->actingAs($this->user);

    $this->patchJson("/api/ai/conversations/{$otherConversation->id}", ['title' => 'Diubah'])
        ->assertNotFound();

    expect($otherConversation->fresh()->title)->toBe('Asli');
});

it('tidak dapat menghapus percakapan pengguna lain', function () {
    $otherConversation = aiConversationFor($this->other);
    $this->actingAs($this->user);

    $this->deleteJson("/api/ai/conversations/{$otherConversation->id}")->assertNotFound();

    expect(AiConversation::find($otherConversation->id))->not->toBeNull();
});

it('tidak dapat menyimpan pesan ke percakapan pengguna lain', function () {
    $otherConversation = aiConversationFor($this->other);
    $this->actingAs($this->user);

    $this->postJson("/api/ai/conversations/{$otherConversation->id}/messages", [
        'content' => 'Pesan ilegal',
    ])->assertNotFound();

    expect($otherConversation->messages()->count())->toBe(0);
});

it('tidak dapat menyematkan percakapan pengguna lain', function () {
    $otherConversation = aiConversationFor($this->other);
    $this->actingAs($this->user);

    $this->postJson("/api/ai/conversations/{$otherConversation->id}/pin", ['pinned' => true])
        ->assertNotFound();

    expect($otherConversation->fresh()->pinned_at)->toBeNull();
});

// ─── Validasi ──────────────────────────────────────────────────────────────

it('menolak input percakapan yang tidak valid', function () {
    $conversation = aiConversationFor($this->user);
    $this->actingAs($this->user);

    $this->postJson('/api/ai/conversations', ['title' => str_repeat('a', 121)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('title');

    $this->postJson('/api/ai/conversations', ['message' => str_repeat('a', 10001)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('message');

    $this->patchJson("/api/ai/conversations/{$conversation->id}", ['title' => '   '])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('title');

    $this->postJson("/api/ai/conversations/{$conversation->id}/messages", ['content' => '   '])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('content');

    $this->postJson("/api/ai/conversations/{$conversation->id}/messages", ['content' => str_repeat('a', 10001)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('content');

    $this->postJson("/api/ai/conversations/{$conversation->id}/pin", ['pinned' => 'mungkin'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('pinned');

    $this->getJson('/api/ai/conversations?per_page=101')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('per_page');

    $this->getJson("/api/ai/conversations/{$conversation->id}?per_page=0")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('per_page');
});

// ─── Autentikasi ───────────────────────────────────────────────────────────

it('memerlukan login untuk seluruh endpoint percakapan', function () {
    $conversation = aiConversationFor($this->user);

    $this->getJson('/api/ai/conversations')->assertUnauthorized();
    $this->postJson('/api/ai/conversations', [])->assertUnauthorized();
    $this->getJson("/api/ai/conversations/{$conversation->id}")->assertUnauthorized();
    $this->patchJson("/api/ai/conversations/{$conversation->id}", ['title' => 'X'])->assertUnauthorized();
    $this->deleteJson("/api/ai/conversations/{$conversation->id}")->assertUnauthorized();
    $this->postJson("/api/ai/conversations/{$conversation->id}/pin", ['pinned' => true])->assertUnauthorized();
    $this->postJson("/api/ai/conversations/{$conversation->id}/messages", ['content' => 'Halo'])->assertUnauthorized();
});
