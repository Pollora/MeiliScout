/**
 * The map of a facet block in the editor: the page's own map and markers
 * (Listings\Blocks\MapPreview), only to look at.
 */
import apiFetch from '@wordpress/api-fetch';
import { Disabled } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

const usePreview = ( postTypes, limit ) => {
	const [ preview, setPreview ] = useState( null );
	const signature = JSON.stringify( [ postTypes, limit ] );

	useEffect( () => {
		let live = true;
		apiFetch( {
			path: '/meiliscout/v1/listings/map',
			method: 'POST',
			data: {
				attributes: { postTypes },
				facets: [ { source: 'geo', type: 'map', limit } ],
			},
		} ).then(
			( value ) => live && setPreview( value ),
			() => live && setPreview( null )
		);
		return () => {
			live = false;
		};
	}, [ signature ] ); // eslint-disable-line react-hooks/exhaustive-deps

	return preview;
};

export const MapPreview = ( { postTypes, limit } ) => {
	const container = useRef();
	const preview = usePreview( postTypes, limit );

	useEffect( () => {
		if ( ! preview || preview.notice ) {
			return undefined;
		}
		let map = null;
		let live = true;
		import(
			/* webpackChunkName: "listings/editor-map" */ './framed-map'
		).then( ( { createFramedMap } ) => {
			if ( ! live ) {
				return;
			}
			map = createFramedMap( container.current, {
				tiles: preview.tiles,
				labels: preview.labels,
				clusterLabel: String,
				onMove: null,
				onPopup: () => {},
			} );
			map.update( preview.markers, '' );
		} );
		return () => {
			live = false;
			map?.remove();
		};
	}, [ preview ] );

	if ( ! preview || preview.notice ) {
		return (
			<p>
				{ preview?.notice ||
					__( 'The map shows on the page.', 'meiliscout' ) }
			</p>
		);
	}

	return (
		<Disabled>
			<div className="meiliscout-map" ref={ container } />
		</Disabled>
	);
};
