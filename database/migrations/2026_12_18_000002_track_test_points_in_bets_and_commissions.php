<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Test points must never turn into real cash: record how much of each bet was
 * test points, how much of its payout went back to bonus, and which wallet an
 * MLM commission was paid in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bets', function (Blueprint $table) {
            $table->decimal('test_points_used', 18, 2)->default(0)->after('bonus_used');
            $table->decimal('test_payout', 18, 2)->default(0)->after('payout');
        });

        Schema::table('mlm_commissions', function (Blueprint $table) {
            $table->string('wallet_bucket', 10)->default('cash')->after('direction'); // cash | test
            $table->dropUnique('mlm_commissions_unique_entry');
            $table->unique(['round_id', 'player_id', 'beneficiary_level', 'wallet_bucket'], 'mlm_commissions_unique_entry');
        });
    }

    public function down(): void
    {
        Schema::table('mlm_commissions', function (Blueprint $table) {
            $table->dropUnique('mlm_commissions_unique_entry');
            $table->unique(['round_id', 'player_id', 'beneficiary_level'], 'mlm_commissions_unique_entry');
            $table->dropColumn('wallet_bucket');
        });

        Schema::table('bets', function (Blueprint $table) {
            $table->dropColumn(['test_points_used', 'test_payout']);
        });
    }
};
