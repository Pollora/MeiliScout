/**
 * The area a map facet filters on, in the URL: {north},{east},{south},{west}.
 * The client's half of Listings\State\MapArea, written the same way
 * (tests/fixtures/listings/map-cases.json).
 */
import { formatNumber, round } from './number';

/** About a metre on the ground: MapArea::DECIMALS. */
const DECIMALS = 5;

const DEGREES = /^-?\d+(?:\.\d+)?$/;

const MAX_LATITUDE = 90;

const MAX_LONGITUDE = 180;

const FULL_TURN = 360;

const SIDES = [ 'north', 'east', 'south', 'west' ];

/**
 * @param {string} value
 * @return {Object|null} The area, null when it is none.
 */
export const parseArea = ( value ) => {
	const parts = value.split( ',' );
	if ( parts.length !== 4 || ! parts.every( ( p ) => DEGREES.test( p ) ) ) {
		return null;
	}
	const [ north, east, south, west ] = parts.map( ( part ) =>
		round( part, DECIMALS )
	);
	// A box across the antimeridian has its west east of its east
	const valid =
		[ north, south ].every( ( n ) => Math.abs( n ) <= MAX_LATITUDE ) &&
		[ east, west ].every( ( n ) => Math.abs( n ) <= MAX_LONGITUDE ) &&
		north >= south;

	return valid ? { north, east, south, west } : null;
};

/**
 * @param {Object|null|undefined} area
 * @return {string} The area as the URL writes it, '' without one.
 */
export const formatArea = ( area ) =>
	area
		? SIDES.map( ( side ) => formatNumber( area[ side ], DECIMALS ) ).join(
				','
			)
		: '';

/**
 * A map's filter in an area, from its template: FacetClauses::areaTemplate().
 *
 * @param {string} template
 * @param {Object} area
 * @return {string} The filter.
 */
export const areaClause = ( template, area ) =>
	SIDES.reduce(
		( filter, side ) =>
			filter.replace(
				`{${ side }}`,
				formatNumber( area[ side ], DECIMALS )
			),
		template
	);

/**
 * A longitude between -180 and 180: a map scrolled past the antimeridian goes on counting.
 *
 * @param {number} longitude
 * @return {number} The same place's longitude.
 */
const wrap = ( longitude ) =>
	Math.abs( longitude ) <= MAX_LONGITUDE
		? longitude
		: ( ( ( ( longitude + MAX_LONGITUDE ) % FULL_TURN ) + FULL_TURN ) %
				FULL_TURN ) -
			MAX_LONGITUDE;

/**
 * What a map shows, as an area.
 *
 * @param {{north: number, east: number, south: number, west: number}} bounds As the map counts them.
 * @return {Object} The area.
 */
export const areaOfBounds = ( bounds ) => {
	const { north, east, south, west } = bounds;
	const wholeTurn = east - west >= FULL_TURN;

	return {
		north: Math.min( north, MAX_LATITUDE ),
		east: wholeTurn ? MAX_LONGITUDE : wrap( east ),
		south: Math.max( south, -MAX_LATITUDE ),
		west: wholeTurn ? -MAX_LONGITUDE : wrap( west ),
	};
};
