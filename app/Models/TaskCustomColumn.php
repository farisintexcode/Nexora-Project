<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Services\Tasks\TaskDetailColumns;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** M04/M05: a customer data column the Admin added beyond the IWK layout. Riders see its values with the task. */
class TaskCustomColumn extends Model
{
    use HasFactory, HasPublicId;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected static function booted(): void
    {
        static::saved(fn () => TaskDetailColumns::forget());
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
