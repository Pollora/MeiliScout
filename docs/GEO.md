# Posts with a place

Store locators, "near you" blocks, a map listing what it shows: MeiliScout queries posts by where they are. Meilisearch filters them within a distance of a point or inside a box (a map's visible area), sorts them by distance, and gives each its distance, in a few milliseconds. Without Meilisearch, a geo query returns no post.

## Declaring where posts keep their place

```php
// functions.php, or a plugin: when plugins are loaded, in every context
add_action('plugins_loaded', function () {
    meiliscout_register_geo('store', 'location');                                // one meta key holding both coordinates
    meiliscout_register_geo('shop', ['lat' => 'latitude', 'lng' => 'longitude']); // or one key each
});
```

**The declaration must run at load time, unconditionally, in every context**: a web request, WP-CLI, cron, the async queue, `admin-ajax`. It lives in memory only. A context that does not run it drops `_geo` from the index settings, the next one puts it back, and each change of the settings has Meilisearch index the whole index again. So no `if (is_admin())`, no hook that only some requests fire.

**Call it from `plugins_loaded` or `init`**: the function exists once MeiliScout is loaded. Called while a mu-plugin or an earlier plugin loads its file, it is a fatal error (`function_exists('meiliscout_register_geo')` tells).

**The places stay private by default.** `_geo` holds exact coordinates, and browsers read the posts index with their search key (listings, suggestions) when it is public. Pass `public: true` as the third argument only for places meant to be seen (a store locator), never for members or classified ads:

```php
meiliscout_register_geo('store', 'location', public: true);
```

A private place still gives each post its distance: it is measured from the post's own meta when the index does not return the place.

**`public` is decided for the whole posts index, not per type.** Meilisearch returns the same fields for every document of an index. As soon as one type declares `public: true`, browsers read `_geo` for the posts of every type with a place, the private ones included. Keep a type whose places must stay hidden on a site where no type is public.

**Private is not confidential.** A private place is not returned, but the engine still lets a browser filter and sort on it with its search key (`_geoRadius`, `_geoBoundingBox`, `_geoPoint`): repeated searches can narrow a place down. Do not index places that must stay secret.

| Stored as | Example |
|---|---|
| ACF's *Google Map* field (and Secure Custom Fields) | `['address' => '…', 'lat' => '43.29', 'lng' => '5.57', 'zoom' => 14]` |
| Meta Box's *Map* field | `'43.29,5.57,14'` |
| Two keys | `latitude` = `43.29`, `longitude` = `5.57` |

The post type must be indexed (*Content › Post types*); the keys need not be. Each document gets `_geo` (`{lat, lng}`), and the posts index can filter and sort on it, **after the next full indexation**. A post without a valid place (empty, a latitude beyond ±90, a longitude beyond ±180) has no `_geo`: geo queries never return it.

The filter `meiliscout/geo_sources` receives the sources by post type (`GeoSource` instances) and may add or remove some.

## Querying

```php
// Within 50 km of Lyon, nearest first
$stores = new WP_Query([
    'post_type' => 'store',
    'meiliscout_geo' => ['lat' => 45.764, 'lng' => 4.8357, 'radius' => 50000], // metres
    'orderby' => 'distance',
]);

foreach ($stores->posts as $store) {
    printf('%s, %.1f km', $store->post_title, $store->distance / 1000);
}

// What a map shows: its visible area
new WP_Query([
    'post_type' => 'store',
    'meiliscout_geo' => ['bounds' => ['north' => 46.1, 'east' => 5.3, 'south' => 45.4, 'west' => 4.4]],
    'posts_per_page' => -1,
]);
```

| `meiliscout_geo` | |
|---|---|
| `lat`, `lng` | The point distances are measured from. Alone: every post with a place, to sort them by distance |
| `radius` | In metres, around the point: above 0 and at most 20,037,509 (half the Earth's circumference), else the query is invalid |
| `bounds` | `north`, `east`, `south`, `west`, in degrees. A box across the antimeridian has its `west` east of its `east` |

`radius` and `bounds` together keep the posts in both. Any other argument of `WP_Query` works alongside, as without `meiliscout_geo`: types, taxonomies, custom fields, search, paging.

- **Only posts with a place** come back, from every post type the query asks for.
- **`'orderby' => 'distance'`** puts the nearest first, whatever `order` says (WordPress's default is `DESC`); `['distance' => 'DESC']` the farthest. Without `lat` and `lng` the query returns no post (`invalid_arg:meiliscout_geo`). It combines with other orders: `'distance title'`, `['distance' => 'ASC', 'date' => 'DESC']`.
- **Each post has its distance** from the point, in metres: `$post->distance`, and by post id in `$query->meiliscout['distances']` (for `'fields' => 'ids'` too). The post is a copy: WordPress's cached post never keeps the distance of a query. `_geo` is among the fields the index returns as soon as one type's places are `public`, for every type then (see above); when none is, the distance is measured from the post's meta.
- **A geo query asks for Meilisearch** on its own: no `use_meilisearch` needed.
- **An argument that is not an area** (a radius without a point, bounds with the south above the north, a latitude beyond 90, an order by distance without a point) returns **no post**, with `$query->meiliscout['geo_unserved'] = 'invalid_arg:meiliscout_geo'`: MySQL would ignore it and return every post.

## When Meilisearch does not answer

MySQL knows no distance: left to it, a geo query would return every post. So a geo query Meilisearch does not answer returns **no post** (`found_posts` 0), and `$query->meiliscout['geo_unserved']` says why: `unreachable`, `engine_error`, `geo_not_indexed` (no full indexation since the declaration: only a full indexation writes the places, and the admin then shows a reindexation is needed), `invalid_arg:meiliscout_geo`, or `not_served` (the query has `'use_meilisearch' => false`, or the `meiliscout/skip_query_integration` filter kept it on MySQL).

There is no answer from the database: a page that must show something while Meilisearch is down shows its own fallback content, for instance when `$query->meiliscout['geo_unserved']` is set.

## What is left to the theme

The visitor's position (the browser's, or one guessed from their address), and in the listings, a radius around it and a sort by distance. A listing's results show on a map, and filter on its area, with a [map facet](LISTINGS.md#map); outside of the listings, the map itself is the theme's.
