<?php

namespace DeliveryTracker\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Generic location update event
 * Broadcasts to dynamic channels based on model ID
 */
class LocationUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public Model $model;
    public array $locationData;
    public string $channelName;
    public string $eventName;

    public function __construct(Model $model, array $locationData, string $channelName, string $eventName)
    {
        $this->model = $model;
        $this->locationData = $locationData;
        $this->channelName = $channelName;
        $this->eventName = $eventName;
    }

    /**
     * Get the channels the event should broadcast on
     */
    public function broadcastOn(): Channel
    {
        return new Channel($this->channelName);
    }

    /**
     * Get the event name for broadcasting
     */
    public function broadcastAs(): string
    {
        return $this->eventName;
    }

    /**
     * Get the data to broadcast
     */
    public function broadcastWith(): array
    {
        return $this->locationData;
    }
}
