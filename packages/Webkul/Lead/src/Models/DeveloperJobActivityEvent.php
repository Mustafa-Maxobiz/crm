<?php

namespace Webkul\Lead\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Webkul\Lead\Models\DeveloperJobActivity;
use Webkul\User\Models\UserProxy;

class DeveloperJobActivityEvent extends Model
{
    protected $table = 'developer_job_activity_events';

    protected $fillable = ['developer_job_activity_id', 'actor_user_id', 'event_type', 'payload'];

    protected $casts = ['payload' => 'array'];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(UserProxy::modelClass(), 'actor_user_id');
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(DeveloperJobActivity::class, 'developer_job_activity_id');
    }
}
