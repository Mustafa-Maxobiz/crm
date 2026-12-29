<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/** A deliberately opaque invalidation, never a serialized CRM record. */
final class CrmWorkspaceChanged implements ShouldBroadcastNow
{
    public function __construct(private readonly array $recipientIds, private readonly string $scope = 'workspace') {}

    public function broadcastAs(): string
    {
        return 'crm.changed';
    }

    public function broadcastOn(): array
    {
        return array_map(static fn (int $id) => new PrivateChannel('crm.user.'.$id), $this->recipientIds);
    }

    public function broadcastWith(): array
    {
        return ['scope' => $this->scope];
    }
}
