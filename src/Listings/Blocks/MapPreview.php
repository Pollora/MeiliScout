<?php

declare(strict_types=1);

namespace Pollora\MeiliScout\Listings\Blocks;

use Meilisearch\Client;
use Pollora\MeiliScout\Listings\Definition\InvalidListing;
use Pollora\MeiliScout\Listings\Definition\ListingDefinition;
use Pollora\MeiliScout\Listings\Query\FacetPlan;
use Pollora\MeiliScout\Listings\Query\ListingQuery;
use Pollora\MeiliScout\Listings\Render\MapTiles;
use Pollora\MeiliScout\Listings\Render\Markers;
use Pollora\MeiliScout\Listings\State\ListingState;
use Pollora\MeiliScout\Services\ClientFactory;

/**
 * The map a facet block shows in the editor: the one of the page before any
 * filter, for the listing as edited, saved or not.
 */
final class MapPreview
{
    /**
     * @param  array<string, mixed>  $args  The listing as edited (BlockDefinitionReader::read())
     * @return array{tiles: array{url: string, attribution: string, maxZoom: int}, labels: array{zoomIn: string, zoomOut: string, close: string}, markers: list<array<string, mixed>>, notice: string|null}
     */
    public static function of(array $args): array
    {
        $preview = [
            'tiles' => MapTiles::settings(),
            'labels' => [
                'zoomIn' => __('Zoom in', 'meiliscout'),
                'zoomOut' => __('Zoom out', 'meiliscout'),
                'close' => __('Close', 'meiliscout'),
            ],
            'markers' => [],
            'notice' => null,
        ];

        try {
            $definition = ListingDefinition::fromArray('editor', $args);
        } catch (InvalidListing) {
            // The listing block says what is wrong (BlockListings::validate())
            return $preview;
        }

        $searches = FacetPlan::markers($definition, new ListingState, FacetPlan::baseFilter($definition));

        if ($searches === []) {
            return ['notice' => __('The posts index has no places yet, its map stays empty: run a full indexation.', 'meiliscout')] + $preview;
        }

        return ['markers' => self::markers($definition, $searches)] + $preview;
    }

    /**
     * @param  list<array<string, mixed>>  $searches
     * @return list<array<string, mixed>>
     */
    private static function markers(ListingDefinition $definition, array $searches): array
    {
        $client = ClientFactory::getReadClient();

        if (! $client instanceof Client) {
            return [];
        }

        try {
            $results = $client->multiSearch(array_map(ListingQuery::searchQuery(...), $searches))['results'] ?? [];
        } catch (\Throwable $throwable) {
            error_log('MeiliScout: could not preview the map of a listing: '.$throwable->getMessage());

            return [];
        }

        return Markers::fromDocuments((array) ($results[0]['hits'] ?? []), $definition->publicMetas, $definition->map()?->icons?->taxonomy);
    }
}
