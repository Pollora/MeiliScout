<?php

declare(strict_types=1);

namespace Pollora\MeiliScout\Tests\Unit\Listings;

use Meilisearch\Client;
use Pollora\MeiliScout\Geo\GeoSources;
use Pollora\MeiliScout\Listings\Blocks\BlockDefinitionReader;
use Pollora\MeiliScout\Listings\Blocks\MapPreview;
use Pollora\MeiliScout\Listings\Definition\InvalidListing;
use Pollora\MeiliScout\Listings\Definition\ListingDefinition;
use Pollora\MeiliScout\Listings\Listings;
use Pollora\MeiliScout\Listings\Query\FacetClauses;
use Pollora\MeiliScout\Listings\Query\ListingQuery;
use Pollora\MeiliScout\Listings\Render\MapTiles;
use Pollora\MeiliScout\Listings\Render\Markers;
use Pollora\MeiliScout\Listings\Render\Renderer;
use Pollora\MeiliScout\Listings\Seo\SeoPolicy;
use Pollora\MeiliScout\Listings\State\ListingState;
use Pollora\MeiliScout\Listings\State\UrlCodec;
use Pollora\MeiliScout\Services\IndexNames;

require_once __DIR__.'/standIns.php';

// The cases resources/listings/test/map.test.js runs too, then what only the server does

const MAP_AREA = ['north' => 48.9, 'east' => 2.5, 'south' => 48.75, 'west' => 2.0];

beforeEach(function () {
    freshSite();
    GeoSources::reset();
});

afterEach(function () {
    GeoSources::reset();
    forgetSite();
});

/**
 * @param  array<string, mixed>  $map
 * @param  array<string, mixed>  $args
 */
function mapDefinition(array $map = [], array $args = [], bool $indexed = true): ListingDefinition
{
    GeoSources::declare('post', 'location', public: true);

    if ($indexed) {
        $GLOBALS['wp_options']['meiliscout/last_indexing_structure'] = ['geo' => GeoSources::signature()];
        $GLOBALS['wp_options'][(new \ReflectionClassConstant(IndexNames::class, 'SCHEMA_OPTION'))->getValue()] = ['posts' => 5];
    }

    return declareListing([
        'facets' => ['zone' => ['source' => 'geo', ...$map], 'color' => ['source' => 'meta:color']],
        'public_metas' => ['color', 'price'],
        ...$args,
    ]);
}

/**
 * @param  array<string, mixed>  $args
 * @return list<string>
 */
function mapErrorsOf(array $args): array
{
    try {
        ListingDefinition::fromArray('refused', ['post_types' => ['post'], ...$args]);
    } catch (InvalidListing $invalidListing) {
        return $invalidListing->errors;
    }

    return [];
}

test('an area in the URL is the state and the filter the cases say', function (array $case) {
    $definition = mapDefinition();
    $state = UrlCodec::fromQueryString($definition, $case['query']);

    expect($state->areas)->toEqual($case['areas'])
        ->and(FacetClauses::clause($definition->facet('zone'), $state))->toBe($case['clause'])
        ->and(UrlCodec::queryString($definition, $state))->toBe($case['canonical']);
})->with(function () {
    $cases = [];

    foreach (listingCases('map-cases.json')['cases'] as $case) {
        $cases[$case['name']] = [$case];
    }

    return $cases;
});

test('the client gets the map the cases describe', function () {
    $expected = listingCases('map-cases.json')['facet'];
    $asked = new \ArrayObject;
    mapEngine($this, [], $asked);

    $map = ListingQuery::run(mapDefinition(), new ListingState)->template['facets'][0];

    expect(array_intersect_key($map, $expected))->toEqual(['values' => (object) []] + $expected);
});

test('the markers come from the documents with a place', function () {
    $cases = listingCases('map-cases.json')['markers'];
    $markers = Markers::fromDocuments($cases['documents'], $cases['metas'], $cases['iconTaxonomy']);

    expect(json_decode((string) json_encode($markers), true))->toEqual($cases['expected']);
});

test('the markers of a map without icons have no term', function () {
    $cases = listingCases('map-cases.json')['markers'];
    $markers = Markers::fromDocuments($cases['documents'], $cases['metas']);

    expect(array_column($markers, 'term'))->toBe(['', '']);
});

/**
 * @param  list<array<string, mixed>>  $results
 */
function mapEngine($test, array $results, \ArrayObject $asked): void
{
    $client = (fn () => $this->createStub(Client::class))->call($test);
    $client->method('multiSearch')->willReturnCallback(function (array $queries) use ($results, $asked): array {
        foreach ($queries as $query) {
            $asked->append($query->toArray());
        }

        return ['results' => $results];
    });
    useClient($client);
}

test('a map\'s markers follow the other facets and not its area', function () {
    $asked = new \ArrayObject;
    $place = ['ID' => 7, 'post_title' => 'Lyon', 'url' => 'https://example.test/lyon/', '_geo' => ['lat' => 45.764, 'lng' => 4.8357]];
    $counts = ['facetDistribution' => ['metas.color' => ['red' => 2]]];
    mapEngine($this, [[], $counts, $counts, ['hits' => [$place]], $counts], $asked);

    $result = ListingQuery::run(mapDefinition(['limit' => 50]), new ListingState(values: ['color' => ['red']], areas: ['zone' => MAP_AREA]));

    expect($result->countsError)->toBeNull()
        ->and($asked)->toHaveCount(5)
        // Everything but the map is counted in the area
        ->and($asked[0]['filter'][0])->toContain('_geoBoundingBox([48.9, 2.5], [48.75, 2])')
        ->and($asked[0]['facets'])->toBe([])
        ->and($asked[3]['filter'][0])->toContain("metas.color = 'red'")->not->toContain('48.9')
        ->and($asked[3]['limit'])->toBe(50)
        ->and($asked[3]['attributesToRetrieve'])->toContain('_geo', 'metas.color')
        ->and($asked[4]['facets'])->toBe(['metas.color'])
        ->and(array_column($result->facets['zone']['markers'], 'title'))->toBe(['Lyon'])
        ->and($result->facets['color']['options'][0]['count'])->toBe(2);
});

test('the posts of an area are asked of Meilisearch by place', function () {
    $args = ListingQuery::wpQueryArgs(mapDefinition(), new ListingState(areas: ['zone' => MAP_AREA]));

    expect($args['meiliscout_geo'])->toBe(['bounds' => MAP_AREA])
        ->and(ListingQuery::wpQueryArgs(mapDefinition(), new ListingState))->not->toHaveKey('meiliscout_geo');
});

test('until an indexation wrote the places, the listing is served with an empty map', function () {
    $asked = new \ArrayObject;
    mapEngine($this, [[], []], $asked);

    $result = ListingQuery::run(mapDefinition(indexed: false), new ListingState);

    expect($asked)->toHaveCount(2)
        ->and($result->countsError)->toBeNull()
        ->and($result->facets['zone']['markers'])->toBe([])
        ->and($result->template['facets'][0]['placed'])->toBeNull();
});

test('an area asked for before that says why nothing is counted', function () {
    mapEngine($this, [], new \ArrayObject);

    expect(ListingQuery::run(mapDefinition(indexed: false), new ListingState(areas: ['zone' => MAP_AREA]))->countsError)->toBe('geo_not_indexed');
});

test('a map that only shows ignores an area', function () {
    $state = UrlCodec::fromQueryString(mapDefinition(['filter_on_move' => false]), 'zone=48.9,2.5,48.75,2');

    expect($state->areas)->toBe([]);
});

test('an area stays from a page to another, counts as a filter and is never indexed', function () {
    $state = (new ListingState(areas: ['zone' => MAP_AREA]))->onPage(3);

    expect($state->areaOf('zone'))->toBe(MAP_AREA)
        ->and($state->isActive('zone'))->toBeTrue()
        ->and($state->hasFilters())->toBeTrue()
        ->and(SeoPolicy::reason(mapDefinition(), $state, 10))->toBe('filters');
});

test('a map without places browsers may read is refused', function () {
    $map = ['facets' => ['zone' => ['source' => 'geo']]];

    expect(mapErrorsOf($map))->toBe(['The facet "zone": none of the post types has a place (meiliscout_register_geo()).']);

    GeoSources::declare('post', 'location');
    expect(mapErrorsOf($map)[0])->toContain('declare them public');

    GeoSources::declare('post', 'location', public: true);
    expect(mapErrorsOf($map))->toBe([]);
});

test('a listing has one map, and only a map reads the places', function () {
    GeoSources::declare('post', 'location', public: true);

    expect(mapErrorsOf(['facets' => ['a' => ['source' => 'geo'], 'b' => ['source' => 'geo']]]))->toBe(['A listing has one map at most.'])
        ->and(mapErrorsOf(['facets' => ['a' => ['source' => 'geo', 'type' => 'list']]]))->toBe(['The facet "a": a map, and only a map, reads geo.'])
        ->and(mapErrorsOf(['facets' => ['a' => ['source' => 'author', 'type' => 'map']]]))->toBe(['The facet "a": a map, and only a map, reads geo.']);
});

test('a map draws its markers after a term of their post', function () {
    $definition = mapDefinition(['icons' => ['taxonomy' => 'category', 'urls' => ['news' => 'https://example.test/news.svg'], 'size' => [40, 48]]]);

    expect(Markers::fields($definition))->toContain('taxonomies')
        ->and($definition->map()?->icons?->toClient())->toEqual(['taxonomy' => 'category', 'urls' => (object) ['news' => 'https://example.test/news.svg'], 'size' => [40, 48]])
        ->and(Markers::fields(mapDefinition()))->not->toContain('taxonomies');
});

test('a map\'s icons are one size, given once or as a width and a height', function (mixed $size, array $expected) {
    $icons = mapDefinition(['icons' => ['taxonomy' => 'category', 'size' => $size]])->map()?->icons;

    expect([$icons?->width, $icons?->height])->toBe($expected);
})->with([
    'the default' => [null, [32, 32]],
    'a square' => [24, [24, 24]],
    'a width and a height' => [[40, 48], [40, 48]],
]);

test('icons that cannot be drawn are refused', function (array $facet, string $error) {
    GeoSources::declare('post', 'location', public: true);

    expect(mapErrorsOf(['facets' => ['zone' => $facet]]))->toBe([$error]);
})->with([
    'no taxonomy' => [['source' => 'geo', 'icons' => ['urls' => []]], 'The facet "zone": icons need a taxonomy that exists (icons.taxonomy).'],
    'not an address' => [['source' => 'geo', 'icons' => ['taxonomy' => 'category', 'urls' => ['news' => 'javascript:alert(1)']]], 'The facet "zone": the icon of "news" must be an address (http, https or a path).'],
    'too big' => [['source' => 'geo', 'icons' => ['taxonomy' => 'category', 'size' => 500]], 'The facet "zone": icons.size must be from 1 to 128 pixels, or a width and a height.'],
    'not a map' => [['source' => 'meta:color', 'icons' => ['taxonomy' => 'category']], 'The facet "zone": only a map has markers to draw with icons.'],
]);

test('a map\'s view is a place and a zoom', function (mixed $view, bool $valid) {
    GeoSources::declare('post', 'location', public: true);
    $errors = mapErrorsOf(['facets' => ['zone' => ['source' => 'geo', 'view' => $view]]]);

    expect($errors)->toBe($valid ? [] : ['The facet "zone": view must be a lat, a lng and a zoom from 0 to 20.']);
})->with([
    'France' => [['lat' => 46.6, 'lng' => 2.4, 'zoom' => 6], true],
    'the whole world' => [['lat' => 0, 'lng' => 0, 'zoom' => 0], true],
    'no zoom' => [['lat' => 46.6, 'lng' => 2.4], false],
    'a zoom as text' => [['lat' => 46.6, 'lng' => 2.4, 'zoom' => '6'], false],
    'too close' => [['lat' => 46.6, 'lng' => 2.4, 'zoom' => 21], false],
    'beyond the pole' => [['lat' => 95, 'lng' => 2.4, 'zoom' => 6], false],
    'not a view' => ['France', false],
]);

test('only a map opens on a view', function () {
    expect(mapErrorsOf(['facets' => ['color' => ['source' => 'meta:color', 'view' => ['lat' => 0, 'lng' => 0, 'zoom' => 1]]]]))
        ->toBe(['The facet "color": only a map opens on a view.']);
});

test('only a map has popups to open from the results', function () {
    expect(mapErrorsOf(['facets' => ['color' => ['source' => 'meta:color', 'popup_from_results' => true]]]))
        ->toBe(['The facet "color": only a map has popups to open from the results.']);
});

test('the map is above the results, with its area as a field of the form', function () {
    $GLOBALS['wp_locale'] = (object) ['month' => [], 'month_abbrev' => [], 'weekday' => [], 'weekday_abbrev' => [], 'meridiem' => []];
    mapEngine($this, [[], [], [], []], new \ArrayObject);
    $result = ListingQuery::run(mapDefinition(args: ['transport' => 'client']), new ListingState);
    $html = Renderer::listing($result, 'https://example.test/stores/');

    expect(strpos($html, 'meiliscout-facet--map'))->toBeGreaterThan(strpos($html, '</form>'))
        ->toBeLessThan(strpos($html, 'data-wp-router-region="meiliscout-listing-'.$result->definition->id.'"'))
        ->and($html)->toContain('<input type="hidden" name="zone" form="'.Renderer::formId($result->definition).'"');

    $still = ListingQuery::run(mapDefinition(['filter_on_move' => false]), new ListingState);
    expect(Renderer::part($still, 'https://example.test/stores/', 'facet', ['facet' => 'zone']))->not->toContain('data-meiliscout-area');
});

test('the tiles are OpenStreetMap\'s, or the ones a filter names', function () {
    expect(MapTiles::settings()['url'])->toStartWith('https://tile.openstreetmap.org/')
        ->and(MapTiles::settings()['attribution'])->toContain('openstreetmap.org/copyright');
});

test('a site names its own tiles, whole or in part', function (mixed $filtered, array $expected) {
    $default = MapTiles::settings();
    $GLOBALS['filters']['meiliscout/listings/map_tiles'] = $filtered;

    expect(MapTiles::settings())->toBe([...$default, ...$expected]);
})->with([
    'another server' => [['url' => 'https://tiles.test/{z}/{x}/{y}.png', 'attribution' => 'Me', 'maxZoom' => 17], ['url' => 'https://tiles.test/{z}/{x}/{y}.png', 'attribution' => 'Me', 'maxZoom' => 17]],
    'another zoom, as text' => [['maxZoom' => '12'], ['maxZoom' => 12]],
    'no zoom' => [['maxZoom' => 0], ['maxZoom' => 1]],
    'nulls' => [['url' => null, 'attribution' => null], ['url' => '', 'attribution' => '']],
    'not settings' => ['nope', []],
]);

test('a map block that only shows says so in its definition', function (array $attributes, array $expected) {
    $facet = ['blockName' => BlockDefinitionReader::FACET, 'attrs' => ['source' => 'geo', 'type' => 'map', ...$attributes]];

    expect(BlockDefinitionReader::read(['innerBlocks' => [$facet]])['facets']['geo'])->toBe(['source' => 'geo', 'type' => 'map', ...$expected]);
})->with([
    'by default' => [[], []],
    'off' => [['filterOnMove' => false, 'display' => 'chips'], ['filter_on_move' => false]],
]);

test('the editor shows the page\'s map before any filter', function () {
    mapDefinition();
    $asked = new \ArrayObject;
    mapEngine($this, [['hits' => [['ID' => 7, 'post_title' => 'Lyon', '_geo' => ['lat' => 45.764, 'lng' => 4.8357]]]]], $asked);

    $preview = MapPreview::of(['post_types' => ['post'], 'facets' => ['zone' => ['source' => 'geo', 'limit' => 20]]]);

    expect(array_column($preview['markers'], 'title'))->toBe(['Lyon'])
        ->and($preview['notice'])->toBeNull()
        ->and($preview['tiles'])->toBe(MapTiles::settings())
        ->and($asked)->toHaveCount(1)
        ->and($asked[0]['limit'])->toBe(20)
        // As no tenant token does it here, the base keeps to published posts
        ->and($asked[0]['filter'][0])->toContain('publish');
});

test('the editor says why its map is empty', function () {
    mapDefinition(indexed: false);
    $map = ['post_types' => ['post'], 'facets' => ['zone' => ['source' => 'geo']]];

    expect(MapPreview::of($map)['notice'])->toContain('run a full indexation')
        // What is wrong with the listing, its own block says
        ->and(MapPreview::of(['post_types' => []] + $map))->toMatchArray(['markers' => [], 'notice' => null]);
});

test('the editor\'s map is empty while Meilisearch fails', function () {
    mapDefinition();
    $client = $this->createStub(Client::class);
    $client->method('multiSearch')->willThrowException(new \RuntimeException('down'));
    useClient($client);

    expect(MapPreview::of(['post_types' => ['post'], 'facets' => ['zone' => ['source' => 'geo']]])['markers'])->toBe([]);
});

test('the maps\' stylesheet is registered', function () {
    wpStub('plugins_url', fn (string $path, string $plugin) => basename($plugin).':'.$path);

    Listings::registerModule();
    $asset = require dirname(__DIR__, 3).'/build/listings/map-style.asset.php';

    expect(wpCalls('wp_register_style')[1])->toBe([Listings::MAP_STYLE, 'src:build/listings/map-style.css', [], $asset['version']]);
});

test('the maps\' stylesheet is loaded with a map only, even when the default look is off', function () {
    $GLOBALS['wp_locale'] = (object) ['month' => [], 'month_abbrev' => [], 'weekday' => [], 'weekday_abbrev' => [], 'meridiem' => []];
    $GLOBALS['filters']['meiliscout/listings/load_styles'] = false;
    wpStub('rest_url', fn (string $path) => 'https://example.test/wp-json/'.$path);
    mapEngine($this, [[], [], [], []], new \ArrayObject);

    declareListing([], 'plain');
    Listings::result('plain');
    expect(wpCalls('wp_enqueue_style'))->toBe([]);

    Listings::result(mapDefinition()->id);
    expect(wpCalls('wp_enqueue_style'))->toBe([[Listings::MAP_STYLE]]);
});
