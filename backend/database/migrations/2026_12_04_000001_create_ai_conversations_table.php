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
        Schema::create('ai_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->timestamp('pinned_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'pinned_at']);
            $table->index(['user_id', 'updated_at']);
        });

        DB::statement('ALTER TABLE ai_conversations ADD CONSTRAINT ai_conversations_title_chk CHECK (char_length(title) > 0)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ai_conversations');
    }
};
