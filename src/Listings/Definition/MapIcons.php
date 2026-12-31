<?php

declare(strict_types=1);

namespace Pollora\MeiliScout\Listings\Definition;

/**
 * The markers of a map, after a term of their post: one class per term, for
 * the theme to style, and the picture given for a term in place of the pin.
 */
final readonly class MapIcons
{
    public const int DEFAULT_SIZE = 32;

    private const int MAX_SIZE = 128;

    /**
     * @param  string  $taxonomy  The taxonomy whose term picks the marker (a post's first term in it)
     * @param  array<string, string>  $urls  A picture's address, by term slug
     * @param  int  $width  The pictures' size, in pixels: they stand on their place, centred
     */
    public function __construct(
        public string $taxonomy,
        public array $urls,
        public int $width,
        public int $height,
    ) {}

    /**
     * The facet's 'icons' argument: ['taxonomy' => ..., 'urls' => [slug => address], 'size' => [width, height]].
     *
     * @param  list<string>  $errors
     */
    public static function fromArgs(string $facetKey, mixed $args, array &$errors): ?self
    {
        if (! is_array($args) || ! is_string($args['taxonomy'] ?? null) || ! taxonomy_exists($args['taxonomy'])) {
            $errors[] = sprintf('The facet "%s": icons need a taxonomy that exists (icons.taxonomy).', $facetKey);

            return null;
        }

        $urls = [];
        foreach ((array) ($args['urls'] ?? []) as $slug => $url) {
            if (! is_string($url) || ! preg_match('#^(https?:)?//|^/#', $url)) {
                $errors[] = sprintf('The facet "%s": the icon of "%s" must be an address (http, https or a path).', $facetKey, $slug);

                return null;
            }
            $urls[(string) $slug] = $url;
        }

        $size = $args['size'] ?? self::DEFAULT_SIZE;
        [$width, $height] = is_array($size) ? array_values($size) + [self::DEFAULT_SIZE, self::DEFAULT_SIZE] : [$size, $size];

        if (! self::isSize($width) || ! self::isSize($height)) {
            $errors[] = sprintf('The facet "%s": icons.size must be from 1 to %d pixels, or a width and a height.', $facetKey, self::MAX_SIZE);

            return null;
        }

        return new self($args['taxonomy'], $urls, (int) $width, (int) $height);
    }

    /**
     * What the client draws the markers with.
     *
     * @return array{taxonomy: string, urls: object, size: array{int, int}}
     */
    public function toClient(): array
    {
        // An empty list would be a JSON array: the client reads an object
        return ['taxonomy' => $this->taxonomy, 'urls' => (object) $this->urls, 'size' => [$this->width, $this->height]];
    }

    private static function isSize(mixed $value): bool
    {
        return is_int($value) && $value > 0 && $value <= self::MAX_SIZE;
    }
}
