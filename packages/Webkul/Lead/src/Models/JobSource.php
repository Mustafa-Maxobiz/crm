<?php

namespace Webkul\Lead\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JobSource extends Model
{
    protected $table = 'job_sources';

    protected $fillable = [
        'name',
        'prefix',
        'sort_order',
        'proposed_by',
        'approved_at',
        'is_show',
    ];

    protected $attributes = [
        'is_show' => false,
    ];

    protected $casts = [
        'is_show' => 'boolean',
        'approved_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $source) {
            if ($source->isDirty('prefix')) {
                throw \Illuminate\Validation\ValidationException::withMessages(['prefix' => 'The source prefix cannot be changed.']);
            }
        });
    }

    public function jobApplications(): HasMany
    {
        return $this->hasMany(JobApplication::class, 'job_source_id');
    }
}
