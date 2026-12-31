<?php

declare(strict_types=1);

namespace Pollora\MeiliScout\Listings\Render;

/**
 * Where the maps' background comes from: OpenStreetMap's tiles unless the
 * site names another server.
 */
final class MapTiles
{
    private const array OPENSTREETMAP = [
        'url' => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
        'attribution' => '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
        'maxZoom' => 19,
    ];

    /**
     * @return array{url: string, attribution: string, maxZoom: int}
     */
    public static function settings(): array
    {
        /**
         * Filters the tiles of the listings' maps.
         *
         * @param  array{url: string, attribution: string, maxZoom: int}  $tiles  A Leaflet URL template
         *                                                                        ({z}, {x}, {y}), the credit its
         *                                                                        provider asks for (HTML), its
         *                                                                        deepest zoom
         */
        $tiles = apply_filters('meiliscout/listings/map_tiles', self::OPENSTREETMAP);
        $tiles = (is_array($tiles) ? $tiles : []) + self::OPENSTREETMAP;

        return [
            'url' => (string) $tiles['url'],
            'attribution' => wp_kses_post((string) $tiles['attribution']),
            'maxZoom' => max(1, (int) $tiles['maxZoom']),
        ];
    }
}
