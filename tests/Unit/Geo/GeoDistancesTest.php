<?php

declare(strict_types=1);

use Pollora\MeiliScout\Geo\GeoArea;
use Pollora\MeiliScout\Geo\GeoDistances;
use Pollora\MeiliScout\Geo\GeoSources;
use Pollora\MeiliScout\Geo\UnservedGeoQuery;
use Pollora\MeiliScout\Tests\Unit\Indexables\Post\QueryBuilder\MockWPQuery;

afterEach(fn () => GeoSources::reset());

test('a place the index does not return is read from the post itself', function () {
    GeoSources::declare('agency', 'location');
    $GLOBALS['meta']['location'] = [['lat' => '43.2927', 'lng' => '5.5701']];
    wpStub('get_post_type', 'agency');
    $area = GeoArea::of(new MockWPQuery(['meiliscout_geo' => ['lat' => 43.2927, 'lng' => 5.5701]]));

    expect(GeoDistances::ofHits([['ID' => 3]], $area))->toBe([3 => 0]);
});

test('a hit with the distance Meilisearch measured keeps it, and reads no meta', function () {
    $area = GeoArea::of(new MockWPQuery(['meiliscout_geo' => ['lat' => 43.2927, 'lng' => 5.5701]]));

    expect(GeoDistances::ofHits([['ID' => 3, '_geoDistance' => 1234.4]], $area))->toBe([3 => 1234])
        ->and(wpCalls('get_post_meta'))->toBe([]);
});

test('a post of a type with no place has no distance', function () {
    wpStub('get_post_type', 'post');
    $area = GeoArea::of(new MockWPQuery(['meiliscout_geo' => ['lat' => 43.2927, 'lng' => 5.5701]]));

    expect(GeoDistances::ofHits([['ID' => 4]], $area))->toBe([]);
});

test('a geo query Meilisearch could not reach returns no post, and says why', function () {
    $query = new WP_Query;
    $query->query_vars = ['meiliscout_geo' => ['lat' => 43.2927, 'lng' => 5.5701]];
    $query->meiliscout = ['served' => false, 'reason' => 'unreachable'];

    expect((new UnservedGeoQuery)->answer(null, $query))->toBe([])
        ->and($query->meiliscout['geo_unserved'])->toBe('unreachable')
        ->and($query->found_posts)->toBe(0);
});
