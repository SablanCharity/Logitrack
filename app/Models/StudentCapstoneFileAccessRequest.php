<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentCapstoneFileAccessRequest extends Model
{
    protected $fillable = [
        'student_capstone_submission_id',
        'instructor_id',
        'file_key',
        'status',
        'reviewed_by',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(StudentCapstoneSubmission::class, 'student_capstone_submission_id');
    }

    public function instructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'instructor_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
