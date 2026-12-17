<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Level 1 partners are invited, not created: the admin records who they are
 * and shares a link, and the partner signs up and chooses their own password.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mlm_invites', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('mobile', 20)->unique();
            $table->string('state');
            $table->string('district');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('state')->nullable()->after('mlm_parent_id');
            $table->string('district')->nullable()->after('state');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['state', 'district']);
        });
        Schema::dropIfExists('mlm_invites');
    }
};
