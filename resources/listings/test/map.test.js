/**
 * The cases tests/Unit/Listings/MapCasesTest.php runs too: a map's area in the
 * URL and the filter, its markers.
 */
import { describe, expect, test } from 'vitest';
import { areaOfBounds } from '../area';
import { parse, queryString, seoReason } from '../codec';
import { markersFromDocuments } from '../hits';
import { clause, counts, markers } from '../plan';
import fixture from '../../../tests/fixtures/listings/map-cases.json';

const color = {
	key: 'color',
	param: 'color',
	type: 'list',
	logic: 'or',
	field: 'metas.color',
	values: { red: { id: 'red', clause: "(metas.color = 'red')" } },
};

const templateWith = ( ...facets ) => ( {
	index: 'posts',
	facets,
	sortParam: 'orderby',
	searchParam: 'q',
	sorts: {},
	defaultSort: 'date',
	seo: { maxDepth: 2, minResults: 3 },
} );

const AREA = 'zone=48.9,2.5,48.75,2';

describe( 'map cases', () => {
	const template = templateWith( fixture.facet );

	test.each( fixture.cases.map( ( c ) => [ c.name, c ] ) )(
		'%s',
		( name, c ) => {
			const state = parse( template, c.query );
			expect( state.areas ).toEqual( c.areas );
			expect( clause( fixture.facet, state ) ).toBe( c.clause );
			expect( queryString( template, state ) ).toBe( c.canonical );
		}
	);

	test( 'the markers come from the documents with a place', () => {
		const { documents, metas, iconTaxonomy, expected } = fixture.markers;
		expect(
			markersFromDocuments( documents, metas, iconTaxonomy )
		).toEqual( expected );
	} );

	test( 'the markers of a map without icons have no term', () => {
		const { documents, metas } = fixture.markers;
		expect(
			markersFromDocuments( documents, metas ).map( ( m ) => m.term )
		).toEqual( [ '', '' ] );
	} );

	test( 'a map that only shows ignores an area', () => {
		const still = templateWith( { ...fixture.facet, filterOnMove: false } );
		expect( parse( still, AREA ).areas ).toEqual( {} );
	} );

	test( 'an area keeps a view out of search engines', () => {
		expect( seoReason( template, parse( template, AREA ), 10 ) ).toBe(
			'filters'
		);
	} );
} );

describe( 'the searches of a listing with a map', () => {
	const template = templateWith( fixture.facet, color );
	const state = parse( template, AREA + '&color=red' );

	test( 'the other facets are counted in the area, the map is not', () => {
		const [ first, own ] = counts( template, state );
		expect( first.facets ).toEqual( [] );
		expect( first.filter ).toBe(
			"_geoBoundingBox([48.9, 2.5], [48.75, 2]) AND (metas.color = 'red')"
		);
		expect( own.filter ).toBe( '_geoBoundingBox([48.9, 2.5], [48.75, 2])' );
	} );

	test( 'the markers follow the other facets, not the area', () => {
		expect( markers( template, state ) ).toEqual( [
			{
				indexUid: 'posts',
				filter: `(metas.color = 'red') AND ${ fixture.facet.placed }`,
				limit: 1000,
				attributesToRetrieve: fixture.facet.fields,
			},
		] );
	} );

	test( 'no marker is asked for without a place in the index', () => {
		const unplaced = templateWith( { ...fixture.facet, placed: null } );
		expect( markers( unplaced, state ) ).toEqual( [] );
		expect( markers( templateWith( color ), state ) ).toEqual( [] );
	} );
} );

describe( 'what a map shows', () => {
	test.each( [
		[ 'as it is', [ 49, 3, 48, 2 ], [ 49, 3, 48, 2 ] ],
		[ 'a turn further', [ 49, 363, 48, 362 ], [ 49, 3, 48, 2 ] ],
		[ 'across', [ 10, 190, -10, 170 ], [ 10, -170, -10, 170 ] ],
		[ 'everything', [ 95, 400, -95, -400 ], [ 90, 180, -90, -180 ] ],
	] )( '%s', ( name, from, to ) => {
		const sides = ( [ north, east, south, west ] ) => ( {
			north,
			east,
			south,
			west,
		} );
		expect( areaOfBounds( sides( from ) ) ).toEqual( sides( to ) );
	} );
} );
