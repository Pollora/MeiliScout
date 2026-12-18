<?php

declare(strict_types=1);

use Pollora\MeiliScout\Services\PostInclusion;

const KEPT_POST = 9101;
const GONE_POST = 9102;

beforeEach(fn () => $GLOBALS['posts'][KEPT_POST] = new WP_Post(KEPT_POST));

afterEach(function () {
    unset($GLOBALS['posts'][KEPT_POST]);
});

it('keeps every post without loading any when no site hooks the filter', function () {
    expect(PostInclusion::filter([KEPT_POST, GONE_POST]))->toBe([KEPT_POST, GONE_POST])
        ->and($GLOBALS['wp_calls']['get_post'] ?? [])->toBe([]);
});

it('leaves out the posts the filter refuses, and the posts that are gone', function () {
    $GLOBALS['filters'][PostInclusion::HOOK] = false;

    expect(PostInclusion::filter([KEPT_POST, GONE_POST]))->toBe([]);
});

it('keeps the posts the filter allows that still exist', function () {
    $GLOBALS['filters'][PostInclusion::HOOK] = true;

    expect(PostInclusion::filter([KEPT_POST, GONE_POST]))->toBe([KEPT_POST])
        ->and(PostInclusion::allows(new WP_Post(KEPT_POST)))->toBeTrue();
});

it('primes the meta and the terms of the page, then empties the runtime cache so the full indexation does not pile posts up', function () {
    $GLOBALS['filters'][PostInclusion::HOOK] = true;

    PostInclusion::filter([KEPT_POST]);

    expect(wpCalls('_prime_post_caches'))->toBe([[[KEPT_POST], true, true]])
        ->and(wpCalls('wp_cache_flush_runtime'))->toHaveCount(1);
});
