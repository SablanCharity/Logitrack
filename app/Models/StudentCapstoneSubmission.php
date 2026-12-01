<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentCapstoneSubmission extends Model
{
    protected $fillable = [
        'submitted_by',
        'title',
        'abstract',
        'adviser',
        'technical_critic',
        'content_hash',
        'submitted_date',
        'study_path',
        'manual_path',
        'system_path',
        'mentee_form_path',
        'completion_certificate_path',
        'english_critic_certificate_path',
        'technical_critic_certificate_path',
        'status',
        'return_reason',
        'views_count',
    ];

    protected function casts(): array
    {
        return [
            'submitted_date' => 'date',
            'views_count' => 'integer',
        ];
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function adviserUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'adviser');
    }

    public function technicalCriticUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technical_critic');
    }

    public function authors(): HasMany
    {
        return $this->hasMany(StudentCapstoneAuthor::class);
    }

    public function fileAccessRequests(): HasMany
    {
        return $this->hasMany(StudentCapstoneFileAccessRequest::class);
    }

    public function filePath(string $file): ?string
    {
        return match ($file) {
            'study' => $this->study_path,
            'manual' => $this->manual_path,
            'system' => $this->system_path,
            'mentee-form' => $this->mentee_form_path,
            'completion-certificate' => $this->completion_certificate_path,
            'english-critic-certificate' => $this->english_critic_certificate_path,
            'technical-critic-certificate' => $this->technical_critic_certificate_path,
            default => abort(404),
        };
    }
}
