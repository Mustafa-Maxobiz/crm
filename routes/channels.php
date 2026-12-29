<?php

use Illuminate\Support\Facades\Broadcast;
use Webkul\User\Models\User;

Broadcast::channel('crm.user.{id}', static function (User $user, string $id): bool {
    return (bool) $user->status && (string) $user->id === $id;
}, ['guards' => ['user']]);
