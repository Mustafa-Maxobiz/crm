<?php

namespace Webkul\Lead\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Webkul\User\Models\UserProxy;

class DeveloperJobActivity extends Model
{
    public const TYPES = ['interview', 'assessment'];
    public const STATUSES = ['scheduled', 'in_progress', 'completed', 'cancelled'];

    protected $table = 'developer_job_activities';

    protected $fillable = [
        'job_application_id', 'type', 'title', 'assigned_developer_id', 'created_by', 'status',
        'instructions', 'notes', 'review', 'outcome', 'scheduled_start', 'scheduled_end',
        'meeting_location', 'meeting_url', 'assessment_url', 'deadline', 'submission_url',
        'submission_notes', 'completed_at', 'completed_by', 'assignment_version', 'schedule_version',
    ];

    protected $casts = [
        'scheduled_start' => 'datetime', 'scheduled_end' => 'datetime', 'deadline' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function application(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class, 'job_application_id');
    }

    public function developer(): BelongsTo
    {
        return $this->belongsTo(UserProxy::modelClass(), 'assigned_developer_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(UserProxy::modelClass(), 'created_by');
    }

    public function completer(): BelongsTo
    {
        return $this->belongsTo(UserProxy::modelClass(), 'completed_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(DeveloperJobActivityEvent::class, 'developer_job_activity_id');
    }
}
