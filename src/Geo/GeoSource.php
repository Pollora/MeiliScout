<?php

declare(strict_types=1);

namespace Pollora\MeiliScout\Geo;

/**
 * Where the posts of a type keep their place: one meta key holding both
 * coordinates (ACF's Google Map field, Meta Box's map field), or two keys.
 */
final readonly class GeoSource
{
    /**
     * @param  string  $key  The meta key holding both, when there is one
     * @param  string  $latKey  The meta key of the latitude, else
     * @param  string  $lngKey  The meta key of the longitude, else
     * @param  bool  $public  Whether browsers may read the place of the posts (`_geo`, with the browser's search key); one public type makes every type's places readable
     */
    private function __construct(
        public string $postType,
        public string $key = '',
        public string $latKey = '',
        public string $lngKey = '',
        public bool $public = false,
    ) {}

    /**
     * @param  string|array{lat?: mixed, lng?: mixed}  $source  A meta key, or the keys of the latitude and the longitude
     *
     * @throws InvalidGeoSource When the source names no key
     */
    public static function of(string $postType, string|array $source, bool $public = false): self
    {
        if ($postType === '') {
            throw new InvalidGeoSource('A place needs a post type.');
        }

        if (is_string($source) && $source !== '') {
            return new self($postType, key: $source, public: $public);
        }

        if (is_array($source) && is_string($source['lat'] ?? null) && $source['lat'] !== '' && is_string($source['lng'] ?? null) && $source['lng'] !== '') {
            return new self($postType, latKey: $source['lat'], lngKey: $source['lng'], public: $public);
        }

        throw new InvalidGeoSource("The place of \"{$postType}\" needs a meta key, or ['lat' => key, 'lng' => key].");
    }

    /**
     * The meta keys it reads.
     *
     * @return list<string>
     */
    public function keys(): array
    {
        return $this->key !== '' ? [$this->key] : [$this->latKey, $this->lngKey];
    }

    /**
     * What the last full indexation recorded of this source: the type and the keys it reads.
     */
    public function signature(): string
    {
        return $this->postType.':'.implode(',', $this->keys());
    }

    /**
     * A post's place, from its meta values (unserialized, by key): null when it has none.
     *
     * @param  array<string, mixed>  $values
     */
    public function point(array $values): ?GeoPoint
    {
        if ($this->key === '') {
            return GeoPoint::of($values[$this->latKey] ?? null, $values[$this->lngKey] ?? null);
        }

        $value = $values[$this->key] ?? null;

        // ACF: ['lat' => …, 'lng' => …, 'address' => …]
        if (is_array($value)) {
            return GeoPoint::of($value['lat'] ?? null, $value['lng'] ?? null);
        }

        // Meta Box: "lat,lng,zoom"
        if (is_string($value) && str_contains($value, ',')) {
            $parts = explode(',', $value);

            return GeoPoint::of(trim($parts[0]), trim($parts[1]));
        }

        return null;
    }

    /**
     * A post's place, read from WordPress.
     */
    public function pointOf(int $postId): ?GeoPoint
    {
        $values = [];

        foreach ($this->keys() as $key) {
            $values[$key] = get_post_meta($postId, $key, true);
        }

        return $this->point($values);
    }
}
