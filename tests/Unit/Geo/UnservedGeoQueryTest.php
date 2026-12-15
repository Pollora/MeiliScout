<?php

declare(strict_types=1);

use Pollora\MeiliScout\Geo\UnservedGeoQuery;

/**
 * @param  array<string, mixed>  $vars
 * @param  array<string, mixed>|null  $meiliscout
 */
function geoWpQuery(array $vars, ?array $meiliscout = null): WP_Query
{
    $query = new WP_Query;
    $query->query_vars = $vars;

    if ($meiliscout !== null) {
        $query->meiliscout = $meiliscout;
    }

    return $query;
}

const GEO_VARS = ['meiliscout_geo' => ['lat' => 43.2927, 'lng' => 5.5701]];

test('it hooks the answer after QueryIntegration, and the counts that follow', function () {
    new UnservedGeoQuery;

    $hooks = array_map(static fn (array $call): array => [$call[0], $call[2] ?? 10, $call[3] ?? 1], wpCalls('add_filter'));

    expect($hooks)->toBe([
        ['posts_pre_query', PHP_INT_MAX, 2],
        ['found_posts_query', PHP_INT_MAX, 2],
        ['found_posts', PHP_INT_MIN, 2],
    ]);
});

test('a geo query Meilisearch could not reach returns no post, and says why', function () {
    $query = geoWpQuery(GEO_VARS, ['served' => false, 'reason' => 'unreachable']);

    expect((new UnservedGeoQuery)->answer(null, $query))->toBe([])
        ->and($query->meiliscout['geo_unserved'])->toBe('unreachable')
        ->and($query->meiliscout['distances'])->toBe([])
        ->and($query->meiliscout['served'])->toBeFalse()
        ->and($query->found_posts)->toBe(0)
        ->and($query->max_num_pages)->toBe(0);
});

test('a geo query nothing served is not_served when no reason was given', function () {
    $query = geoWpQuery(GEO_VARS);

    expect((new UnservedGeoQuery)->answer(null, $query))->toBe([])
        ->and($query->meiliscout)->toBe(['geo_unserved' => 'not_served', 'distances' => []]);
});

test('an unserved query has no distances, and keeps what else the integration recorded', function () {
    $query = geoWpQuery(GEO_VARS, ['reason' => 'engine_error', 'distances' => [3 => 120], 'params' => ['q' => '']]);

    (new UnservedGeoQuery)->answer(null, $query);

    expect($query->meiliscout['distances'])->toBe([])
        ->and($query->meiliscout['params'])->toBe(['q' => ''])
        ->and($query->meiliscout['geo_unserved'])->toBe('engine_error');
});

test('what Meilisearch or another plugin answered is left alone', function () {
    $query = geoWpQuery(GEO_VARS);
    $posts = [new WP_Post(1)];

    expect((new UnservedGeoQuery)->answer($posts, $query))->toBe($posts)
        ->and(isset($query->meiliscout))->toBeFalse();
});

test('a query that asks for no area is left to MySQL', function () {
    $query = geoWpQuery(['post_type' => 'page']);

    expect((new UnservedGeoQuery)->answer(null, $query))->toBeNull()
        ->and(isset($query->meiliscout))->toBeFalse();
});

test('no SELECT FOUND_ROWS() runs after a query answered here, and the count stays 0', function () {
    $unserved = geoWpQuery(GEO_VARS, ['geo_unserved' => 'unreachable']);
    $served = geoWpQuery(GEO_VARS, ['served' => true]);
    $plain = geoWpQuery([]);
    $filters = new UnservedGeoQuery;

    expect($filters->skipFoundRowsQuery('SELECT FOUND_ROWS()', $unserved))->toBe('')
        ->and($filters->skipFoundRowsQuery('SELECT FOUND_ROWS()', $served))->toBe('SELECT FOUND_ROWS()')
        ->and($filters->skipFoundRowsQuery('SELECT FOUND_ROWS()', $plain))->toBe('SELECT FOUND_ROWS()')
        ->and($filters->foundPosts(12, $unserved))->toBe(0)
        ->and($filters->foundPosts('12', $unserved))->toBe(0)
        ->and($filters->foundPosts(12, $served))->toBe(12)
        ->and($filters->foundPosts('7', $plain))->toBe('7');
});
