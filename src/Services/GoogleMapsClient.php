<?php

namespace DeliveryTracker\Services;

use GuzzleHttp\Client;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

/**
 * Google Maps Distance Matrix API client
 */
class GoogleMapsClient
{
    private string $apiKey;
    private Client $httpClient;
    private bool $logApiCalls;

    public function __construct(string $apiKey)
    {
        $this->apiKey = $apiKey;
        $this->httpClient = new Client();
        $this->logApiCalls = config('delivery-tracker.logging.log_api_calls', true);
    }

    /**
     * Get distance and duration from Google Maps API
     *
     * @return array|null ['distance' => float (km), 'duration' => int (seconds)]
     */
    public function getDistanceAndDuration(
        float $originLat,
        float $originLng,
        float $destLat,
        float $destLng
    ): ?array {
        $url = 'https://maps.googleapis.com/maps/api/distancematrix/json';
        
        $startTime = microtime(true);
        
        try {
            $response = $this->httpClient->get($url, [
                'query' => [
                    'origins' => "{$originLat},{$originLng}",
                    'destinations' => "{$destLat},{$destLng}",
                    'key' => $this->apiKey,
                    'mode' => 'driving',
                    'departure_time' => 'now', // For traffic data
                ],
            ]);

            $responseTime = round((microtime(true) - $startTime) * 1000); // ms
            $body = json_decode($response->getBody(), true);

            if ($body['status'] !== 'OK') {
                $this->logApiCall(false, $responseTime, $body['status']);
                Log::error('Google Maps API error', ['status' => $body['status']]);
                return null;
            }

            $element = $body['rows'][0]['elements'][0] ?? null;

            if (!$element || $element['status'] !== 'OK') {
                $this->logApiCall(false, $responseTime, $element['status'] ?? 'UNKNOWN');
                return null;
            }

            $distance = $element['distance']['value'] / 1000; // meters to km
            $duration = $element['duration']['value']; // seconds

            $this->logApiCall(true, $responseTime);

            return [
                'distance' => $distance,
                'duration' => $duration,
            ];

        } catch (\Exception $e) {
            $responseTime = round((microtime(true) - $startTime) * 1000);
            $this->logApiCall(false, $responseTime, 'EXCEPTION');
            
            Log::error('Google Maps API exception', [
                'message' => $e->getMessage(),
                'origin' => "{$originLat},{$originLng}",
                'destination' => "{$destLat},{$destLng}",
            ]);

            return null;
        }
    }

    private function logApiCall(bool $success, int $responseTime, ?string $errorStatus = null): void
    {
        if (!$this->logApiCalls) {
            return;
        }

        try {
            $table = config('delivery-tracker.tables.api_logs', 'delivery_api_logs');
            
            DB::table($table)->insert([
                'service' => 'google_maps',
                'endpoint' => 'distancematrix',
                'success' => $success,
                'response_time_ms' => $responseTime,
                'error_status' => $errorStatus,
                'cost' => 0.005, // $0.005 per request (standard pricing)
                'created_at' => now(),
            ]);
        } catch (\Exception $e) {
            // Silently fail if logging fails
            Log::debug('Failed to log API call', ['error' => $e->getMessage()]);
        }
    }
}
