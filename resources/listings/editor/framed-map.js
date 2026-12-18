/**
 * A map inside the editor's frame. That frame has no address of its own: the
 * images it asks for do not say which site they are for, and OpenStreetMap
 * refuses those. The tiles are loaded by the admin's page, then painted.
 */
import { createMap, leaflet } from '../map';

const PaintedTiles = leaflet.TileLayer.extend( {
	createTile( coords, done ) {
		const { x: width, y: height } = this.getTileSize();
		const tile = Object.assign( document.createElement( 'canvas' ), {
			width,
			height,
		} );
		const image = new window.Image();
		image.onload = () => {
			tile.getContext( '2d' ).drawImage( image, 0, 0, width, height );
			done( null, tile );
		};
		image.onerror = ( error ) => done( error, tile );
		image.src = this.getTileUrl( coords );
		return tile;
	},
} );

/**
 * @param {HTMLElement} container
 * @param {Object}      options   createMap()'s.
 * @return {Object} The map.
 */
export const createFramedMap = ( container, options ) =>
	createMap( container, { ...options, TileLayer: PaintedTiles } );
