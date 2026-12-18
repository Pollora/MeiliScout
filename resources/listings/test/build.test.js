import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';

// Optimisation plugins (WP Rocket, Autoptimize...) serve a minified copy of
// the client from their own folder: an import relative to its URL then misses
// the modules next to the original file.
const built = ( file ) =>
	readFileSync( resolve( __dirname, '../../../build', file ), 'utf8' );

describe( 'the built listings client', () => {
	it( 'imports no module by a path relative to its own URL', () => {
		expect( built( 'listings/view.js' ) ).not.toMatch(
			/import\(\s*["']\.\.?\//
		);
	} );

	it( 'loads the maps through the import map', () => {
		expect( built( 'listings/view.js' ) ).toContain(
			'import("@meiliscout/listing-map")'
		);
	} );
} );
