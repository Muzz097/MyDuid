<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('smart_action_drafts', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 32)->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('conversation_id')->constrained('ai_conversations')->cascadeOnDelete();
            $table->string('action_type', 40);
            $table->json('payload');
            $table->string('status', 20)->default('pending');
            $table->timestamp('expires_at');
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('transaction_id')->nullable()->constrained('transactions')->nullOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'status', 'expires_at']);
            $table->index(['conversation_id', 'status']);
        });

        DB::statement("ALTER TABLE smart_action_drafts ADD CONSTRAINT smart_action_drafts_status_chk CHECK (status IN ('pending','confirmed','cancelled','expired'))");
        DB::statement("ALTER TABLE smart_action_drafts ADD CONSTRAINT smart_action_drafts_action_type_chk CHECK (action_type IN ('create_transaction'))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('smart_action_drafts');
    }
};
