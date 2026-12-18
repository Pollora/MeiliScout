<?php

declare(strict_types=1);

namespace Pollora\MeiliScout\Listings\Definition;

use Pollora\MeiliScout\Geo\GeoPoint;

/**
 * Where a map opens while nothing filters the listing: a centre and a zoom,
 * rather than all its markers in sight.
 */
final readonly class MapView
{
    /** The tiles' own range: the whole world to a building. */
    public const int MAX_ZOOM = 20;

    public function __construct(
        public float $lat,
        public float $lng,
        public int $zoom,
    ) {}

    /**
     * ['lat' => ..., 'lng' => ..., 'zoom' => ...], null when it is not a place and a zoom.
     */
    public static function fromArray(mixed $view): ?self
    {
        if (! is_array($view)) {
            return null;
        }

        $point = GeoPoint::of($view['lat'] ?? null, $view['lng'] ?? null);
        $zoom = $view['zoom'] ?? null;

        if (! $point instanceof GeoPoint || ! is_int($zoom) || $zoom < 0 || $zoom > self::MAX_ZOOM) {
            return null;
        }

        return new self($point->lat, $point->lng, $zoom);
    }

    /**
     * @return array{lat: float, lng: float, zoom: int}
     */
    public function toArray(): array
    {
        return ['lat' => $this->lat, 'lng' => $this->lng, 'zoom' => $this->zoom];
    }
}
