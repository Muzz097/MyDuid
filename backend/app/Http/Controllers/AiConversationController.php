<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAiConversationRequest;
use App\Http\Requests\UpdateAiConversationPinRequest;
use App\Http\Requests\UpdateAiConversationRequest;
use App\Http\Resources\AiConversationResource;
use App\Http\Resources\AiMessageResource;
use App\Models\AiConversation;
use App\Services\AiConversationService;
use Illuminate\Http\Request;

class AiConversationController extends Controller
{
    public function __construct(private readonly AiConversationService $conversations) {}

    /**
     * Temukan percakapan milik pengguna terautentikasi atau lempar 404.
     */
    private function find(Request $request, int|string $id): AiConversation
    {
        return $request->user()->aiConversations()->findOrFail($id);
    }

    /**
     * GET /ai/conversations
     * Daftar percakapan milik pengguna, yang disematkan lebih dulu.
     */
    public function index(Request $request)
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'pinned' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ], [
            'search.max' => 'Pencarian maksimal 100 karakter.',
            'pinned.boolean' => 'Filter pin tidak valid.',
            'per_page.integer' => 'Jumlah per halaman harus bilangan bulat.',
            'per_page.min' => 'Jumlah per halaman minimal 1.',
            'per_page.max' => 'Jumlah per halaman maksimal 100.',
        ]);

        $this->authorize('viewAny', AiConversation::class);

        $query = $request->user()->aiConversations()
            ->with('latestMessage')
            ->withCount('messages');

        if ($search = $request->query('search')) {
            $term = trim((string) $search);

            if ($term !== '') {
                $query->where(function ($sub) use ($term) {
                    $sub->where('title', 'ilike', "%{$term}%")
                        ->orWhereHas('messages', fn ($messages) => $messages->where('content', 'ilike', "%{$term}%"));
                });
            }
        }

        if ($request->filled('pinned')) {
            $request->boolean('pinned')
                ? $query->whereNotNull('pinned_at')
                : $query->whereNull('pinned_at');
        }

        $perPage = min((int) ($request->query('per_page') ?? 20), 100);

        $conversations = $query
            ->orderByRaw('pinned_at IS NULL')
            ->orderByDesc('pinned_at')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        return AiConversationResource::collection($conversations);
    }

    /**
     * POST /ai/conversations
     * Buat percakapan baru, dengan pesan pertama opsional.
     */
    public function store(StoreAiConversationRequest $request)
    {
        $this->authorize('create', AiConversation::class);

        $conversation = $this->conversations->create($request->user(), $request->validated());
        $conversation->load('latestMessage')->loadCount('messages');

        return (new AiConversationResource($conversation))->response()->setStatusCode(201);
    }

    /**
     * GET /ai/conversations/{conversation}
     * Detail percakapan beserta pesan terbaru yang dipaginasi.
     */
    public function show(Request $request, string $conversation)
    {
        $model = $this->find($request, $conversation);
        $this->authorize('view', $model);

        $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ], [
            'per_page.integer' => 'Jumlah per halaman harus bilangan bulat.',
            'per_page.min' => 'Jumlah per halaman minimal 1.',
            'per_page.max' => 'Jumlah per halaman maksimal 100.',
        ]);

        $perPage = min((int) ($request->query('per_page') ?? 50), 100);
        $paginator = $model->messages()->orderByDesc('id')->paginate($perPage);

        // Halaman berisi pesan terbaru, tetapi ditampilkan berurutan lama ke baru.
        $messages = $paginator->getCollection()->reverse()->values();

        $model->load('latestMessage')->loadCount('messages');

        $data = (new AiConversationResource($model))->resolve($request);
        $data['messages'] = AiMessageResource::collection($messages)->resolve($request);

        return response()->json([
            'data' => $data,
            'meta' => [
                'messages' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'has_more' => $paginator->hasMorePages(),
                ],
            ],
        ]);
    }

    /**
     * PATCH /ai/conversations/{conversation}
     * Ganti judul percakapan.
     */
    public function update(UpdateAiConversationRequest $request, string $conversation)
    {
        $model = $this->find($request, $conversation);
        $this->authorize('update', $model);

        $model->update($request->validated());
        $model->refresh()->load('latestMessage')->loadCount('messages');

        return new AiConversationResource($model);
    }

    /**
     * DELETE /ai/conversations/{conversation}
     * Hapus percakapan beserta seluruh pesannya.
     */
    public function destroy(Request $request, string $conversation)
    {
        $model = $this->find($request, $conversation);
        $this->authorize('delete', $model);

        $model->delete();

        return response()->noContent();
    }

    /**
     * POST /ai/conversations/bulk-delete
     * Hapus beberapa percakapan milik pengguna sekaligus.
     */
    public function bulkDestroy(Request $request)
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:50'],
            'ids.*' => ['required', 'integer', 'min:1'],
        ], [
            'ids.required' => 'Pilih minimal satu percakapan untuk dihapus.',
            'ids.array' => 'Daftar percakapan tidak valid.',
            'ids.min' => 'Pilih minimal satu percakapan untuk dihapus.',
            'ids.max' => 'Maksimal 50 percakapan dapat dihapus sekaligus.',
            'ids.*.integer' => 'ID percakapan tidak valid.',
        ]);

        $ids = array_values(array_unique(array_map('intval', $validated['ids'])));
        $deletedCount = $request->user()
            ->aiConversations()
            ->whereIn('id', $ids)
            ->delete();

        return response()->json([
            'data' => [
                'deleted_count' => $deletedCount,
            ],
        ]);
    }

    /**
     * POST /ai/conversations/{conversation}/pin
     * Sematkan atau lepaskan sematan percakapan.
     */
    public function pin(UpdateAiConversationPinRequest $request, string $conversation)
    {
        $model = $this->find($request, $conversation);
        $this->authorize('pin', $model);

        $pinned = $request->boolean('pinned');

        $model->update([
            'pinned_at' => $pinned ? ($model->pinned_at ?? now()) : null,
        ]);

        $model->refresh()->load('latestMessage')->loadCount('messages');

        return new AiConversationResource($model);
    }
}
