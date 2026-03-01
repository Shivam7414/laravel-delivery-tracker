<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order; // Your model
use Illuminate\Http\Request;

/**
 * Example controller showing how to integrate the delivery tracker
 * Copy this to your app and modify as needed
 */
class DeliveryTrackingController extends Controller
{
    /**
     * Driver app calls this endpoint with GPS updates
     * 
     * POST /api/orders/{order}/location
     */
    public function updateLocation(Request $request, Order $order)
    {
        $validated = $request->validate([
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'speed' => 'nullable|numeric|min:0',
            'bearing' => 'nullable|numeric|between:0,360',
        ]);

        // That's it! The trait does everything
        $trackingData = $order->updateLocation($validated);

        return response()->json([
            'success' => true,
            'data' => $trackingData,
        ]);
    }

    /**
     * Customer app calls this to see delivery status
     * 
     * GET /api/orders/{order}/tracking
     */
    public function getTracking(Order $order)
    {
        $tracking = $order->getTrackingData();

        if (!$tracking) {
            return response()->json([
                'success' => false,
                'message' => 'No tracking data available yet',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $tracking,
        ]);
    }

    /**
     * Get location history (for map polyline)
     * 
     * GET /api/orders/{order}/location-history
     */
    public function getLocationHistory(Request $request, Order $order)
    {
        $limit = $request->input('limit', 100);
        $history = $order->getLocationHistory($limit);

        return response()->json([
            'success' => true,
            'data' => $history,
        ]);
    }

    /**
     * Get billing metrics (for invoice)
     * 
     * GET /api/orders/{order}/billing
     */
    public function getBillingMetrics(Order $order)
    {
        $metrics = $order->getBillingMetrics();

        if (!$metrics) {
            return response()->json([
                'success' => false,
                'message' => 'No billing data available',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $metrics,
        ]);
    }

    /**
     * Clear tracking data (when order is completed/cancelled)
     * 
     * DELETE /api/orders/{order}/tracking
     */
    public function clearTracking(Order $order)
    {
        $order->clearTracking();

        return response()->json([
            'success' => true,
            'message' => 'Tracking data cleared',
        ]);
    }

    /**
     * List multiple deliveries with tracking (N+1 prevention)
     * 
     * GET /api/deliveries/active
     */
    public function listActiveDeliveries()
    {
        $orders = Order::whereIn('status', ['picking_up', 'delivering'])
            ->with(['customer', 'driver'])
            ->get();

        // Bulk load tracking data efficiently
        $trackingData = app(\DeliveryTracker\DeliveryTracker::class)
            ->getBulkTrackingData($orders->pluck('id')->toArray());

        $orders->transform(function ($order) use ($trackingData) {
            $order->tracking = $trackingData[$order->id] ?? null;
            return $order;
        });

        return response()->json([
            'success' => true,
            'data' => $orders,
        ]);
    }
}
