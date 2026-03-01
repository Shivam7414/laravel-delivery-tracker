<?php

namespace DeliveryTracker\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Redis;
use DeliveryTracker\Events\LocationUpdated;

/**
 * Manages WebSocket broadcasting with throttling
 */
class BroadcastManager
{
    private array $config;

    public function __construct(array $config)
    {
        $this->config = $config;
    }

    /**
     * Broadcast location update with throttling
     */
    public function broadcastLocationUpdate(Model $model, array $data): void
    {
        if (!$this->config['enabled']) {
            return;
        }

        $modelId = $model->getKey();
        
        // Check if we should throttle
        if ($this->shouldThrottle($modelId)) {
            return;
        }

        // Determine broadcast mode (sync for critical events)
        $isCritical = $data['is_stationary'] ?? false;
        $mode = ($isCritical && $this->config['critical_sync']) ? 'sync' : 'queue';

        // Build channel name
        $channel = str_replace('{id}', $modelId, $this->config['channel_pattern']);

        // Dispatch event
        event(new LocationUpdated($model, $data, $channel, $this->config['location_event']));

        // Update throttle timestamp
        $this->updateThrottleTimestamp($modelId);
    }

    private function shouldThrottle(int $modelId): bool
    {
        $throttleSeconds = $this->config['throttle_seconds'] ?? 0;
        
        if ($throttleSeconds <= 0) {
            return false;
        }

        $key = "delivery_tracker:broadcast_throttle:{$modelId}";
        $lastBroadcast = Redis::get($key);

        if (!$lastBroadcast) {
            return false;
        }

        $elapsed = now()->timestamp - (int) $lastBroadcast;
        return $elapsed < $throttleSeconds;
    }

    private function updateThrottleTimestamp(int $modelId): void
    {
        $key = "delivery_tracker:broadcast_throttle:{$modelId}";
        $throttleSeconds = $this->config['throttle_seconds'] ?? 0;
        
        if ($throttleSeconds > 0) {
            Redis::setex($key, $throttleSeconds + 10, now()->timestamp);
        }
    }
}
