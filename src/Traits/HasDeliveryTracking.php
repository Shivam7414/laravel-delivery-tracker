<?php

namespace DeliveryTracker\Traits;

use DeliveryTracker\DeliveryTracker;

/**
 * Add this trait to any model to make it trackable!
 * 
 * Example usage:
 * 
 * class Order extends Model {
 *     use HasDeliveryTracking;
 * }
 * 
 * Then simply:
 * $order->updateLocation(['latitude' => 12.34, 'longitude' => 56.78]);
 * $trackingData = $order->getTrackingData();
 */
trait HasDeliveryTracking
{
    /**
     * Update location and get tracking data
     */
    public function updateLocation(array $locationData): array
    {
        return app(DeliveryTracker::class)->updateLocation($this, $locationData);
    }

    /**
     * Get current tracking data
     */
    public function getTrackingData(): ?array
    {
        return app(DeliveryTracker::class)->getTrackingData($this);
    }

    /**
     * Get location history
     */
    public function getLocationHistory(int $limit = 100): array
    {
        return app(DeliveryTracker::class)->getLocationHistory($this, $limit);
    }

    /**
     * Get billing metrics (distance, duration)
     */
    public function getBillingMetrics(): ?array
    {
        return app(DeliveryTracker::class)->getBillingMetrics($this);
    }

    /**
     * Clear all tracking data
     */
    public function clearTracking(): void
    {
        app(DeliveryTracker::class)->clearTracking($this);
    }

    /**
     * Get formatted ETA string
     */
    public function getEtaAttribute(): ?string
    {
        $tracking = $this->getTrackingData();
        return $tracking['eta_formatted'] ?? null;
    }

    /**
     * Get distance remaining
     */
    public function getDistanceRemainingAttribute(): ?string
    {
        $tracking = $this->getTrackingData();
        return $tracking['distance_formatted'] ?? null;
    }

    /**
     * Get delivery progress percentage
     */
    public function getProgressAttribute(): ?float
    {
        $tracking = $this->getTrackingData();
        return $tracking['progress_percent'] ?? null;
    }

    /**
     * Check if driver is stationary
     */
    public function isStationary(): bool
    {
        $tracking = $this->getTrackingData();
        return $tracking['is_stationary'] ?? false;
    }

    /**
     * Get current driver location
     */
    public function getCurrentLocation(): ?array
    {
        $tracking = $this->getTrackingData();
        return $tracking['current_location'] ?? null;
    }
}
