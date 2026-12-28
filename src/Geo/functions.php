<?php

declare(strict_types=1);

use Pollora\MeiliScout\Geo\GeoSources;
use Pollora\MeiliScout\Geo\InvalidGeoSource;

if (! function_exists('meiliscout_register_geo')) {
    /**
     * Declares where the posts of a type keep their place, for the meiliscout_geo query var.
     *
     * ```php
     * add_action('plugins_loaded', function () {
     *     meiliscout_register_geo('agency', 'location');                               // ACF Google Map, Meta Box map
     *     meiliscout_register_geo('shop', ['lat' => 'latitude', 'lng' => 'longitude']); // two keys
     * });
     * ```
     *
     * Call it from `plugins_loaded` or `init` (the function exists once MeiliScout is loaded), unconditionally,
     * in every context: a request, WP-CLI, cron, an async queue. A context that does not declare drops `_geo`
     * from the index settings, and each change of them has Meilisearch index the whole index again.
     *
     * The posts index gets `_geo` at the next full indexation. The places stay private: browsers, with their
     * search key, read them only when `$public` is true. That choice is the whole index's: once one type is public,
     * browsers read the places of every type. A private place is not returned, but browsers can still filter and
     * sort on it (`_geoRadius`, `_geoPoint`), so private does not mean confidential.
     *
     * @param  string|array{lat: string, lng: string}  $source  A meta key holding both coordinates, or the keys of each
     * @param  bool  $public  Whether browsers may read the places, of every type once one is (a store locator: yes; members, classified ads: no)
     *
     * @throws InvalidGeoSource When the type or the keys are missing
     */
    function meiliscout_register_geo(string $postType, string|array $source, bool $public = false): void
    {
        GeoSources::declare($postType, $source, $public);
    }
}
