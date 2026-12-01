<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ArchivedCapstone extends Model
{
    protected $table = 'archived_capstones';

    protected $fillable = [
        'title',
        'abstract',
        'authors',
        'adviser',
        'program',
        'department',
        'institution',
        'publication_date',
        'metadata_image_path',
        'metadata_image_paths',
        'ocr_text',
        'status',
        'reviewed_by',
        'reviewed_at',
        'approved_by',
        'approved_at',
        'return_reason',
        'is_best',
        'views_count',
        'total_score',
        'panelist_evaluation_paths',
    ];

    protected function casts(): array
    {
        return [
            'authors' => 'array',
            'metadata_image_paths' => 'array',
            'reviewed_at' => 'datetime',
            'approved_at' => 'datetime',
            'is_best' => 'boolean',
            'views_count' => 'integer',
            'total_score' => 'decimal:2',
            'panelist_evaluation_paths' => 'array',
        ];
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
