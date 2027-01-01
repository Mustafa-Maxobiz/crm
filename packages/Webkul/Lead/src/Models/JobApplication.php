<?php

namespace Webkul\Lead\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Webkul\Activity\Models\ActivityProxy;
use Webkul\User\Models\UserProxy;

class JobApplication extends Model
{
    public const BUCKETS = ['new_application', 'follow_up', 'interview', 'assessment', 'won', 'lost'];

    public const AUTOMATIC_FOLLOW_UP_INTERVALS = [1 => 3, 2 => 5, 3 => 7];

    // Both persisted attempt counters are unsigned tiny integers.
    public const MAX_FOLLOW_UP_ATTEMPTS = 255;

    protected $table = 'job_applications';

    protected $fillable = [
        'job_id', 'external_job_id',
        'company_name', 'position', 'developer_profile', 'developer_profile_user_id', 'country', 'application_date',
        'budget_min', 'budget_max', 'budget_currency',
        'job_description', 'job_description_url', 'application_url', 'job_source_id', 'recruiter_name',
        'recruiter_email', 'recruiter_phone', 'bucket', 'follow_up_mode', 'follow_up_attempt', 'next_follow_up_at',
        'offer_salary', 'offer_currency', 'offer_date', 'expected_joining_date', 'loss_reason', 'loss_notes', 'closed_at',
        'remarks', 'creator_id', 'assigned_user_id',
    ];

    protected $casts = [
        'application_date' => 'date',
        'budget_min' => 'decimal:2',
        'budget_max' => 'decimal:2',
        'next_follow_up_at' => 'datetime',
        'offer_salary' => 'decimal:2',
        'offer_date' => 'date',
        'expected_joining_date' => 'date',
        'closed_at' => 'datetime',
        'archived_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $application) {
            if ($application->isDirty(['job_id', 'external_job_id'])) {
                throw \Illuminate\Validation\ValidationException::withMessages(['external_job_id' => 'The Job ID is permanent and cannot be changed.']);
            }
        });
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('job_applications.archived_at');
    }

    public function formattedBudget(): ?string
    {
        if ($this->budget_min === null && $this->budget_max === null) {
            return null;
        }

        $format = static function ($value): string {
            $num = (float) $value;

            return fmod($num, 1.0) === 0.0
                ? number_format($num, 0)
                : number_format($num, 2);
        };

        $range = match (true) {
            $this->budget_min !== null && $this->budget_max !== null => $format($this->budget_min).' – '.$format($this->budget_max),
            $this->budget_min !== null => 'From '.$format($this->budget_min),
            default => 'Up to '.$format($this->budget_max),
        };

        return trim($range.' '.($this->budget_currency ? strtoupper($this->budget_currency) : ''));
    }

    public function jobSource(): BelongsTo
    {
        return $this->belongsTo(JobSource::class, 'job_source_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(UserProxy::modelClass(), 'creator_id');
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(UserProxy::modelClass(), 'assigned_user_id');
    }

    public function activities(): BelongsToMany
    {
        return $this->belongsToMany(ActivityProxy::modelClass(), 'job_application_activities');
    }

    public function developerActivities(): HasMany
    {
        return $this->hasMany(DeveloperJobActivity::class, 'job_application_id');
    }

    public function followUps(): HasMany
    {
        return $this->hasMany(JobApplicationFollowUp::class, 'job_application_id')->orderBy('attempt_number');
    }

    /** Expose only the pending attempt identifier, not its history or notes. */
    public function scopeWithPendingFollowUpId(Builder $query): Builder
    {
        return $query->addSelect([
            'pending_follow_up_id' => JobApplicationFollowUp::query()
                ->select('id')
                ->whereColumn('job_application_id', 'job_applications.id')
                ->where('status', 'pending')
                ->whereRaw('job_application_follow_ups.attempt_number = job_applications.follow_up_attempt + 1')
                ->orderByDesc('id')
                ->limit(1),
        ]);
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(JobApplicationNotification::class, 'job_application_id');
    }
}
