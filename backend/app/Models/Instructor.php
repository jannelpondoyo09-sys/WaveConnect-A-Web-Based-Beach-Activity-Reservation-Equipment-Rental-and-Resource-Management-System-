<?php

namespace App\Models;

use App\Support\NameParts;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'first_name', 'middle_name', 'last_name', 'suffix', 'phone', 'qualifications', 'specialties', 'is_available'])]
class Instructor extends Model
{
    protected static function booted(): void
    {
        static::saving(function (Instructor $instructor): void {
            $structuredNameChanged = $instructor->isDirty(['first_name', 'middle_name', 'last_name', 'suffix']);
            if (
                filled($instructor->name)
                && (($instructor->isDirty('name') && ! $structuredNameChanged)
                    || (! filled($instructor->first_name) && ! filled($instructor->last_name)))
            ) {
                foreach (NameParts::split($instructor->name) as $key => $value) {
                    $instructor->{$key} = $value;
                }
            }

            $instructor->name = $instructor->full_name;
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
            'specialties' => 'array',
            'is_available' => 'boolean',
        ];
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(ActivitySchedule::class);
    }
}
