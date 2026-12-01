<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('student_capstone_file_access_requests')) {
            Schema::create('student_capstone_file_access_requests', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('student_capstone_submission_id');
                $table->foreignId('instructor_id');
                $table->string('file_key', 40);
                $table->string('status', 20)->default('pending');
                $table->foreignId('reviewed_by')->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamps();
                $table->index(['student_capstone_submission_id', 'instructor_id', 'file_key', 'status'], 'student_capstone_file_access_lookup');
                $table->foreign('student_capstone_submission_id', 'scfar_submission_fk')
                    ->references('id')->on('student_capstone_submissions')->cascadeOnDelete();
                $table->foreign('instructor_id', 'scfar_instructor_fk')
                    ->references('id')->on('users')->cascadeOnDelete();
                $table->foreign('reviewed_by', 'scfar_reviewer_fk')
                    ->references('id')->on('users')->nullOnDelete();
            });
        }

        // MySQL may have created the table before failing to add a constraint.
        // Add any missing constraints with short names so this migration can be rerun safely.
        if (DB::connection()->getDriverName() === 'mysql') {
            $constraints = [
                'scfar_submission_fk' => fn (Blueprint $table) => $table->foreign('student_capstone_submission_id', 'scfar_submission_fk')
                    ->references('id')->on('student_capstone_submissions')->cascadeOnDelete(),
                'scfar_instructor_fk' => fn (Blueprint $table) => $table->foreign('instructor_id', 'scfar_instructor_fk')
                    ->references('id')->on('users')->cascadeOnDelete(),
                'scfar_reviewer_fk' => fn (Blueprint $table) => $table->foreign('reviewed_by', 'scfar_reviewer_fk')
                    ->references('id')->on('users')->nullOnDelete(),
            ];

            foreach ($constraints as $name => $addConstraint) {
                $exists = DB::table('information_schema.REFERENTIAL_CONSTRAINTS')
                    ->where('CONSTRAINT_SCHEMA', DB::connection()->getDatabaseName())
                    ->where('TABLE_NAME', 'student_capstone_file_access_requests')
                    ->where('CONSTRAINT_NAME', $name)
                    ->exists();

                if (! $exists) {
                    Schema::table('student_capstone_file_access_requests', $addConstraint);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('student_capstone_file_access_requests');
    }
};
