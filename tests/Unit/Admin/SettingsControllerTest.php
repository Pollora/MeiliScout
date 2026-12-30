<?php

declare(strict_types=1);

namespace Pollora\MeiliScout\Tests\Unit\Admin;

use Pollora\MeiliScout\Admin\Rest\SettingsController;
use Pollora\MeiliScout\Admin\Rest\SetupController;

require_once dirname(__DIR__).'/Listings/wordpress.php';
require_once __DIR__.'/adminAreaFakes.php';

beforeEach(function () {
    freshSite();
    wpStub('wp_remote_request', fn () => ['response' => ['code' => 200], 'body' => '{"containsFilter":false}']);
});

afterEach(fn () => leaveSite());

/**
 * A connected site: the clients made after a save reach this Meilisearch.
 */
function connected(FakeMeili $meili): FakeMeili
{
    $GLOBALS['wp_options']['meiliscout/meili_host'] = MEILI;
    $GLOBALS['wp_options']['meiliscout/meili_key'] = 'saved-admin';
    $GLOBALS['transients']['meiliscout_probe_'.md5(MEILI.'|saved-admin')] = 'available';

    return $meili->install();
}

function saveSettings(array $params): mixed
{
    return (new SettingsController)->update(new \WP_REST_Request($params));
}

it('never sends a key to the app, only whether one is set', function () {
    $GLOBALS['wp_options']['meiliscout/meili_host'] = MEILI;
    $GLOBALS['wp_options']['meiliscout/meili_key'] = 'very-secret-admin';
    $GLOBALS['wp_options']['meiliscout/meili_search_key'] = 'very-secret-search';

    $data = (new SettingsController)->show()->get_data();

    expect($data['admin_key'])->toBe(['set' => true, 'locked' => false])
        ->and($data['search_key'])->toBe(['set' => true, 'locked' => false])
        ->and($data['host'])->toBe(['value' => MEILI, 'locked' => false])
        ->and(json_encode($data))->not->toContain('very-secret');
});

it('shows the settings and what they are when nothing is saved', function () {
    $data = (new SettingsController)->show()->get_data();

    expect($data['admin_key']['set'])->toBeFalse()
        ->and($data['prefix'])->toBe(['value' => '', 'locked' => false, 'effective' => 'example_test'])
        ->and($data['index_names'])->toBe(['example_test_posts', 'example_test_taxonomies'])
        ->and($data['timeout'])->toBe(10)
        ->and($data['batch_size'])->toBeInt()->toBeGreaterThan(0)
        ->and($data['contains_filter'])->toBe(['available' => false, 'enabled' => false, 'error' => null]);
});

it('saves the connection, the prefix and the tuning', function () {
    (new FakeMeili(['GET /health' => ['status' => 'available'], 'PATCH /indexes/shop_posts/settings/pagination' => [202, ['taskUid' => 1]]]))->install();

    saveSettings([
        'host' => ' https://meili.example.test ',
        'admin_key' => 'new-admin',
        'search_key' => 'new-search',
        'prefix' => 'shop',
        'timeout' => '25',
        'batch_size' => 100,
        'max_total_hits' => 4000,
        'realtime' => 'off',
    ]);

    expect($GLOBALS['wp_options'])->toMatchArray([
        'meiliscout/meili_host' => 'https://meili.example.test',
        'meiliscout/meili_key' => 'new-admin',
        'meiliscout/meili_search_key' => 'new-search',
        'meiliscout/meili_index_prefix' => 'shop',
        'meiliscout/http_timeout' => 25,
        'meiliscout/bulk_batch_size' => 100,
        'meiliscout/max_total_hits' => 4000,
    ]);
});

it('leaves a saved key as it is when its field is empty', function () {
    $GLOBALS['wp_options']['meiliscout/meili_key'] = 'kept';
    $GLOBALS['wp_options']['meiliscout/meili_search_key'] = 'kept-too';

    saveSettings(['admin_key' => '  ', 'search_key' => '']);

    expect($GLOBALS['wp_options']['meiliscout/meili_key'])->toBe('kept')
        ->and($GLOBALS['wp_options']['meiliscout/meili_search_key'])->toBe('kept-too');
});

it('removes the search key only when asked to', function (mixed $asked, string $left) {
    $GLOBALS['wp_options']['meiliscout/meili_search_key'] = 'search';

    saveSettings(['clear_search_key' => $asked]);

    expect($GLOBALS['wp_options']['meiliscout/meili_search_key'])->toBe($left);
})->with(['asked' => [true, ''], 'a string' => ['true', 'search'], 'not asked' => [null, 'search']]);

it('does not write what the environment sets', function () {
    putenv('MEILI_HOST=https://env.example.test');
    putenv('MEILI_KEY=env-admin');
    putenv('MEILI_SEARCH_KEY=env-search');
    putenv('MEILI_INDEX_PREFIX=env');

    saveSettings(['host' => MEILI, 'admin_key' => 'typed', 'search_key' => 'typed', 'clear_search_key' => true, 'prefix' => 'typed']);

    expect($GLOBALS['wp_options'])->not->toHaveKeys(['meiliscout/meili_host', 'meiliscout/meili_key', 'meiliscout/meili_search_key', 'meiliscout/meili_index_prefix']);
});

it('refuses a host that is not a URL, and writes nothing else', function () {
    $response = saveSettings(['host' => 'meili', 'admin_key' => 'typed']);

    expect($response->get_error_code())->toBe('meiliscout_invalid_host')
        ->and($response->get_error_data())->toBe(['status' => 400])
        ->and($GLOBALS['wp_options'])->toBe([]);
});

it('ignores numbers that are not positive, and unknown modes', function () {
    saveSettings(['timeout' => 0, 'batch_size' => -4, 'max_total_hits' => 'many', 'realtime' => 'sometimes']);

    expect($GLOBALS['wp_options'])->toBe([]);
});

it('sends the new maximum of results to the index at once, only when it changed', function (int $hits, int $sent) {
    $meili = connected(new FakeMeili(['PATCH /indexes/example_test_posts/settings/pagination' => [202, ['taskUid' => 1]]]));
    $GLOBALS['wp_options']['meiliscout/max_total_hits'] = 1000;

    saveSettings(['max_total_hits' => $hits]);

    $requests = $meili->sent('PATCH', '/indexes/example_test_posts/settings/pagination');
    expect($requests)->toHaveCount($sent);
    if ($sent === 1) {
        expect($requests[0]['body'])->toBe(['maxTotalHits' => $hits]);
    }
})->with(['changed' => [2000, 1], 'the same' => [1000, 0]]);

it('saves which queries Meilisearch answers', function () {
    saveSettings(['query_integration' => ['search' => true], 'term_query_integration' => ['admin' => true]]);

    $data = (new SettingsController)->show()->get_data();

    expect($data['query_integration']['search'])->toBeTrue()
        ->and($data['term_query_integration'])->toBeArray()
        ->and($GLOBALS['wp_options'])->toHaveCount(2);
});

it('saves the listings settings, and refuses a public host that is not a URL', function () {
    saveSettings(['listings' => ['enabled' => true]]);
    $response = saveSettings(['listings' => ['public_host' => 'nowhere']]);

    expect($GLOBALS['wp_options']['meiliscout/listings_enabled'])->toBeTrue()
        ->and($response->get_error_code())->toBe('meiliscout_invalid_public_host')
        ->and($response->get_error_data())->toBe(['status' => 400]);
});

it('changes the CONTAINS feature of the instance only when asked to change it', function (bool $asked, int $writes) {
    connected(new FakeMeili);

    saveSettings(['contains_filter' => $asked]);

    $patches = array_filter(wpCalls('wp_remote_request'), fn (array $call) => $call[1]['method'] === 'PATCH');
    expect($patches)->toHaveCount($writes);
})->with(['turned on' => [true, 1], 'already off' => [false, 0]]);

it('replaces the listings key, or says why it cannot', function () {
    (new FakeMeili(keyRoutes()))->install();
    $done = (new SettingsController)->rotateListingsKey()->get_data();

    forgetClients();
    $failed = (new SettingsController)->rotateListingsKey();

    expect($done['listings']['key']['uid'])->toBe(NEW_KEY_UID)
        ->and($failed->get_error_code())->toBe('meiliscout_listings_key')
        ->and($failed->get_error_data())->toBe(['status' => 503]);
});

it('asks for the URL and the admin key before testing anything', function () {
    $meili = (new FakeMeili)->install();

    $data = (new SettingsController)->test(new \WP_REST_Request([]))->get_data();

    expect($data)->toBe(['ok' => false, 'version' => null, 'admin_key' => false, 'search_key' => null, 'error' => 'Enter the instance URL and the admin key.'])
        ->and($meili->requests)->toBe([]);
});

it('tests the typed host and keys, and counts the indexes the search key can search', function () {
    $meili = (new FakeMeili([
        'GET /version' => ['pkgVersion' => '1.15.0'],
        'GET /indexes' => ['results' => [], 'offset' => 0, 'limit' => 1, 'total' => 0],
        'POST /indexes/example_test_posts/search' => searchAnswer(),
    ]))->install();

    $data = (new SettingsController)->test(new \WP_REST_Request(['host' => MEILI, 'admin_key' => ' typed-admin ', 'search_key' => 'typed-search']))->get_data();

    expect($data)->toBe(['ok' => true, 'version' => '1.15.0', 'admin_key' => true, 'search_key' => ['readable' => 1, 'total' => 2], 'error' => null])
        ->and($meili->sent('GET', '/indexes')[0]['query'])->toBe('limit=1')
        ->and($meili->sent('GET', '/version')[0]['key'])->toBe('typed-admin')
        ->and($meili->sent('POST', '/indexes/example_test_posts/search')[0]['key'])->toBe('typed-search')
        ->and($GLOBALS['wp_options'])->toBe([]);
});

it('reports a key that cannot list the indexes', function () {
    (new FakeMeili([
        'GET /version' => ['pkgVersion' => '1.15.0'],
        'GET /indexes' => [403, ['message' => 'The provided API key is invalid.', 'code' => 'invalid_api_key', 'type' => 'auth', 'link' => '']],
    ]))->install();

    $data = (new SettingsController)->test(new \WP_REST_Request(['host' => MEILI, 'admin_key' => 'search-only', 'search_key' => 'typed']))->get_data();

    expect($data['ok'])->toBeFalse()
        ->and($data['admin_key'])->toBeFalse()
        ->and($data['version'])->toBe('1.15.0')
        ->and($data['search_key'])->toBeNull()
        ->and($data['error'])->toContain('The provided API key is invalid.');
});

it('tells where the setup assistant stands and what the site offers it', function () {
    $GLOBALS['wp_version'] = '6.9';
    $GLOBALS['wp_options']['meiliscout/setup_state'] = 'dismissed';

    $data = (new SetupController)->show()->get_data();

    expect($data['state'])->toBe('dismissed')
        ->and($data['wordpress'])->toBe(['version' => '6.9', 'ok' => true])
        ->and($data)->toHaveKeys(['php', 'listings']);
});

it('records the state of the assistant', function (?string $sent, ?string $state) {
    $GLOBALS['wp_options']['meiliscout/setup_state'] = 'dismissed';

    $data = (new SetupController)->update(new \WP_REST_Request(['state' => $sent]))->get_data();

    expect($data['state'])->toBe($state);
})->with([
    'completed' => ['completed', 'completed'],
    'reset' => ['reset', null],
    'none' => [null, null],
]);

it('refuses an unknown state', function () {
    $response = (new SetupController)->update(new \WP_REST_Request(['state' => 'later']));

    expect($response->get_error_code())->toBe('meiliscout_setup_state')
        ->and($response->get_error_data())->toBe(['status' => 400])
        ->and($GLOBALS['wp_options'])->toBe([]);
});

it('never sends the saved keys to another host than the saved one', function () {
    $GLOBALS['wp_options']['meiliscout/meili_host'] = 'http://saved.example.test';
    $GLOBALS['wp_options']['meiliscout/meili_key'] = 'saved-admin';
    $GLOBALS['wp_options']['meiliscout/meili_search_key'] = 'saved-search';
    $meili = (new FakeMeili)->install();

    $data = (new SettingsController)->test(new \WP_REST_Request(['host' => MEILI]))->get_data();

    expect($data['error'])->toBe('Enter the instance URL and the admin key.')
        ->and($meili->requests)->toBe([]);
});

it('tests another host with the typed keys, even when the saved ones are set by the environment', function () {
    putenv('MEILI_KEY=env-admin');
    $meili = (new FakeMeili([
        'GET /version' => ['pkgVersion' => '1.15.0'],
        'GET /indexes' => ['results' => [], 'offset' => 0, 'limit' => 1, 'total' => 0],
    ]))->install();

    (new SettingsController)->test(new \WP_REST_Request(['host' => MEILI, 'admin_key' => 'typed']));

    expect($meili->sent('GET', '/version')[0]['key'])->toBe('typed');
});

it('moves to another host only with every saved key typed again', function (array $typed, ?string $code) {
    $GLOBALS['wp_options']['meiliscout/meili_host'] = 'http://saved.example.test';
    $GLOBALS['wp_options']['meiliscout/meili_key'] = 'saved-admin';
    $GLOBALS['wp_options']['meiliscout/meili_search_key'] = 'saved-search';
    $meili = (new FakeMeili)->install();
    $response = null;

    if ($code !== null) {
        $response = saveSettings(['host' => MEILI, 'max_total_hits' => 50] + $typed);

        expect($response->get_error_code())->toBe($code)
            ->and($GLOBALS['wp_options']['meiliscout/meili_host'])->toBe('http://saved.example.test')
            ->and($meili->requests)->toBe([]);
    } else {
        saveSettings(['host' => MEILI] + $typed);

        expect($GLOBALS['wp_options']['meiliscout/meili_host'])->toBe(MEILI);
    }
})->with([
    'no key typed' => [[], 'meiliscout_host_needs_keys'],
    'the admin key only' => [['admin_key' => 'typed'], 'meiliscout_host_needs_keys'],
    'both keys' => [['admin_key' => 'typed', 'search_key' => 'typed'], null],
    'the search key cleared' => [['admin_key' => 'typed', 'clear_search_key' => true], null],
]);

it('keeps the host where it is while a key is set by the environment', function () {
    $GLOBALS['wp_options']['meiliscout/meili_host'] = 'http://saved.example.test';
    putenv('MEILI_KEY=env-admin');

    $response = saveSettings(['host' => MEILI, 'admin_key' => 'typed']);

    expect($response->get_error_code())->toBe('meiliscout_host_pinned')
        ->and($GLOBALS['wp_options']['meiliscout/meili_host'])->toBe('http://saved.example.test');
});

it('says what is not set, nor locked, when nothing is saved', function () {
    $data = (new SettingsController)->show()->get_data();

    expect($data['host'])->toBe(['value' => '', 'locked' => false])
        ->and($data['admin_key'])->toBe(['set' => false, 'locked' => false])
        ->and($data['search_key'])->toBe(['set' => false, 'locked' => false])
        ->and($data['prefix']['locked'])->toBeFalse()
        ->and($data['realtime'])->toBe(['value' => 'shutdown', 'locked' => false])
        ->and($data['max_total_hits'])->toBeInt()->toBeGreaterThan(0);
});

it('refuses a host change with the status of a bad request, whatever the reason', function (array $saved, array $typed, string $code) {
    $GLOBALS['wp_options']['meiliscout/meili_host'] = 'http://saved.example.test';
    foreach ($saved as $option => $value) {
        $GLOBALS['wp_options']['meiliscout/'.$option] = $value;
    }
    putenv('MEILI_SEARCH_KEY=env-search');

    $response = saveSettings(['host' => MEILI] + $typed);

    expect($response->get_error_code())->toBe($code)
        ->and($response->get_error_data())->toBe(['status' => 400]);
})->with([
    'a key set by the environment' => [[], ['admin_key' => 'typed'], 'meiliscout_host_pinned'],
    'a key to type again' => [['meili_key' => 'saved-admin'], ['admin_key' => 'typed'], 'meiliscout_host_pinned'],
]);

it('checks every saved key, and only the ones that are saved', function (array $saved, array $typed, ?string $code) {
    $GLOBALS['wp_options']['meiliscout/meili_host'] = 'http://saved.example.test';
    foreach ($saved as $option => $value) {
        $GLOBALS['wp_options']['meiliscout/'.$option] = $value;
    }

    $response = saveSettings(['host' => MEILI] + $typed);

    if ($code === null) {
        expect($response)->not->toBeInstanceOf(\WP_Error::class)
            ->and($GLOBALS['wp_options']['meiliscout/meili_host'])->toBe(MEILI);

        return;
    }

    expect($response->get_error_code())->toBe($code)
        ->and($response->get_error_data())->toBe(['status' => 400])
        ->and($GLOBALS['wp_options']['meiliscout/meili_host'])->toBe('http://saved.example.test');
})->with([
    'only the admin key is saved, and typed' => [['meili_key' => 'saved-admin'], ['admin_key' => 'typed'], null],
    'only the search key is saved, and not typed' => [['meili_search_key' => 'saved-search'], [], 'meiliscout_host_needs_keys'],
    'only the search key is saved, and typed' => [['meili_search_key' => 'saved-search'], ['search_key' => 'typed'], null],
    'a key typed with spaces only' => [['meili_key' => 'saved-admin'], ['admin_key' => '   '], 'meiliscout_host_needs_keys'],
    'no key saved' => [[], [], null],
]);

it('does not take the same host written with a slash for another one', function (string $saved, string $typed) {
    $GLOBALS['wp_options']['meiliscout/meili_host'] = $saved;
    $GLOBALS['wp_options']['meiliscout/meili_key'] = 'saved-admin';

    $response = saveSettings(['host' => $typed]);

    expect($response)->not->toBeInstanceOf(\WP_Error::class);
})->with([
    'a slash typed' => ['http://saved.example.test', 'http://saved.example.test/'],
    'a slash saved' => ['http://saved.example.test/', 'http://saved.example.test'],
]);

it('empties the host when asked to, without asking for the keys', function () {
    $GLOBALS['wp_options']['meiliscout/meili_host'] = 'http://saved.example.test';
    $GLOBALS['wp_options']['meiliscout/meili_key'] = 'saved-admin';

    $response = saveSettings(['host' => '']);

    expect($response)->not->toBeInstanceOf(\WP_Error::class)
        ->and($GLOBALS['wp_options']['meiliscout/meili_host'])->toBe('');
});

it('asks for the keys again when the saved host is not the typed one, and only then', function () {
    $GLOBALS['wp_options']['meiliscout/meili_key'] = 'saved-admin';

    $first = saveSettings(['host' => MEILI]);

    expect($first)->toBeInstanceOf(\WP_Error::class)
        ->and($first->get_error_code())->toBe('meiliscout_host_needs_keys');
});

it('tests the saved host with the saved keys, trimmed when typed', function (array $typed, string $sentAdmin) {
    $GLOBALS['wp_options']['meiliscout/meili_host'] = MEILI;
    $GLOBALS['wp_options']['meiliscout/meili_key'] = 'saved-admin';
    $meili = (new FakeMeili([
        'GET /version' => ['pkgVersion' => '1.15.0'],
        'GET /indexes' => ['results' => [], 'offset' => 0, 'limit' => 1, 'total' => 0],
    ]))->install();

    $data = (new SettingsController)->test(new \WP_REST_Request(['host' => MEILI] + $typed))->get_data();

    expect($data['ok'])->toBeTrue()
        ->and($meili->sent('GET', '/version')[0]['key'])->toBe($sentAdmin);
})->with([
    'nothing typed' => [[], 'saved-admin'],
    'an empty key' => [['admin_key' => ''], 'saved-admin'],
    'spaces only' => [['admin_key' => '   '], 'saved-admin'],
    'a key with spaces' => [['admin_key' => ' typed-admin '], 'typed-admin'],
]);

it('does not invent a key when none is saved', function () {
    $GLOBALS['wp_options']['meiliscout/meili_host'] = MEILI;
    $meili = (new FakeMeili)->install();

    $data = (new SettingsController)->test(new \WP_REST_Request(['host' => MEILI]))->get_data();

    expect($data['error'])->toBe('Enter the instance URL and the admin key.')
        ->and($meili->requests)->toBe([]);
});

it('does not test anything without a host, even with an admin key', function () {
    $meili = (new FakeMeili)->install();

    $data = (new SettingsController)->test(new \WP_REST_Request(['admin_key' => 'typed']))->get_data();

    expect($data['error'])->toBe('Enter the instance URL and the admin key.')
        ->and($meili->requests)->toBe([]);
});

it('reads no index when there is no search key to test', function () {
    $meili = (new FakeMeili([
        'GET /version' => ['pkgVersion' => '1.15.0'],
        'GET /indexes' => ['results' => [], 'offset' => 0, 'limit' => 1, 'total' => 0],
    ]))->install();

    $data = (new SettingsController)->test(new \WP_REST_Request(['host' => MEILI, 'admin_key' => 'typed']))->get_data();

    expect($data['ok'])->toBeTrue()
        ->and($data['search_key'])->toBeNull()
        ->and($meili->sent('POST', '/indexes/example_test_posts/search'))->toBe([]);
});

it('searches nothing but the existence of each index with the search key', function () {
    $meili = (new FakeMeili([
        'GET /version' => ['pkgVersion' => '1.15.0'],
        'GET /indexes' => ['results' => [], 'offset' => 0, 'limit' => 1, 'total' => 0],
        'POST /indexes/example_test_posts/search' => searchAnswer(),
        'POST /indexes/example_test_taxonomies/search' => searchAnswer(),
    ]))->install();

    $data = (new SettingsController)->test(new \WP_REST_Request(['host' => MEILI, 'admin_key' => 'typed', 'search_key' => 'typed-search']))->get_data();

    $body = $meili->sent('POST', '/indexes/example_test_taxonomies/search')[0]['body'];
    expect($data['search_key'])->toBe(['readable' => 2, 'total' => 2])
        ->and($body['q'])->toBe('')
        ->and($body['limit'])->toBe(0);
});

it('saves the numbers as numbers, and nothing else', function (array $params, array $saved) {
    saveSettings($params);

    expect($GLOBALS['wp_options'])->toBe($saved);
})->with([
    'strings' => [['timeout' => '25', 'batch_size' => '7', 'max_total_hits' => '3000'], ['meiliscout/http_timeout' => 25, 'meiliscout/bulk_batch_size' => 7, 'meiliscout/max_total_hits' => 3000]],
    'the smallest ones' => [['timeout' => 1, 'batch_size' => 1, 'max_total_hits' => 1], ['meiliscout/http_timeout' => 1, 'meiliscout/bulk_batch_size' => 1, 'meiliscout/max_total_hits' => 1]],
    'not numbers that start like one' => [['timeout' => '5s', 'batch_size' => '5 rows', 'max_total_hits' => '5abc'], []],
    'zero' => [['max_total_hits' => 0], []],
]);

it('changes the real-time mode only when the environment does not set it', function () {
    saveSettings(['realtime' => 'off']);
    $saved = (new SettingsController)->show()->get_data()['realtime'];

    putenv('MEILISCOUT_ASYNC_INDEXING=1');
    saveSettings(['realtime' => 'shutdown']);
    $locked = (new SettingsController)->show()->get_data()['realtime'];
    putenv('MEILISCOUT_ASYNC_INDEXING');

    expect($saved)->toBe(['value' => 'off', 'locked' => false])
        ->and($locked)->toBe(['value' => 'async', 'locked' => true])
        ->and($GLOBALS['wp_options']['meiliscout/realtime_indexing'])->toBe('off');
});
