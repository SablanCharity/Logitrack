<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::dropIfExists('capstone_audits');
        Schema::dropIfExists('capstone_projects');
        Schema::dropIfExists('group_members');
        Schema::dropIfExists('group_rooms');
        Schema::dropIfExists('classroom_members');
        Schema::dropIfExists('classrooms');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException('This migration permanently deletes classroom, group-room, and legacy capstone data and cannot be reversed.');
    }
};
