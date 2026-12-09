<?php

namespace App\Models;

use App\Enums\QueueStatus;
use App\Support\NameParts;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['customer_name', 'first_name', 'middle_name', 'last_name', 'suffix', 'phone', 'activity_id', 'queue_date', 'queue_number', 'status', 'estimated_wait_minutes', 'called_at', 'started_at', 'completed_at', 'registered_by'])]
class QueueEntry extends Model
{
    protected static function booted(): void
    {
        static::saving(function (QueueEntry $entry): void {
            $structuredNameChanged = $entry->isDirty(['first_name', 'middle_name', 'last_name', 'suffix']);
            if (
                filled($entry->customer_name)
                && (($entry->isDirty('customer_name') && ! $structuredNameChanged)
                    || (! filled($entry->first_name) && ! filled($entry->last_name)))
            ) {
                foreach (NameParts::split($entry->customer_name) as $key => $value) {
                    $entry->{$key} = $value;
                }
            }

            $entry->customer_name = $entry->full_name;
        });
    }

    protected function fullName(): Attribute
    {
        return Attribute::get(fn (): string => NameParts::compose(
            $this->first_name,
            $this->middle_name,
            $this->last_name,
            $this->suffix,
        ));
    }

    protected function casts(): array
    {
        return [
            'queue_date' => 'date',
            'queue_number' => 'integer',
            'status' => QueueStatus::class,
            'estimated_wait_minutes' => 'integer',
            'called_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by');
    }
}
