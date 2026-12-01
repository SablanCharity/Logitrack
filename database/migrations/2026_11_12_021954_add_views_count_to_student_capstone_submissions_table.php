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
        if (! Schema::hasTable('student_capstone_submissions')
            || Schema::hasColumn('student_capstone_submissions', 'views_count')) {
            return;
        }

        Schema::table('student_capstone_submissions', function (Blueprint $table): void {
            $table->unsignedInteger('views_count')->default(0);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('student_capstone_submissions')
            || ! Schema::hasColumn('student_capstone_submissions', 'views_count')) {
            return;
        }

        Schema::table('student_capstone_submissions', function (Blueprint $table): void {
            $table->dropColumn('views_count');
        });
    }
};
