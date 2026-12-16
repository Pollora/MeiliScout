<?php

declare(strict_types=1);

namespace Pollora\MeiliScout\Geo;

/**
 * The post types whose posts have a place, and where they keep it
 * (meiliscout_register_geo()). Their documents get `_geo`, which the
 * meiliscout_geo query var filters and sorts on.
 */
final class GeoSources
{
    /**
     * The document field holding a post's place, as Meilisearch names it.
     */
    public const string FIELD = '_geo';

    /**
     * @var array<string, GeoSource>
     */
    private static array $declared = [];

    /**
     * Declares where the posts of a type keep their place; a later declaration for the type replaces it.
     *
     * @param  string|array{lat?: mixed, lng?: mixed}  $source
     * @param  bool  $public  Whether browsers may read the places (see PublicFields)
     *
     * @throws InvalidGeoSource
     */
    public static function declare(string $postType, string|array $source, bool $public = false): void
    {
        self::$declared[$postType] = GeoSource::of($postType, $source, $public);
    }

    /**
     * Every source, by post type.
     *
     * @return array<string, GeoSource>
     */
    public static function all(): array
    {
        /**
         * Filters the post types whose posts have a place.
         *
         * @param  array<string, GeoSource>  $sources  By post type
         */
        $sources = apply_filters('meiliscout/geo_sources', self::$declared);

        return array_filter(is_array($sources) ? $sources : [], static fn (mixed $source): bool => $source instanceof GeoSource);
    }

    public static function forPostType(string $postType): ?GeoSource
    {
        return self::all()[$postType] ?? null;
    }

    /**
     * Whether some post type has a place: the posts index then has `_geo`.
     */
    public static function any(): bool
    {
        return self::all() !== [];
    }

    /**
     * Whether browsers may read the places: one public type opens those of every type of the posts index.
     */
    public static function anyPublic(): bool
    {
        foreach (self::all() as $source) {
            if ($source->public) {
                return true;
            }
        }

        return false;
    }

    /**
     * What the declarations are, as the full indexation records it: a post type and its meta keys, sorted.
     *
     * @return list<string>
     */
    public static function signature(): array
    {
        $signature = array_map(static fn (GeoSource $source): string => $source->signature(), array_values(self::all()));
        sort($signature);

        return $signature;
    }

    /**
     * What the last full indexation put in `_geo`: the declarations it saw, none for a site indexed before.
     *
     * @return list<string>
     */
    public static function indexed(): array
    {
        $structure = get_option('meiliscout/last_indexing_structure', []);
        $geo = is_array($structure) && is_array($structure['geo'] ?? null) ? $structure['geo'] : [];

        return array_values(array_filter($geo, is_string(...)));
    }

    /**
     * Whether the last full indexation wrote the places of the posts a query reads. Only that run does:
     * settings and single saves can come first, and an index would then filter on `_geo` with no place in it.
     *
     * @param  list<string>|'any'  $postTypes  The types the query asks for
     */
    public static function indexedFor(array|string $postTypes): bool
    {
        $indexed = self::indexed();
        $asked = [];

        foreach (self::all() as $source) {
            if ($postTypes === 'any' || in_array($source->postType, $postTypes, true)) {
                $asked[] = $source->signature();
            }
        }

        // No declared type among them: the answer is the one of a type with a place, so some must be indexed
        return $asked === [] ? $indexed !== [] : array_diff($asked, $indexed) === [];
    }

    /**
     * Forgets the declarations (tests).
     */
    public static function reset(): void
    {
        self::$declared = [];
    }
}
