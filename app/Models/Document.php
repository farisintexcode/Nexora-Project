<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

/** M04 / Database.md: versioned registry, private source documents and encrypted staging. */
class Document extends Model
{
    public const CLEARED_SCANS = ['clean', 'skipped'];

    use HasFactory, HasPublicId;
    use SoftDeletes;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $hidden = ['caption_ciphertext', 'bucket', 'object_key', 'version_id', 'original_object_key', 'scan_confirmation_ciphertext'];

    protected function casts(): array
    {
        return ['scan_confirmation_ciphertext' => 'encrypted:array', 'caption_ciphertext' => 'encrypted', 'retained_until' => 'immutable_datetime', 'captured_at' => 'immutable_datetime'];
    }

    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    /** The Rider's own photos of one visit, including those kept from the submission it edits. */
    public function scopeProofOfVisit(Builder $query, Task $task, User $rider, ?int $visitId): void
    {
        $query->where('owner_type', 'task')->where('owner_id', $task->id)->where('uploaded_by', $rider->id)->where('document_type_code', 'proof_image')
            ->where(fn (Builder $query) => $query->where('activity_id', $visitId)
                ->orWhereIn('id', DB::table('visit_carried_documents')->where('activity_id', $visitId)->select('document_id')));
    }

    /** Clean, or skipped where the environment does not require a scan. Production always scans. */
    public function isCleared(): bool
    {
        return in_array($this->scan_status, self::CLEARED_SCANS, true);
    }

    public function proofReference(): string
    {
        return 'IMG-'.$this->id.'-'.strtoupper(substr(str_replace('-', '', $this->public_id), -8));
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function submissionDocuments(): HasMany
    {
        return $this->hasMany(TaskSubmissionDocument::class);
    }
}
