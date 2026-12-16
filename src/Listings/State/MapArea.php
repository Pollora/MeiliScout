<?php

declare(strict_types=1);

namespace Pollora\MeiliScout\Listings\State;

use Pollora\MeiliScout\Geo\GeoPoint;

/**
 * The area a map facet filters on, in the URL: {north},{east},{south},{west},
 * in degrees. The client writes the same (resources/listings/area.js,
 * tests/fixtures/listings/map-cases.json).
 */
final class MapArea
{
    /**
     * About a metre on the ground.
     */
    public const int DECIMALS = 5;

    private const string DEGREES = '/^-?\d+(?:\.\d+)?$/';

    /**
     * @return array{north: float, east: float, south: float, west: float}|null Null when it is no area
     */
    public static function parse(string $value): ?array
    {
        $parts = explode(',', $value);

        if (count($parts) !== 4 || preg_grep(self::DEGREES, $parts, PREG_GREP_INVERT) !== []) {
            return null;
        }

        // Adding 0.0 writes -0.0 as 0.0
        [$north, $east, $south, $west] = array_map(static fn (string $part): float => round((float) $part, self::DECIMALS) + 0.0, $parts);

        // A box across the antimeridian has its west east of its east
        if (! GeoPoint::of($north, $east) instanceof GeoPoint || ! GeoPoint::of($south, $west) instanceof GeoPoint || $north < $south) {
            return null;
        }

        return ['north' => $north, 'east' => $east, 'south' => $south, 'west' => $west];
    }

    /**
     * @param  array{north: float, east: float, south: float, west: float}|null  $area
     */
    public static function format(?array $area): string
    {
        return $area === null ? '' : implode(',', array_map(self::number(...), [$area['north'], $area['east'], $area['south'], $area['west']]));
    }

    /**
     * A coordinate as JavaScript prints it: 48.85, 2, -0.12.
     */
    public static function number(float $degrees): string
    {
        return rtrim(rtrim(number_format($degrees, self::DECIMALS, '.', ''), '0'), '.');
    }
}
