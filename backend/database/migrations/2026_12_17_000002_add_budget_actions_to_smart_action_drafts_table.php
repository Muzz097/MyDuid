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
        Schema::table('smart_action_drafts', function (Blueprint $table) {
            $table->foreignId('budget_id')->nullable()->after('transaction_id')->constrained('budgets')->nullOnDelete();
        });

        DB::statement('ALTER TABLE smart_action_drafts DROP CONSTRAINT smart_action_drafts_action_type_chk');
        DB::statement("ALTER TABLE smart_action_drafts ADD CONSTRAINT smart_action_drafts_action_type_chk CHECK (action_type IN ('create_transaction','create_budget','update_budget'))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE smart_action_drafts DROP CONSTRAINT smart_action_drafts_action_type_chk');
        DB::statement("ALTER TABLE smart_action_drafts ADD CONSTRAINT smart_action_drafts_action_type_chk CHECK (action_type IN ('create_transaction'))");

        Schema::table('smart_action_drafts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('budget_id');
        });
    }
};
