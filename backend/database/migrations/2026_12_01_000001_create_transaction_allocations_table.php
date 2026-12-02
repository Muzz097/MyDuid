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
        Schema::create('transaction_allocations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('transaction_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('category_id');
            $table->bigInteger('amount');
            $table->text('description')->nullable();
            $table->timestamps();

            // Deleting the parent transaction also removes its allocations.
            $table->foreign('transaction_id')->references('id')->on('transactions')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign(['category_id', 'user_id'])->references(['id', 'user_id'])->on('categories')->restrictOnDelete();

            $table->index(['transaction_id']);
            $table->index(['user_id', 'category_id']);
        });

        DB::statement('ALTER TABLE transaction_allocations ADD CONSTRAINT transaction_allocations_amount_chk CHECK (amount > 0)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transaction_allocations');
    }
};
