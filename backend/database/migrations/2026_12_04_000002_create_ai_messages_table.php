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
        Schema::create('ai_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('ai_conversations')->cascadeOnDelete();
            $table->string('role', 20);
            $table->text('content');
            $table->json('metadata')->nullable();
            $table->timestamps();

            // Supports loading messages for one conversation in chronological order.
            $table->index(['conversation_id', 'id']);
        });

        DB::statement("ALTER TABLE ai_messages ADD CONSTRAINT ai_messages_role_chk CHECK (role IN ('user','assistant','system','tool'))");
        DB::statement('ALTER TABLE ai_messages ADD CONSTRAINT ai_messages_content_chk CHECK (char_length(content) > 0)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ai_messages');
    }
};
