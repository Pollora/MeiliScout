<?php

declare(strict_types=1);

namespace Pollora\MeiliScout\Listings\Render;

use Pollora\MeiliScout\Geo\GeoPoint;
use Pollora\MeiliScout\Geo\GeoSources;
use Pollora\MeiliScout\Listings\Definition\ListingDefinition;
use Pollora\MeiliScout\Listings\Definition\MapIcons;

/**
 * A map facet's markers, made from the documents Meilisearch returns: the
 * same on the server (first render) and in the client
 * (resources/listings/hits.js), tests/fixtures/listings/map-cases.json
 * keeping both equal. Only public fields (PublicFields), only text.
 */
final class Markers
{
    /**
     * Markers on a map whose facet sets no limit.
     */
    public const int LIMIT = 1000;

    /**
     * What the search of a map's markers asks for.
     *
     * @return list<string>
     */
    public static function fields(ListingDefinition $definition): array
    {
        $icons = $definition->map()?->icons;

        return [
            'ID', 'url', 'post_title', 'thumbnail', GeoSources::FIELD,
            // The whole field: Meilisearch returns no part of a displayed attribute
            ...($icons instanceof MapIcons ? ['taxonomies'] : []),
            ...array_map(static fn (string $key): string => "metas.{$key}", $definition->publicMetas),
        ];
    }

    /**
     * @param  array<mixed>  $documents  Hits
     * @param  list<string>  $metas  The listing's public meta keys
     * @param  string|null  $iconTaxonomy  The taxonomy whose term picks a marker's icon (MapIcons)
     * @return list<array{id: int, url: string, title: string, image: string, lat: float, lng: float, term: string, metas: object}>
     */
    public static function fromDocuments(array $documents, array $metas, ?string $iconTaxonomy = null): array
    {
        $markers = [];

        foreach ($documents as $document) {
            $place = is_array($document) && is_array($document[GeoSources::FIELD] ?? null) ? $document[GeoSources::FIELD] : [];
            $point = GeoPoint::of($place['lat'] ?? null, $place['lng'] ?? null);

            // The index does not return the places (meiliscout/post/displayed_attributes)
            if (! $point instanceof GeoPoint) {
                continue;
            }

            $markers[] = [
                'id' => (int) ($document['ID'] ?? 0),
                'url' => (string) ($document['url'] ?? ''),
                'title' => Hits::text($document['post_title'] ?? ''),
                'image' => (string) ($document['thumbnail']['url'] ?? ''),
                'lat' => $point->lat,
                'lng' => $point->lng,
                'term' => $iconTaxonomy === null ? '' : self::firstTerm($document, $iconTaxonomy),
                'metas' => (object) Hits::metas($document, $metas),
            ];
        }

        return $markers;
    }

    /**
     * The slug of a document's first term in a taxonomy, '' without one.
     *
     * @param  array<mixed>  $document
     */
    private static function firstTerm(array $document, string $taxonomy): string
    {
        $terms = $document['taxonomies'][$taxonomy] ?? [];

        return is_array($terms) && is_array($terms[0] ?? null) ? (string) ($terms[0]['slug'] ?? '') : '';
    }
}
