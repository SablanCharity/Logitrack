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
        Schema::table('archived_capstones', function (Blueprint $table): void {
            $table->decimal('total_score', 10, 2)->nullable();
            $table->json('panelist_evaluation_paths')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('archived_capstones', function (Blueprint $table): void {
            $table->dropColumn(['total_score', 'panelist_evaluation_paths']);
        });
    }
};
