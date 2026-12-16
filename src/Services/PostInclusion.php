<?php

declare(strict_types=1);

namespace Pollora\MeiliScout\Services;

use WP_Post;

/**
 * Whether the site keeps a post of an indexed type and status in the posts index.
 */
final class PostInclusion
{
    public const string HOOK = 'meiliscout/post/should_index';

    public static function allows(WP_Post $post): bool
    {
        /**
         * Filters whether a post is indexed, once its type and status are: false
         * leaves it out of the posts index, and of the queries Meilisearch serves.
         * A post left out after being indexed is removed when it is saved again,
         * and by the next full indexation (rebuilt or updated in place).
         *
         * @param  bool  $index  Default true.
         * @param  WP_Post  $post
         */
        return (bool) apply_filters(self::HOOK, true, $post);
    }

    /**
     * The posts of these ids the site keeps in the index.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    public static function filter(array $ids): array
    {
        // Every post is kept unless a site hooks the filter: no post is loaded for nothing
        if (! has_filter(self::HOOK)) {
            return $ids;
        }

        // A page at a time, off the persistent object cache and out of PHP memory afterwards: a
        // full indexation reads the whole index, and the cache would grow with it
        return array_values(ObjectCacheIsolation::run(static function () use ($ids): array {
            // Meta and terms primed too: a filter reading one would otherwise query once per post
            _prime_post_caches($ids, true, true);

            $kept = array_values(array_filter($ids, static function (int $id): bool {
                $post = get_post($id);

                return $post instanceof WP_Post && self::allows($post);
            }));

            if (function_exists('wp_cache_flush_runtime')) {
                wp_cache_flush_runtime();
            }

            return $kept;
        }));
    }
}
