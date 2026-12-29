<?php

namespace Webkul\Lead\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Webkul\User\Models\UserProxy;

class JobApplicationNotification extends Model
{
    protected $table = 'job_application_notifications';

    protected $fillable = [
        'job_application_id', 'recipient_user_id', 'follow_up_id',
        'event_key', 'payload', 'read_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'read_at' => 'datetime',
    ];

    public function application(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class, 'job_application_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(UserProxy::modelClass(), 'recipient_user_id');
    }

    public function followUp(): BelongsTo
    {
        return $this->belongsTo(JobApplicationFollowUp::class, 'follow_up_id');
    }
}
