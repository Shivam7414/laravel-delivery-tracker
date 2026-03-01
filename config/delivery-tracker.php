<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trackable Model
    |--------------------------------------------------------------------------
    |
    | The model that represents your delivery/ride/order. This can be ANY model.
    | Just make sure it uses the HasDeliveryTracking trait.
    |
    */

    'trackable_model' => env('DELIVERY_TRACKER_MODEL', 'App\\Models\\Ride'),

    /*
    |--------------------------------------------------------------------------
    | Agent Model
    |--------------------------------------------------------------------------
    |
    | The model that represents your delivery agent/driver. Optional.
    |
    */

    'agent_model' => env('DELIVERY_TRACKER_AGENT_MODEL', 'App\\Models\\DeliveryAgent'),

    /*
    |--------------------------------------------------------------------------
    | Google Maps API Key
    |--------------------------------------------------------------------------
    |
    | Your Google Distance Matrix API key. Required for ETA calculations.
    |
    */

    'google_maps_api_key' => env('GOOGLE_MAPS_API_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Redis Connection
    |--------------------------------------------------------------------------
    |
    | Redis connection name to use for tracking data.
    |
    */

    'redis_connection' => env('DELIVERY_TRACKER_REDIS_CONNECTION', 'default'),

    /*
    |--------------------------------------------------------------------------
    | Redis Key Prefix
    |--------------------------------------------------------------------------
    |
    | Prefix for all Redis keys used by this package. Prevents key collisions.
    |
    */

    'redis_prefix' => env('DELIVERY_TRACKER_REDIS_PREFIX', 'delivery_tracker'),

    /*
    |--------------------------------------------------------------------------
    | API Throttle Settings
    |--------------------------------------------------------------------------
    |
    | Control how often Google Maps API is called based on distance remaining.
    | This is the key to saving 98% on API costs!
    |
    */

    'throttle' => [
        'enabled' => env('DELIVERY_TRACKER_THROTTLE_ENABLED', true),
        
        // Minimum interval between API calls (in minutes)
        'min_interval' => env('DELIVERY_TRACKER_MIN_INTERVAL', 2),
        
        // Distance-based intervals (distance in km => interval in minutes)
        'distance_intervals' => [
            0.5 => 2,   // < 500m: check every 2 min
            1.0 => 3,   // < 1km: every 3 min
            2.0 => 4,   // < 2km: every 4 min
            5.0 => 6,   // < 5km: every 6 min
            10.0 => 8,  // < 10km: every 8 min
            999 => 10,  // > 10km: every 10 min
        ],
        
        // When stationary, use longer interval
        'stationary_interval' => env('DELIVERY_TRACKER_STATIONARY_INTERVAL', 15),
    ],

    /*
    |--------------------------------------------------------------------------
    | Detection Settings
    |--------------------------------------------------------------------------
    |
    | Configure automatic detection features.
    |
    */

    'detection' => [
        // Automatically detect when driver arrives at pickup/destination
        'auto_arrival' => env('DELIVERY_TRACKER_AUTO_ARRIVAL', true),
        'arrival_threshold' => env('DELIVERY_TRACKER_ARRIVAL_THRESHOLD', 100), // meters
        
        // Detect when driver is stationary
        'stationary_enabled' => env('DELIVERY_TRACKER_STATIONARY_ENABLED', true),
        'stationary_speed_threshold' => env('DELIVERY_TRACKER_STATIONARY_SPEED', 0.5), // km/h
        'stationary_distance_threshold' => env('DELIVERY_TRACKER_STATIONARY_DISTANCE', 5), // meters
        
        // Detect when driver is going wrong direction
        'wrong_direction_enabled' => env('DELIVERY_TRACKER_WRONG_DIRECTION', true),
        'wrong_direction_threshold' => env('DELIVERY_TRACKER_WRONG_DIRECTION_THRESHOLD', 5), // meters
        'wrong_direction_count' => env('DELIVERY_TRACKER_WRONG_DIRECTION_COUNT', 3), // consecutive updates
    ],

    /*
    |--------------------------------------------------------------------------
    | Route Learning
    |--------------------------------------------------------------------------
    |
    | Enable machine learning for route factors and traffic patterns.
    |
    */

    'learning' => [
        'route_factor_enabled' => env('DELIVERY_TRACKER_ROUTE_LEARNING', true),
        'traffic_factor_enabled' => env('DELIVERY_TRACKER_TRAFFIC_LEARNING', true),
        'default_route_factor' => env('DELIVERY_TRACKER_DEFAULT_ROUTE_FACTOR', 1.3),
        'default_traffic_factor' => env('DELIVERY_TRACKER_DEFAULT_TRAFFIC_FACTOR', 1.0),
    ],

    /*
    |--------------------------------------------------------------------------
    | Broadcasting Settings
    |--------------------------------------------------------------------------
    |
    | Configure WebSocket broadcasting for real-time updates.
    |
    */

    'broadcasting' => [
        'enabled' => env('DELIVERY_TRACKER_BROADCASTING', true),
        
        // Channel name pattern (use {id} placeholder)
        'channel_pattern' => env('DELIVERY_TRACKER_CHANNEL', 'delivery.{id}'),
        
        // Event names
        'location_event' => 'location.updated',
        'status_event' => 'status.updated',
        
        // Throttle broadcasts to avoid overwhelming clients
        'throttle_seconds' => env('DELIVERY_TRACKER_BROADCAST_THROTTLE', 3),
        
        // Use sync queue for critical events (arrival, status changes)
        'critical_sync' => env('DELIVERY_TRACKER_CRITICAL_SYNC', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Caching Settings
    |--------------------------------------------------------------------------
    |
    | TTL settings for various cached data.
    |
    */

    'cache' => [
        'tracking_ttl' => env('DELIVERY_TRACKER_TRACKING_TTL', 3600), // 1 hour
        'location_history_ttl' => env('DELIVERY_TRACKER_HISTORY_TTL', 86400), // 24 hours
        'location_history_limit' => env('DELIVERY_TRACKER_HISTORY_LIMIT', 1000), // max points
        'eta_cache_ttl' => env('DELIVERY_TRACKER_ETA_CACHE_TTL', 300), // 5 minutes
        'billing_ttl' => env('DELIVERY_TRACKER_BILLING_TTL', 604800), // 7 days
    ],

    /*
    |--------------------------------------------------------------------------
    | Logging
    |--------------------------------------------------------------------------
    |
    | Enable detailed logging for debugging and monitoring.
    |
    */

    'logging' => [
        'enabled' => env('DELIVERY_TRACKER_LOGGING', true),
        'channel' => env('DELIVERY_TRACKER_LOG_CHANNEL', 'stack'),
        'log_api_calls' => env('DELIVERY_TRACKER_LOG_API_CALLS', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Database Tables
    |--------------------------------------------------------------------------
    |
    | Customize table names if needed. Leave null to use package defaults.
    |
    */

    'tables' => [
        'locations' => env('DELIVERY_TRACKER_LOCATIONS_TABLE', 'delivery_locations'),
        'api_logs' => env('DELIVERY_TRACKER_API_LOGS_TABLE', 'delivery_api_logs'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Coordinate Fields
    |--------------------------------------------------------------------------
    |
    | Customize field names in your trackable model. The package will look for
    | these fields to determine pickup and destination coordinates.
    |
    */

    'fields' => [
        // Pickup location fields
        'pickup_latitude' => 'pickup_latitude',
        'pickup_longitude' => 'pickup_longitude',
        
        // Destination fields
        'destination_latitude' => 'destination_latitude',
        'destination_longitude' => 'destination_longitude',
        
        // Agent/Driver field
        'agent_id' => 'delivery_agent_id',
        
        // Status field
        'status' => 'status',
    ],

    /*
    |--------------------------------------------------------------------------
    | Status Values
    |--------------------------------------------------------------------------
    |
    | Map your status values to tracking states. Customize based on your app.
    |
    */

    'statuses' => [
        'pending' => ['pending', 'accepted'],
        'picking_up' => ['picking_up', 'going_to_pickup'],
        'picked_up' => ['picked_up', 'in_progress'],
        'delivering' => ['delivering', 'on_the_way'],
        'completed' => ['completed', 'delivered'],
        'cancelled' => ['cancelled', 'rejected'],
    ],

];
