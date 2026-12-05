<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mlm_commissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('round_id')->constrained('rounds')->cascadeOnDelete();
            $table->foreignId('player_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('player_level')->nullable();
            $table->foreignId('beneficiary_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedTinyInteger('beneficiary_level')->index(); // 0 = Admin, 1..4 = MLM upline levels
            $table->string('direction', 20)->index(); // 'loss_credit' | 'win_debit'
            $table->decimal('base_amount', 18, 2);
            $table->decimal('percentage', 5, 2);
            $table->decimal('amount', 18, 2); // signed: + credit, - debit
            $table->timestamps();

            $table->unique(['round_id', 'player_id', 'beneficiary_level'], 'mlm_commissions_unique_entry');
            $table->index(['beneficiary_user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mlm_commissions');
    }
};
