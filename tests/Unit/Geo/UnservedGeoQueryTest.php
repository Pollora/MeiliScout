<?php

declare(strict_types=1);

use Pollora\MeiliScout\Geo\UnservedGeoQuery;

test('an unserved geo query hooks in after every other answer, and drops the found rows count last', function () {
    $unserved = new UnservedGeoQuery;

    expect(wpCalls('add_filter'))->toBe([
        ['posts_pre_query', [$unserved, 'answer'], PHP_INT_MAX, 2],
        ['found_posts_query', [$unserved, 'skipFoundRowsQuery'], PHP_INT_MAX, 2],
        ['found_posts', [$unserved, 'foundPosts'], PHP_INT_MIN, 2],
    ]);
});
