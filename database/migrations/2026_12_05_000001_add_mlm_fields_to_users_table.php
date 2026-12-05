<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedTinyInteger('mlm_level')->nullable()->index()->after('referred_by');
            $table->foreignId('mlm_parent_id')->nullable()->after('mlm_level')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('mlm_parent_id');
            $table->dropColumn('mlm_level');
        });
    }
};
