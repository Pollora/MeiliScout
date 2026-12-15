<?php

declare(strict_types=1);

namespace Pollora\MeiliScout\Tests\Unit\Indexables\Post\QueryBuilder;

use Pollora\MeiliScout\Geo\GeoSources;
use Pollora\MeiliScout\Query\MeiliQueryBuilder;
use Pollora\MeiliScout\Query\UnsupportedQuery;
use Pollora\MeiliScout\Services\IndexNames;
use Pollora\MeiliScout\Services\IndexSettings;

beforeEach(function () {
    $GLOBALS['wp_options'] = [];
    GeoSources::declare('agency', 'location');
    update_option('meiliscout/schema_version', 6);
    update_option('meiliscout/last_indexing_structure', ['post_types' => ['agency'], 'geo' => GeoSources::signature()]);
});

afterEach(fn () => GeoSources::reset());

/**
 * @param  array<string, mixed>  $vars
 * @return array<string, mixed>
 */
function geoParams(array $vars): array
{
    return (new MeiliQueryBuilder)->build(new MockWPQuery(['post_type' => 'agency', 'meiliscout_geo' => ['lat' => 43.2927, 'lng' => 5.5701, 'radius' => 50000], ...$vars]));
}

test('the area is a filter next to the others', function () {
    expect(geoParams([])['filter'])->toBe("post_type = 'agency' AND post_status = 'publish' AND _geoRadius(43.2927, 5.5701, 50000)");
});

test('ordering by distance puts the nearest first, whatever order says', function () {
    expect(geoParams(['orderby' => 'distance'])['sort'])->toBe(['_geoPoint(43.2927, 5.5701):asc'])
        ->and(geoParams(['orderby' => 'distance', 'order' => 'DESC'])['sort'])->toBe(['_geoPoint(43.2927, 5.5701):asc'])
        ->and(geoParams(['orderby' => 'distance title', 'order' => 'ASC'])['sort'])->toBe(['_geoPoint(43.2927, 5.5701):asc', 'post_title_sort:asc']);
});

test('an orderby array may put the farthest first', function () {
    expect(geoParams(['orderby' => ['distance' => 'DESC', 'title' => 'ASC']])['sort'])->toBe(['_geoPoint(43.2927, 5.5701):desc', 'post_title_sort:asc']);
});

test('without meiliscout_geo, distance is no order Meilisearch knows', function () {
    expect((new MeiliQueryBuilder)->build(new MockWPQuery(['orderby' => 'distance']))['sort'])->toBe(['post_date:desc']);
});

test('the places come back with the ids, to measure distances', function () {
    expect(geoParams([])['attributesToRetrieve'])->toBe(['ID', '_geo']);
});

/**
 * The full indexation that recorded the places of these declarations.
 *
 * @param  list<string>  $geo
 */
function indexedPlaces(array $geo): void
{
    update_option('meiliscout/last_indexing_structure', ['post_types' => ['agency'], 'geo' => $geo]);
}

test('without a full indexation since the declaration, the query is left to the fallback, whatever the settings say', function (?array $structure) {
    // Settings pushed by a first save: the index filters on _geo, no document has it yet
    IndexSettings::remember(IndexNames::active('posts'), ['sortableAttributes' => ['post_date', '_geo']]);

    unset($GLOBALS['wp_options']['meiliscout/last_indexing_structure']);

    if ($structure !== null) {
        update_option('meiliscout/last_indexing_structure', $structure);
    }

    expect(fn () => geoParams([]))->toThrow(UnsupportedQuery::class, 'geo_not_indexed');
})->with([
    'no structure stored' => [null],
    'a site indexed before places' => [['post_types' => ['agency']]],
    'places of another type' => [['post_types' => ['agency'], 'geo' => ['shop:latitude,longitude']]],
    'other keys than declared' => [['post_types' => ['agency'], 'geo' => ['agency:place']]],
]);

test('after the full indexation that wrote the places, the query runs', function () {
    indexedPlaces(['agency:location']);

    expect(geoParams([])['filter'])->toContain('_geoRadius');
});

test('a query on a type with no place needs places to be indexed somewhere', function () {
    unset($GLOBALS['wp_options']['meiliscout/last_indexing_structure']);

    expect(fn () => geoParams(['post_type' => 'page']))->toThrow(UnsupportedQuery::class, 'geo_not_indexed');

    indexedPlaces(['agency:location']);

    expect(geoParams(['post_type' => 'page'])['filter'])->toContain('_geoRadius');
});
