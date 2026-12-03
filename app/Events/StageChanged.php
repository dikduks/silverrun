<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class StageChanged implements ShouldBroadcastNow
{
    public function __construct(private int $eventId, private string $action, private int $revision) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('silverrun.'.$this->eventId)];
    }

    public function broadcastAs(): string
    {
        return $this->action;
    }

    public function broadcastWith(): array
    {
        return ['revision' => $this->revision];
    }
}
