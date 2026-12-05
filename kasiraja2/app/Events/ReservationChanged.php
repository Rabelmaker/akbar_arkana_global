<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

class ReservationChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public int $merchant_id, public int $reservation_id) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('stores.'.$this->merchant_id.'.reservations')];
    }

    public function broadcastAs(): string
    {
        return 'reservation.changed';
    }

    public function broadcastWith(): array
    {
        return ['merchant_id' => $this->merchant_id, 'reservation_id' => $this->reservation_id];
    }
}
