<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_capstone_submissions', function (Blueprint $table): void {
            $table->string('completion_certificate_path')->nullable();
            $table->string('english_critic_certificate_path')->nullable();
            $table->string('technical_critic_certificate_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('student_capstone_submissions', function (Blueprint $table): void {
            $table->dropColumn([
                'completion_certificate_path',
                'english_critic_certificate_path',
                'technical_critic_certificate_path',
            ]);
        });
    }
};
