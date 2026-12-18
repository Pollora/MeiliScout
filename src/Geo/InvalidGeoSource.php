<?php

declare(strict_types=1);

namespace Pollora\MeiliScout\Geo;

/**
 * A place declaration (meiliscout_register_geo()) that names no post type, or no meta key.
 */
final class InvalidGeoSource extends \InvalidArgumentException {}
