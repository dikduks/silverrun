<?php

namespace App\Policies;

use App\Models\Event;
use App\Models\User;

class EventPolicy
{
    public function operate(User $user, Event $event): bool
    {
        return $event->status === 'active' && in_array($user->role, ['admin', 'operator'], true);
    }

    public function manage(User $user, Event $event): bool
    {
        return $event->status === 'active' && $user->role === 'admin';
    }
}
