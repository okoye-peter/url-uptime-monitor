<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('monitors', function (Blueprint $table) {
            $table->foreignId('user_id')->after('id')->constrained()->cascadeOnDelete();

            // Drop the global unique constraint and replace with per-user unique
            $table->dropUnique(['url']);
            $table->unique(['user_id', 'url']);
        });
    }

    public function down(): void
    {
        Schema::table('monitors', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'url']);
            $table->dropConstrainedForeignId('user_id');
            $table->unique(['url']);
        });
    }
};
