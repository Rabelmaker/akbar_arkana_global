<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

class OrderChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public int $merchant_id, public int $order_id, public int $event_id) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('stores.'.$this->merchant_id.'.orders')];
    }

    public function broadcastAs(): string
    {
        return 'order.changed';
    }

    public function broadcastWith(): array
    {
        return ['merchant_id' => $this->merchant_id, 'order_id' => $this->order_id, 'event_id' => $this->event_id];
    }
}
