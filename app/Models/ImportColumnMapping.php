<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M04 / Database.md: versioned registry, private source documents and encrypted staging. */
class ImportColumnMapping extends Model
{
    use HasFactory, HasPublicId;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    /** Prefix of a review selection that keeps a column as one of the Admin's custom columns. */
    public const CUSTOM_PREFIX = 'custom:';

    /** The custom column this workbook column is kept as, if any; it is stored as an ignored template column. */
    public function customColumn(): ?string
    {
        return $this->is_ignored ? ($this->matched_rule_snapshot['custom_column'] ?? null) : null;
    }

    /** The value the review form selects for this column. */
    public function selection(): string
    {
        if ($this->customColumn() !== null) {
            return self::CUSTOM_PREFIX.$this->customColumn();
        }

        return $this->is_ignored ? 'ignore' : ($this->field_id ? (string) $this->field_id : '');
    }

    public static function customFromSelection(string $selection): ?string
    {
        return str_starts_with($selection, self::CUSTOM_PREFIX) ? substr($selection, strlen(self::CUSTOM_PREFIX)) : null;
    }

    protected function casts(): array
    {
        return ['matched_rule_snapshot' => 'array', 'is_ignored' => 'boolean', 'confirmed_at' => 'immutable_datetime', 'confidence' => 'decimal:4'];
    }

    public function import(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class, 'import_batch_id');
    }

    public function field(): BelongsTo
    {
        return $this->belongsTo(ImportField::class, 'field_id');
    }
}
