/**
 * A map facet's map: Leaflet, its markers clustered. Loaded by the listings'
 * client (view.js) on a page that has one.
 */
import * as leaflet from 'leaflet';
import { MarkerClusterGroup } from 'leaflet.markercluster';

import { areaOfBounds, formatArea, parseArea } from './area';

/** How close a map goes to show its markers: a street and its surroundings. */
const CLOSEST_FIT = 14;

const FIT_PADDING = [ 32, 32 ];

/** An area read back from the URL is rounded: it would not quite fit the zoom it came from. */
const ROUNDING_MARGIN = -0.02;

/** Moves in a row (a drag then a zoom) filter once. */
const MOVE_DELAY = 300;

/** OpenStreetMap refuses the tiles asked for without the site they are for. */
const REFERRER_POLICY = 'strict-origin-when-cross-origin';

/** Wheel notches in a row zoom once, rather than load every zoom they cross. */
const WHEEL_DELAY = 120;

const MARKER_SIZE = 28;

/** Above the pin, which stands on its place. */
const POPUP_OFFSET = [ 0, -MARKER_SIZE ];

/** An open popup stays under the zoom buttons, which would cover it. */
const POPUP_MARGIN = [ 5, 90 ];

const CLUSTER_SIZE = 40;

const icon = ( name, size, html ) =>
	leaflet.divIcon( {
		className: `meiliscout-map__${ name }`,
		iconSize: [ size, size ],
		html,
	} );

/**
 * A term's class keeps only what a class name may hold.
 *
 * @param {string} term
 * @return {string} The modifier, '' without a term.
 */
const termClass = ( term ) => {
	const safe = String( term || '' ).replace( /[^a-z0-9_-]/gi, '' );
	return safe ? ` meiliscout-map__marker--${ safe }` : '';
};

/**
 * A marker's icon: the pin, or the picture of its term (MapIcons), standing on its place.
 *
 * @param {Object}      marker
 * @param {Object|null} icons  taxonomy, urls by term, size.
 * @return {Object} Leaflet's icon, and how far above the place its popup opens.
 */
const markerIcon = ( marker, icons ) => {
	const url = icons?.urls?.[ marker.term ];
	if ( ! url ) {
		return {
			icon: icon(
				`marker${ termClass( marker.term ) }`,
				MARKER_SIZE,
				''
			),
			offset: POPUP_OFFSET,
		};
	}
	const [ width, height ] = icons.size;
	const picture = element( 'img', 'meiliscout-map__icon', {
		src: url,
		alt: '',
		width,
		height,
	} );
	return {
		icon: leaflet.divIcon( {
			className: `meiliscout-map__marker meiliscout-map__marker--picture${ termClass(
				marker.term
			) }`,
			iconSize: [ width, height ],
			iconAnchor: [ width / 2, height ],
			html: picture,
		} ),
		offset: [ 0, -height ],
	};
};

const element = ( tag, className, properties = {} ) =>
	Object.assign( document.createElement( tag ), {
		className,
		...properties,
	} );

/**
 * A marker's popup: its post's image and title, text only.
 *
 * @param {Object} marker
 * @return {HTMLElement} The popup's content.
 */
const popupContent = ( marker ) => {
	const popup = element( 'div', 'meiliscout-map__popup' );
	if ( marker.image ) {
		popup.append(
			element( 'img', 'meiliscout-map__image', {
				src: marker.image,
				alt: '',
			} )
		);
	}
	popup.append(
		element( 'a', 'meiliscout-map__link', {
			href: marker.url,
			textContent: marker.title,
		} )
	);
	return popup;
};

/**
 * @param {HTMLElement}   container
 * @param {Object}        options
 * @param {Object}        options.tiles        url, attribution, maxZoom (MapTiles).
 * @param {Object}        options.labels       zoomIn, zoomOut, close.
 * @param {Function}      options.clusterLabel A number of posts, as text.
 * @param {Function|null} options.onMove       Told the area the visitor moved the map to; null: the map does not filter.
 * @param {Function}      options.onPopup      Told a marker and its popup's content, before it opens.
 * @param {Object|null}   options.icons        The markers' pictures by term (MapIcons), null for the pin.
 * @param {Function}      options.TileLayer    Leaflet's, or one made from it.
 * @return {{instance: Object, update: Function, openMarker: Function, remove: Function}} The map.
 */
export function createMap(
	container,
	{
		tiles,
		labels,
		clusterLabel,
		onMove,
		onPopup,
		icons = null,
		TileLayer = leaflet.TileLayer,
	}
) {
	const canvas = element( 'div', 'meiliscout-map__canvas' );
	container.append( canvas );

	const map = leaflet.map( canvas, {
		zoomControl: false,
		// The page scrolls over the map until the visitor uses it
		scrollWheelZoom: false,
		wheelDebounceTime: WHEEL_DELAY,
		trackResize: false,
	} );
	leaflet.control
		.zoom( { zoomInTitle: labels.zoomIn, zoomOutTitle: labels.zoomOut } )
		.addTo( map );
	new TileLayer( tiles.url, {
		...tiles,
		referrerPolicy: REFERRER_POLICY,
		// A zoom loads the tiles it ends on, not those it goes through
		updateWhenZooming: false,
	} ).addTo( map );
	map.on( 'focus', () => map.scrollWheelZoom.enable() );
	map.on( 'blur', () => map.scrollWheelZoom.disable() );

	const clusters = new MarkerClusterGroup( {
		showCoverageOnHover: false,
		clusterLabel: ( cluster ) => clusterLabel( cluster.getChildCount() ),
		iconCreateFunction: ( cluster ) =>
			icon(
				'cluster',
				CLUSTER_SIZE,
				`<span>${ cluster.getChildCount() }</span>`
			),
	} ).addTo( map );

	// Moves of ours, and the one a popup opening near an edge makes, do not filter
	let quiet = false;
	// Zooming to a marker asked for (openMarker()) moves the map several times
	let opening = false;
	let timer = null;
	const quietly = ( move ) => {
		quiet = true;
		move();
		quiet = false;
	};

	let shownMarkers = '';
	let shownArea = '';
	let shownView = null;
	let movedTo = '';
	let sized = false;
	let placed = false;

	const fit = () => {
		if ( ! sized ) {
			return;
		}
		const area = parseArea( shownArea );
		quietly( () => {
			if ( area ) {
				const { north, east, south, west } = area;
				map.fitBounds(
					leaflet
						.latLngBounds(
							[ south, west ],
							[ north, east < west ? east + 360 : east ]
						)
						.pad( ROUNDING_MARGIN ),
					{ animate: false }
				);
			} else if ( shownView ) {
				map.setView( [ shownView.lat, shownView.lng ], shownView.zoom, {
					animate: false,
				} );
			} else if ( clusters.getLayers().length ) {
				map.fitBounds( clusters.getBounds(), {
					animate: false,
					maxZoom: CLOSEST_FIT,
					padding: FIT_PADDING,
				} );
			} else if ( ! placed ) {
				map.fitWorld( { animate: false } );
			}
			placed = true;
		} );
	};

	map.on( 'autopanstart', () => {
		quiet = true;
	} );
	map.on( 'moveend', () => {
		if ( quiet || opening || ! onMove ) {
			quiet = false;
			return;
		}
		clearTimeout( timer );
		timer = setTimeout( () => {
			const bounds = map.getBounds();
			movedTo = formatArea(
				areaOfBounds( {
					north: bounds.getNorth(),
					east: bounds.getEast(),
					south: bounds.getSouth(),
					west: bounds.getWest(),
				} )
			);
			onMove( movedTo );
		}, MOVE_DELAY );
	} );

	// Hidden at first (a closed panel, a tab), it has no size to fit
	const observer = new window.ResizeObserver( ( [ { contentRect } ] ) => {
		if ( ! contentRect.width || ! contentRect.height ) {
			return;
		}
		if ( sized ) {
			quietly( () => map.invalidateSize( { animate: false } ) );
			return;
		}
		sized = true;
		map.invalidateSize( { animate: false } );
		fit();
	} );
	observer.observe( canvas );

	/** The markers shown, by post id. */
	const layers = new Map();

	const layerOf = ( marker ) => {
		const { icon: markerIconOf, offset } = markerIcon( marker, icons );
		return leaflet
			.marker( [ marker.lat, marker.lng ], {
				icon: markerIconOf,
				title: marker.title,
				autoPanOnFocus: false,
			} )
			.bindPopup(
				() => {
					const popup = popupContent( marker );
					onPopup( marker, popup );
					return popup;
				},
				{
					offset,
					autoPanPaddingTopLeft: POPUP_MARGIN,
				}
			);
	};

	map.on( 'popupopen', ( { popup } ) => {
		popup
			.getElement()
			.querySelector( '.leaflet-popup-close-button' )
			?.setAttribute( 'aria-label', labels.close );
	} );

	return {
		instance: map,

		/**
		 * Shows a state: its markers, and its area, or else its view, or else where its markers are.
		 *
		 * @param {Object[]}    markers
		 * @param {string}      area    '' without one.
		 * @param {Object|null} view    lat, lng, zoom: where it opens while nothing filters the listing.
		 */
		update( markers, area, view = null ) {
			const key = JSON.stringify( markers );
			const otherMarkers = key !== shownMarkers;
			const otherArea = area !== shownArea;
			const otherView =
				JSON.stringify( view ) !== JSON.stringify( shownView );
			shownView = view;

			if ( otherMarkers ) {
				shownMarkers = key;
				clusters.clearLayers();
				layers.clear();
				markers.forEach( ( marker ) =>
					layers.set( marker.id, layerOf( marker ) )
				);
				clusters.addLayers( [ ...layers.values() ] );
			}
			if ( otherArea ) {
				shownArea = area;
				// Where the visitor moved it: there already
				if ( area === '' || area !== movedTo ) {
					movedTo = '';
					fit();
				}
			} else if (
				( otherMarkers || otherView ) &&
				area === '' &&
				movedTo === ''
			) {
				fit();
			}
		},

		/**
		 * Zooms to a post's marker, out of its group, and opens its popup,
		 * without filtering on the area that shows it.
		 *
		 * @param {number} id A post id.
		 * @return {boolean} Whether the map has a marker for it.
		 */
		openMarker( id ) {
			const layer = layers.get( Number( id ) );
			if ( ! layer ) {
				return false;
			}
			opening = true;
			clusters.zoomToShowLayer( layer, () => {
				layer.openPopup();
				opening = false;
			} );
			return true;
		},

		remove() {
			clearTimeout( timer );
			observer.disconnect();
			map.remove();
			canvas.remove();
		},
	};
}

export { leaflet };
