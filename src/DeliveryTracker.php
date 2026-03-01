<?php

namespace DeliveryTracker;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Event;
use DeliveryTracker\Events\LocationUpdated;
use DeliveryTracker\Services\DistanceCalculator;
use DeliveryTracker\Services\GoogleMapsClient;
use DeliveryTracker\Services\BroadcastManager;

/**
 * Main delivery tracking service
 * Works with ANY Laravel model - completely generic!
 */
class DeliveryTracker
{
    protected GoogleMapsClient $googleMaps;
    protected DistanceCalculator $distanceCalculator;
    protected BroadcastManager $broadcastManager;
    protected array $config;
    protected string $redisConnection;
    protected string $redisPrefix;

    public function __construct()
    {
        $this->config = config('delivery-tracker');
        $this->redisConnection = $this->config['redis_connection'];
        $this->redisPrefix = $this->config['redis_prefix'];
        $this->googleMaps = new GoogleMapsClient($this->config['google_maps_api_key']);
        $this->distanceCalculator = new DistanceCalculator();
        $this->broadcastManager = new BroadcastManager($this->config['broadcasting']);
    }

    /**
     * Track a location update for any model
     *
     * @param Model $model Your delivery/ride/order model
     * @param array $locationData GPS data [latitude, longitude, speed?, bearing?]
     * @return array Tracking response with ETA and distance
     */
    public function updateLocation(Model $model, array $locationData): array
    {
        $modelId = $model->getKey();
        $latitude = $locationData['latitude'];
        $longitude = $locationData['longitude'];
        $speed = $locationData['speed'] ?? null;
        $bearing = $locationData['bearing'] ?? null;

        // Store location in history
        $this->storeLocationHistory($modelId, $latitude, $longitude);

        // Get destination from model
        $destination = $this->getDestination($model);
        
        if (!$destination) {
            return $this->buildResponse($modelId, $latitude, $longitude, null, null, $speed, $bearing);
        }

        // Check if stationary
        $isStationary = $this->detectStationary($modelId, $latitude, $longitude, $speed);

        // Calculate distance to destination
        $distanceToDestination = $this->distanceCalculator->calculateDistance(
            $latitude,
            $longitude,
            $destination['latitude'],
            $destination['longitude']
        );

        // Check if arrived
        if ($this->detectArrival($distanceToDestination)) {
            $this->handleArrival($model, $destination['type']);
        }

        // Determine if we should call Google API
        $shouldCallApi = $this->shouldCallGoogleApi(
            $modelId,
            $distanceToDestination,
            $isStationary
        );

        $eta = null;
        $duration = null;
        $apiDistance = null;

        if ($shouldCallApi) {
            $apiResponse = $this->googleMaps->getDistanceAndDuration(
                $latitude,
                $longitude,
                $destination['latitude'],
                $destination['longitude']
            );

            if ($apiResponse) {
                $eta = $apiResponse['duration'];
                $duration = $apiResponse['duration'];
                $apiDistance = $apiResponse['distance'];
                
                // Learn route factor for future manual calculations
                $this->learnRouteFactor($distanceToDestination, $apiDistance);
                
                // Cache the ETA
                $this->cacheEta($modelId, $eta, $apiDistance);
                
                // Update last API call time
                $this->updateLastApiCall($modelId);
            }
        } else {
            // Use manual calculation
            $cachedData = $this->getCachedEta($modelId);
            if ($cachedData) {
                $eta = $cachedData['eta'];
                $apiDistance = $cachedData['distance'];
            } else {
                $eta = $this->calculateManualEta($distanceToDestination, $speed);
            }
        }

        // Detect wrong direction
        if ($this->config['detection']['wrong_direction_enabled']) {
            $this->detectWrongDirection($modelId, $distanceToDestination);
        }

        // Build response
        $response = $this->buildResponse(
            $modelId,
            $latitude,
            $longitude,
            $destination,
            $eta,
            $speed,
            $bearing,
            $distanceToDestination,
            $apiDistance,
            $isStationary
        );

        // Store tracking data in Redis
        $this->storeTrackingData($modelId, $response);

        // Broadcast update
        if ($this->config['broadcasting']['enabled']) {
            $this->broadcastManager->broadcastLocationUpdate($model, $response);
        }

        // Update billing metrics if applicable
        $this->updateBillingMetrics($model, $latitude, $longitude, $distanceToDestination);

        return $response;
    }

    /**
     * Get current tracking data for a model
     */
    public function getTrackingData(Model $model): ?array
    {
        $modelId = $model->getKey();
        $key = "{$this->redisPrefix}:tracking:{$modelId}";
        
        $data = Redis::connection($this->redisConnection)->get($key);
        
        return $data ? json_decode($data, true) : null;
    }

    /**
     * Get location history for a model
     */
    public function getLocationHistory(Model $model, int $limit = 100): array
    {
        $modelId = $model->getKey();
        $key = "{$this->redisPrefix}:history:{$modelId}";
        
        $history = Redis::connection($this->redisConnection)
            ->lrange($key, 0, $limit - 1);
        
        return array_map(fn($item) => json_decode($item, true), $history);
    }

    /**
     * Get billing metrics for a model
     */
    public function getBillingMetrics(Model $model): ?array
    {
        $modelId = $model->getKey();
        $key = "{$this->redisPrefix}:billing:{$modelId}";
        
        $data = Redis::connection($this->redisConnection)->hgetall($key);
        
        if (empty($data)) {
            return null;
        }

        return [
            'total_distance' => (float) ($data['total_distance'] ?? 0),
            'total_duration' => (int) ($data['total_duration'] ?? 0),
            'started_at' => $data['started_at'] ?? null,
            'ended_at' => $data['ended_at'] ?? null,
        ];
    }

    /**
     * Clear all tracking data for a model
     */
    public function clearTracking(Model $model): void
    {
        $modelId = $model->getKey();
        
        $keys = [
            "{$this->redisPrefix}:tracking:{$modelId}",
            "{$this->redisPrefix}:history:{$modelId}",
            "{$this->redisPrefix}:eta_cache:{$modelId}",
            "{$this->redisPrefix}:last_api_call:{$modelId}",
            "{$this->redisPrefix}:last_distance:{$modelId}",
            "{$this->redisPrefix}:wrong_direction:{$modelId}",
            "{$this->redisPrefix}:billing:{$modelId}",
        ];
        
        Redis::connection($this->redisConnection)->del(...$keys);
    }

    /**
     * Get bulk tracking data for multiple models (N+1 prevention)
     */
    public function getBulkTrackingData(array $modelIds): array
    {
        if (empty($modelIds)) {
            return [];
        }

        $redis = Redis::connection($this->redisConnection);
        $data = [];
        
        foreach ($modelIds as $id) {
            $key = "{$this->redisPrefix}:tracking:{$id}";
            $result = $redis->get($key);
            
            if ($result) {
                $data[$id] = json_decode($result, true);
            }
        }
        
        return $data;
    }

    // ==================== PROTECTED HELPER METHODS ====================

    protected function getDestination(Model $model): ?array
    {
        $fields = $this->config['fields'];
        $status = $model->{$fields['status']};
        
        // Determine if going to pickup or destination based on status
        $pickingUpStatuses = $this->config['statuses']['picking_up'] ?? [];
        
        if (in_array($status, $pickingUpStatuses)) {
            $lat = $model->{$fields['pickup_latitude']} ?? null;
            $lng = $model->{$fields['pickup_longitude']} ?? null;
            $type = 'pickup';
        } else {
            $lat = $model->{$fields['destination_latitude']} ?? null;
            $lng = $model->{$fields['destination_longitude']} ?? null;
            $type = 'destination';
        }
        
        if (!$lat || !$lng) {
            return null;
        }
        
        return [
            'latitude' => (float) $lat,
            'longitude' => (float) $lng,
            'type' => $type,
        ];
    }

    protected function storeLocationHistory(int $modelId, float $lat, float $lng): void
    {
        $key = "{$this->redisPrefix}:history:{$modelId}";
        $maxLimit = $this->config['cache']['location_history_limit'];
        $ttl = $this->config['cache']['location_history_ttl'];
        
        $data = json_encode([
            'latitude' => $lat,
            'longitude' => $lng,
            'timestamp' => now()->timestamp,
        ]);
        
        $redis = Redis::connection($this->redisConnection);
        $redis->lpush($key, $data);
        $redis->ltrim($key, 0, $maxLimit - 1);
        $redis->expire($key, $ttl);
    }

    protected function shouldCallGoogleApi(int $modelId, float $distance, bool $isStationary): bool
    {
        if (!$this->config['throttle']['enabled']) {
            return true;
        }

        if ($isStationary) {
            return false;
        }

        $lastCallTime = $this->getLastApiCallTime($modelId);
        if (!$lastCallTime) {
            return true;
        }

        $minutesSinceLastCall = (now()->timestamp - $lastCallTime) / 60;
        $requiredInterval = $this->getRequiredInterval($distance, $isStationary);

        return $minutesSinceLastCall >= $requiredInterval;
    }

    protected function getRequiredInterval(float $distance, bool $isStationary): int
    {
        if ($isStationary) {
            return $this->config['throttle']['stationary_interval'];
        }

        $intervals = $this->config['throttle']['distance_intervals'];
        
        foreach ($intervals as $threshold => $interval) {
            if ($distance <= $threshold) {
                return $interval;
            }
        }

        return $this->config['throttle']['min_interval'];
    }

    protected function detectStationary(int $modelId, float $lat, float $lng, ?float $speed): bool
    {
        if (!$this->config['detection']['stationary_enabled']) {
            return false;
        }

        $speedThreshold = $this->config['detection']['stationary_speed_threshold'];
        $distanceThreshold = $this->config['detection']['stationary_distance_threshold'];

        // Check speed
        if ($speed !== null && $speed > $speedThreshold) {
            return false;
        }

        // Check distance from last position
        $history = $this->getRecentHistory($modelId, 1);
        if (empty($history)) {
            return false;
        }

        $lastLocation = $history[0];
        $distance = $this->distanceCalculator->calculateDistance(
            $lat,
            $lng,
            $lastLocation['latitude'],
            $lastLocation['longitude']
        );

        return ($distance * 1000) < $distanceThreshold; // Convert km to meters
    }

    protected function detectArrival(float $distance): bool
    {
        if (!$this->config['detection']['auto_arrival']) {
            return false;
        }

        $threshold = $this->config['detection']['arrival_threshold'];
        return ($distance * 1000) <= $threshold; // Convert km to meters
    }

    protected function detectWrongDirection(int $modelId, float $currentDistance): void
    {
        $key = "{$this->redisPrefix}:last_distance:{$modelId}";
        $counterKey = "{$this->redisPrefix}:wrong_direction:{$modelId}";
        
        $redis = Redis::connection($this->redisConnection);
        $lastDistance = $redis->get($key);

        if ($lastDistance !== null) {
            $lastDistance = (float) $lastDistance;
            $threshold = $this->config['detection']['wrong_direction_threshold'] / 1000; // meters to km

            if ($currentDistance > $lastDistance + $threshold) {
                $counter = $redis->incr($counterKey);
                $redis->expire($counterKey, 300); // 5 minutes

                $maxCount = $this->config['detection']['wrong_direction_count'];
                if ($counter >= $maxCount) {
                    Event::dispatch('delivery-tracker.wrong-direction', ['model_id' => $modelId]);
                    $redis->del($counterKey);
                }
            } else {
                $redis->del($counterKey);
            }
        }

        $redis->set($key, $currentDistance);
        $redis->expire($key, 3600);
    }

    protected function handleArrival(Model $model, string $locationType): void
    {
        Event::dispatch('delivery-tracker.arrived', [
            'model' => $model,
            'location_type' => $locationType,
        ]);
    }

    protected function calculateManualEta(float $distance, ?float $speed): int
    {
        $routeFactor = $this->getRouteFactor();
        $trafficFactor = $this->getTrafficFactor();
        $actualDistance = $distance * $routeFactor;

        if ($speed && $speed > 1) {
            $hours = $actualDistance / $speed;
        } else {
            $defaultSpeed = $this->config['learning']['default_route_factor'] ?? 30;
            $hours = $actualDistance / $defaultSpeed;
        }

        $duration = $hours * 3600 * $trafficFactor;
        return max(60, (int) round($duration)); // Minimum 1 minute
    }

    protected function learnRouteFactor(float $straightDistance, float $actualDistance): void
    {
        if (!$this->config['learning']['route_factor_enabled']) {
            return;
        }

        $factor = $actualDistance / $straightDistance;
        $key = "{$this->redisPrefix}:route_factors";
        
        $redis = Redis::connection($this->redisConnection);
        $redis->lpush($key, $factor);
        $redis->ltrim($key, 0, 99); // Keep last 100 samples
    }

    protected function getRouteFactor(): float
    {
        $key = "{$this->redisPrefix}:route_factors";
        $factors = Redis::connection($this->redisConnection)->lrange($key, 0, -1);

        if (empty($factors)) {
            return $this->config['learning']['default_route_factor'];
        }

        $average = array_sum($factors) / count($factors);
        return (float) $average;
    }

    protected function getTrafficFactor(): float
    {
        // Simplified - you can enhance this with time-based learning
        return $this->config['learning']['default_traffic_factor'];
    }

    protected function cacheEta(int $modelId, int $eta, float $distance): void
    {
        $key = "{$this->redisPrefix}:eta_cache:{$modelId}";
        $ttl = $this->config['cache']['eta_cache_ttl'];
        
        $data = json_encode(['eta' => $eta, 'distance' => $distance, 'cached_at' => now()->timestamp]);
        
        Redis::connection($this->redisConnection)->setex($key, $ttl, $data);
    }

    protected function getCachedEta(int $modelId): ?array
    {
        $key = "{$this->redisPrefix}:eta_cache:{$modelId}";
        $data = Redis::connection($this->redisConnection)->get($key);
        
        return $data ? json_decode($data, true) : null;
    }

    protected function updateLastApiCall(int $modelId): void
    {
        $key = "{$this->redisPrefix}:last_api_call:{$modelId}";
        Redis::connection($this->redisConnection)->set($key, now()->timestamp);
    }

    protected function getLastApiCallTime(int $modelId): ?int
    {
        $key = "{$this->redisPrefix}:last_api_call:{$modelId}";
        $time = Redis::connection($this->redisConnection)->get($key);
        
        return $time ? (int) $time : null;
    }

    protected function getRecentHistory(int $modelId, int $limit): array
    {
        $key = "{$this->redisPrefix}:history:{$modelId}";
        $history = Redis::connection($this->redisConnection)->lrange($key, 0, $limit - 1);
        
        return array_map(fn($item) => json_decode($item, true), $history);
    }

    protected function storeTrackingData(int $modelId, array $data): void
    {
        $key = "{$this->redisPrefix}:tracking:{$modelId}";
        $ttl = $this->config['cache']['tracking_ttl'];
        
        Redis::connection($this->redisConnection)->setex($key, $ttl, json_encode($data));
    }

    protected function updateBillingMetrics(Model $model, float $lat, float $lng, float $distance): void
    {
        $fields = $this->config['fields'];
        $status = $model->{$fields['status']};
        
        // Only track for active delivery statuses
        $activeStatuses = array_merge(
            $this->config['statuses']['picked_up'] ?? [],
            $this->config['statuses']['delivering'] ?? []
        );
        
        if (!in_array($status, $activeStatuses)) {
            return;
        }

        $modelId = $model->getKey();
        $key = "{$this->redisPrefix}:billing:{$modelId}";
        $redis = Redis::connection($this->redisConnection);
        
        $exists = $redis->exists($key);
        
        if (!$exists) {
            $redis->hset($key, 'started_at', now()->toDateTimeString());
            $redis->hset($key, 'total_distance', 0);
            $redis->hset($key, 'total_duration', 0);
        }
        
        // Calculate distance from last point
        $history = $this->getRecentHistory($modelId, 2);
        if (count($history) >= 2) {
            $traveledDistance = $this->distanceCalculator->calculateDistance(
                $history[0]['latitude'],
                $history[0]['longitude'],
                $history[1]['latitude'],
                $history[1]['longitude']
            );
            
            $redis->hincrbyfloat($key, 'total_distance', $traveledDistance);
            
            $timeDiff = $history[0]['timestamp'] - $history[1]['timestamp'];
            $redis->hincrby($key, 'total_duration', $timeDiff);
        }
        
        $ttl = $this->config['cache']['billing_ttl'];
        $redis->expire($key, $ttl);
    }

    protected function buildResponse(
        int $modelId,
        float $latitude,
        float $longitude,
        ?array $destination,
        ?int $eta,
        ?float $speed,
        ?float $bearing,
        ?float $distance = null,
        ?float $apiDistance = null,
        bool $isStationary = false
    ): array {
        return [
            'model_id' => $modelId,
            'current_location' => [
                'latitude' => $latitude,
                'longitude' => $longitude,
            ],
            'destination' => $destination,
            'eta_seconds' => $eta,
            'eta_formatted' => $eta ? $this->formatDuration($eta) : null,
            'distance_km' => $distance,
            'distance_formatted' => $distance ? $this->formatDistance($distance) : null,
            'api_distance_km' => $apiDistance,
            'speed_kmh' => $speed,
            'bearing' => $bearing,
            'is_stationary' => $isStationary,
            'progress_percent' => $this->calculateProgress($modelId, $distance),
            'timestamp' => now()->toDateTimeString(),
        ];
    }

    protected function calculateProgress(int $modelId, ?float $currentDistance): ?float
    {
        if ($currentDistance === null) {
            return null;
        }

        $key = "{$this->redisPrefix}:initial_distance:{$modelId}";
        $redis = Redis::connection($this->redisConnection);
        
        $initialDistance = $redis->get($key);
        
        if ($initialDistance === null) {
            $redis->setex($key, 86400, $currentDistance); // 24 hours
            return 0.0;
        }

        $initialDistance = (float) $initialDistance;
        
        if ($initialDistance == 0) {
            return 100.0;
        }

        $progress = (($initialDistance - $currentDistance) / $initialDistance) * 100;
        return max(0, min(100, round($progress, 2)));
    }

    protected function formatDistance(float $km): string
    {
        if ($km < 1) {
            return round($km * 1000) . ' m';
        }
        return round($km, 2) . ' km';
    }

    protected function formatDuration(int $seconds): string
    {
        if ($seconds < 60) {
            return $seconds . ' sec';
        }
        
        $minutes = floor($seconds / 60);
        if ($minutes < 60) {
            return $minutes . ' min';
        }
        
        $hours = floor($minutes / 60);
        $remainingMinutes = $minutes % 60;
        
        return $hours . ' hr ' . $remainingMinutes . ' min';
    }
}
