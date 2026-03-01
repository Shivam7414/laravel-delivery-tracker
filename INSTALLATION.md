# 📚 Installation Guide

## Prerequisites

- PHP 8.1 or higher
- Laravel 10.x or 11.x
- Redis 6.x or higher
- Google Maps API key

## Step-by-Step Installation

### 1. Install via Composer

```bash
composer require shivam/laravel-delivery-tracker
```

The package will auto-register via Laravel's package discovery.

### 2. Publish Configuration (Optional)

```bash
php artisan vendor:publish --tag=delivery-tracker-config
```

This creates `config/delivery-tracker.php` where you can customize everything.

### 3. Run Migrations (Optional)

```bash
php artisan migrate
```

This creates two optional tables:
- `delivery_locations` - Store location history in database (in addition to Redis)
- `delivery_api_logs` - Track Google Maps API usage and costs

**Note:** The package works perfectly with just Redis. These tables are for analytics.

### 4. Set Environment Variables

Add to your `.env` file:

```env
# Required
GOOGLE_MAPS_API_KEY=your-google-maps-api-key-here

# Optional (defaults shown)
DELIVERY_TRACKER_REDIS_CONNECTION=default
DELIVERY_TRACKER_MIN_INTERVAL=2
DELIVERY_TRACKER_BROADCASTING=true
```

### 5. Get Google Maps API Key

1. Go to [Google Cloud Console](https://console.cloud.google.com/)
2. Create a new project or select existing
3. Enable "Distance Matrix API"
4. Create API key under "Credentials"
5. Restrict the key to Distance Matrix API for security

### 6. Configure Your Model

Add the trait to your model (Order, Ride, Delivery, etc.):

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use DeliveryTracker\Traits\HasDeliveryTracking;

class Order extends Model
{
    use HasDeliveryTracking;
    
    // Your existing code stays the same!
}
```

### 7. Configure Field Mapping (If Needed)

If your model uses different field names, edit `config/delivery-tracker.php`:

```php
'fields' => [
    'pickup_latitude' => 'from_lat',        // Your field name
    'pickup_longitude' => 'from_lng',       // Your field name
    'destination_latitude' => 'to_lat',     // Your field name
    'destination_longitude' => 'to_lng',    // Your field name
    'agent_id' => 'driver_id',              // Your field name
    'status' => 'order_status',             // Your field name
],
```

### 8. Add Routes

Add to your `routes/api.php`:

```php
use App\Http\Controllers\Api\DeliveryTrackingController;

Route::middleware('auth:sanctum')->group(function () {
    // Driver updates location
    Route::post('/orders/{order}/location', [DeliveryTrackingController::class, 'updateLocation']);
    
    // Customer views tracking
    Route::get('/orders/{order}/tracking', [DeliveryTrackingController::class, 'getTracking']);
    
    // Location history
    Route::get('/orders/{order}/location-history', [DeliveryTrackingController::class, 'getLocationHistory']);
});
```

### 9. Test It!

```bash
# In tinker
php artisan tinker

$order = Order::first();
$tracking = $order->updateLocation([
    'latitude' => 12.9716,
    'longitude' => 77.5946,
]);

dd($tracking);
```

## Configuration for Different Scenarios

### Scenario 1: Food Delivery App

```php
// config/delivery-tracker.php
'statuses' => [
    'picking_up' => ['heading_to_restaurant', 'arriving_at_restaurant'],
    'delivering' => ['picked_up_food', 'on_the_way'],
    'completed' => ['delivered'],
],

'throttle' => [
    'distance_intervals' => [
        0.5 => 1,   // < 500m: check every 1 min (near customer)
        2.0 => 3,   // < 2km: every 3 min
        10.0 => 5,  // < 10km: every 5 min
    ],
],
```

### Scenario 2: Package Delivery

```php
'statuses' => [
    'picking_up' => ['going_to_warehouse'],
    'delivering' => ['out_for_delivery'],
    'completed' => ['delivered', 'customer_signed'],
],

'throttle' => [
    'distance_intervals' => [
        1.0 => 5,   // < 1km: every 5 min
        5.0 => 10,  // < 5km: every 10 min
        999 => 15,  // > 5km: every 15 min (less frequent)
    ],
],
```

### Scenario 3: Ride-Hailing

```php
'statuses' => [
    'picking_up' => ['going_to_pickup'],
    'delivering' => ['passenger_onboard'],
    'completed' => ['trip_completed'],
],

'throttle' => [
    'distance_intervals' => [
        0.5 => 2,   // Frequent updates for accuracy
        2.0 => 3,
        5.0 => 5,
    ],
],
```

## Broadcasting Setup (Optional)

### Using Laravel Reverb

```bash
php artisan install:broadcasting
```

### Using Pusher

Add to `.env`:

```env
BROADCAST_DRIVER=pusher
PUSHER_APP_ID=your-app-id
PUSHER_APP_KEY=your-key
PUSHER_APP_SECRET=your-secret
PUSHER_APP_CLUSTER=your-cluster
```

### Frontend Setup

```bash
npm install --save-dev laravel-echo pusher-js
```

```javascript
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

window.Pusher = Pusher;
window.Echo = new Echo({
    broadcaster: 'pusher',
    key: process.env.MIX_PUSHER_APP_KEY,
    cluster: process.env.MIX_PUSHER_APP_CLUSTER,
});

// Listen for updates
Echo.channel(`delivery.${orderId}`)
    .listen('.location.updated', (data) => {
        console.log('Location updated:', data);
    });
```

## Troubleshooting

### Redis Connection Error

Make sure Redis is running:

```bash
redis-cli ping
# Should return: PONG
```

Check `.env`:

```env
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=null
REDIS_PORT=6379
```

### Google Maps API Error

Check your API key:
- Is Distance Matrix API enabled?
- Is the key restricted properly?
- Is billing enabled on Google Cloud?

Test manually:

```bash
curl "https://maps.googleapis.com/maps/api/distancematrix/json?origins=12.9716,77.5946&destinations=12.2958,76.6394&key=YOUR_KEY"
```

### No Tracking Data Returned

Make sure your model has the required fields:
- pickup_latitude, pickup_longitude
- destination_latitude, destination_longitude
- status (must match configured statuses)

### Broadcasting Not Working

1. Check `.env` has correct broadcast driver
2. Run: `php artisan queue:work` if using queue driver
3. Check browser console for WebSocket errors

## Performance Optimization

### For High Volume (1000+ deliveries)

```env
# Increase intervals to reduce API calls
DELIVERY_TRACKER_MIN_INTERVAL=5

# Use longer TTLs
DELIVERY_TRACKER_TRACKING_TTL=7200
DELIVERY_TRACKER_HISTORY_LIMIT=500

# Reduce broadcast frequency
DELIVERY_TRACKER_BROADCAST_THROTTLE=5
```

### Redis Optimization

```ini
# redis.conf
maxmemory 2gb
maxmemory-policy allkeys-lru
```

## Next Steps

1. ✅ [Read Quick Start Guide](../README.md#quick-start)
2. ✅ [Check Examples](../examples/)
3. ✅ [Customize Configuration](../config/delivery-tracker.php)
4. ✅ [Set Up Broadcasting](#broadcasting-setup-optional)
