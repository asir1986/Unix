<?php
declare(strict_types=1);

function decode_route_waypoints(string $json): ?array
{
    $points = json_decode($json, true);
    if (!is_array($points) || count($points) < 2 || count($points) > 1000) {
        return null;
    }

    foreach ($points as $point) {
        if (!is_array($point) || count($point) !== 2 ||
            !is_numeric($point[0]) || !is_numeric($point[1])) {
            return null;
        }
        $latitude = (float) $point[0];
        $longitude = (float) $point[1];
        if (!is_finite($latitude) || !is_finite($longitude) ||
            $latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
            return null;
        }
    }

    return $points;
}

function distance_to_route_meters(float $latitude, float $longitude, array $points): float
{
    $earthRadius = 6371000.0;
    $minimum = INF;
    for ($index = 1, $count = count($points); $index < $count; $index++) {
        [$lat1, $lon1] = array_map('floatval', $points[$index - 1]);
        [$lat2, $lon2] = array_map('floatval', $points[$index]);
        $meanLatitude = deg2rad(($latitude + $lat1 + $lat2) / 3);
        $x1 = deg2rad($lon1 - $longitude) * $earthRadius * cos($meanLatitude);
        $y1 = deg2rad($lat1 - $latitude) * $earthRadius;
        $x2 = deg2rad($lon2 - $longitude) * $earthRadius * cos($meanLatitude);
        $y2 = deg2rad($lat2 - $latitude) * $earthRadius;
        $segmentX = $x2 - $x1;
        $segmentY = $y2 - $y1;
        $lengthSquared = $segmentX * $segmentX + $segmentY * $segmentY;
        $position = $lengthSquared > 0
            ? max(0.0, min(1.0, -($x1 * $segmentX + $y1 * $segmentY) / $lengthSquared))
            : 0.0;
        $distanceX = $x1 + $position * $segmentX;
        $distanceY = $y1 + $position * $segmentY;
        $minimum = min($minimum, sqrt($distanceX * $distanceX + $distanceY * $distanceY));
    }

    return $minimum;
}

function verify_route_location(array $route, mixed $latitude, mixed $longitude, mixed $accuracy): array
{
    if (!is_numeric($latitude) || !is_numeric($longitude) || !is_numeric($accuracy)) {
        return ['valid' => false, 'distance_m' => null, 'message' => 'We could not read your location. Try again.'];
    }

    $latitude = (float) $latitude;
    $longitude = (float) $longitude;
    $accuracy = (float) $accuracy;
    if (!is_finite($latitude) || !is_finite($longitude) || !is_finite($accuracy) ||
        $latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180 ||
        $accuracy < 0 || $accuracy > 100) {
        return ['valid' => false, 'distance_m' => null, 'message' => 'Your location is not clear yet. Move to an open area and try again.'];
    }

    $points = decode_route_waypoints((string) $route['waypoints_json']);
    if (!$points) {
        return ['valid' => false, 'distance_m' => null, 'message' => 'This route is unavailable right now. Please contact your manager.'];
    }

    $distance = distance_to_route_meters($latitude, $longitude, $points);
    $limit = (int) $route['corridor_meters'] + $accuracy;
    return [
        'valid' => $distance <= $limit,
        'distance_m' => (int) round($distance),
        'message' => $distance <= $limit ? 'You are on the selected route.' : 'You are not near this route. Move to the route and try again.',
    ];
}
