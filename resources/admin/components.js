import { useState, useEffect, useCallback, useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { get, post, errorMessage } from './api';
import { ago, duration, number } from './format';

/* Icons, drawn with the current color. */

const paths = {
	search: (
		<>
			<circle cx="10.5" cy="10.5" r="6" />
			<path d="M15 15l5 5" />
		</>
	),
	refresh: (
		<>
			<path d="M21 12a9 9 0 1 1-3-6.7" />
			<path d="M21 4v5h-5" />
		</>
	),
	lock: (
		<>
			<rect x="4" y="11" width="16" height="10" rx="2" />
			<path d="M8 11V7a4 4 0 0 1 8 0v4" />
		</>
	),
	alert: (
		<>
			<path d="M12 3l9.5 17h-19z" />
			<path d="M12 10v4M12 17.5v.5" />
		</>
	),
	info: (
		<>
			<circle cx="12" cy="12" r="9" />
			<path d="M12 11v6M12 7.5v.5" />
		</>
	),
	up: <path d="M6 15l6-6 6 6" />,
	down: <path d="M6 9l6 6 6-6" />,
	close: <path d="M6 6l12 12M18 6L6 18" />,
	check: <path d="M5 12.5l4.5 4.5L19 7.5" />,
	arrow: <path d="M5 12h14M13 6l6 6-6 6" />,
	download: (
		<>
			<path d="M12 4v11M7 11l5 5 5-5" />
			<path d="M5 20h14" />
		</>
	),
	upload: (
		<>
			<path d="M12 16V5M7 9l5-5 5 5" />
			<path d="M5 20h14" />
		</>
	),
};

export const Icon = ( { name, size = 16, strokeWidth = 2, ...props } ) => (
	<svg
		width={ size }
		height={ size }
		viewBox="0 0 24 24"
		fill="none"
		stroke="currentColor"
		strokeWidth={ strokeWidth }
		strokeLinecap="round"
		strokeLinejoin="round"
		aria-hidden="true"
		focusable="false"
		{ ...props }
	>
		{ paths[ name ] }
	</svg>
);

/*
 * The full logo: the name in lowercase with the drop in place of the "a".
 * `color` is the lettering (ink on light, white on dark); `accent` the drop.
 */
export const Wordmark = ( {
	height = 28,
	color = '#14002B',
	accent = '#FF5CAA',
	label = 'MeiliScout',
	...props
} ) => (
	<svg
		width={ Math.round( ( height * 4260 ) / 768.6 ) }
		height={ height }
		viewBox="48 -739 4260 768.6"
		role="img"
		aria-label={ label }
		focusable="false"
		{ ...props }
	>
		<g fill={ color }>
			<path d="M48 0V-490H168L200 -389L141 -395Q166 -423 198.5 -447.5Q231 -472 270.0 -487.5Q309 -503 352 -503Q400 -503 429.5 -486.0Q459 -469 475.0 -440.5Q491 -412 497.5 -376.0Q504 -340 504 -301V0H342V-282Q342 -320 330.0 -332.0Q318 -344 299 -344Q272 -344 246.5 -329.5Q221 -315 195 -289L160 -370H210V0ZM634 0V-282Q634 -320 622.5 -332.0Q611 -344 592 -344Q566 -344 540.0 -329.5Q514 -315 488 -289L435 -395Q460 -423 492.5 -447.5Q525 -472 564.0 -487.5Q603 -503 645 -503Q693 -503 723.0 -486.0Q753 -469 769.0 -440.5Q785 -412 791.0 -376.0Q797 -340 797 -301V0Z" />
			<path d="M1058 9Q984 9 928.5 -22.0Q873 -53 842.0 -110.0Q811 -167 811 -245Q811 -320 842.0 -378.0Q873 -436 928.5 -469.5Q984 -503 1058 -503Q1135 -503 1190.0 -468.0Q1245 -433 1275.0 -375.5Q1305 -318 1305 -247Q1305 -231 1304.0 -218.0Q1303 -205 1301 -197H932V-307H1176L1162 -271Q1162 -318 1137.0 -348.0Q1112 -378 1060 -378Q1012 -378 984.0 -350.0Q956 -322 956 -275V-220Q956 -169 986.0 -141.5Q1016 -114 1070 -114Q1113 -114 1138.5 -130.5Q1164 -147 1181 -173L1289 -115Q1258 -58 1198.0 -24.5Q1138 9 1058 9Z" />
			<path d="M1496 0H1333V-490H1496ZM1321 -645Q1321 -688 1347.0 -713.5Q1373 -739 1415 -739Q1458 -739 1483.0 -713.5Q1508 -688 1508 -645Q1508 -604 1483.0 -578.5Q1458 -553 1415 -553Q1373 -553 1347.0 -578.5Q1321 -604 1321 -645Z" />
			<path d="M1706 5Q1666 5 1631.0 -10.5Q1596 -26 1574.5 -61.0Q1553 -96 1553 -154V-681H1714V-211Q1714 -173 1726.5 -162.5Q1739 -152 1761 -152V1Q1752 3 1735.5 4.0Q1719 5 1706 5Z" />
			<path d="M1955 0H1792V-490H1955ZM1780 -645Q1780 -688 1806.0 -713.5Q1832 -739 1874 -739Q1917 -739 1942.0 -713.5Q1967 -688 1967 -645Q1967 -604 1942.0 -578.5Q1917 -553 1874 -553Q1832 -553 1806.0 -578.5Q1780 -604 1780 -645Z" />
			<path d="M2199 16Q2138 16 2085.5 -6.5Q2033 -29 1987 -85L2073 -174Q2108 -140 2141.5 -125.0Q2175 -110 2211 -110Q2229 -110 2241.0 -117.5Q2253 -125 2253 -136Q2253 -146 2245.5 -153.0Q2238 -160 2215.5 -167.0Q2193 -174 2150 -185Q2071 -205 2034.0 -242.5Q1997 -280 1997 -341Q1997 -386 2021.0 -423.5Q2045 -461 2090.0 -483.5Q2135 -506 2196 -506Q2269 -506 2320.0 -479.0Q2371 -452 2405 -414L2310 -329Q2286 -350 2253.5 -363.0Q2221 -376 2183 -376Q2163 -376 2150.0 -369.5Q2137 -363 2137 -351Q2137 -340 2154.5 -331.5Q2172 -323 2227 -310Q2318 -288 2359.0 -249.5Q2400 -211 2400 -146Q2400 -98 2374.5 -61.5Q2349 -25 2303.5 -4.5Q2258 16 2199 16Z" />
			<path d="M2651 13Q2576 13 2519.5 -20.0Q2463 -53 2431.0 -112.0Q2399 -171 2399 -246Q2399 -320 2431.0 -378.0Q2463 -436 2519.5 -469.5Q2576 -503 2651 -503Q2736 -503 2797.0 -462.0Q2858 -421 2884 -352L2739 -286Q2726 -314 2706.0 -329.5Q2686 -345 2653 -345Q2614 -345 2587.5 -318.0Q2561 -291 2561 -246Q2561 -199 2587.5 -172.5Q2614 -146 2653 -146Q2686 -146 2706.0 -161.0Q2726 -176 2739 -203L2884 -139Q2858 -70 2796.5 -28.5Q2735 13 2651 13Z" />
			<path transform="translate(70 0)" d="M3573 13Q3519 13 3484.5 -3.0Q3450 -19 3431.0 -46.5Q3412 -74 3404.5 -110.5Q3397 -147 3397 -189V-490H3559V-207Q3559 -170 3573.5 -157.5Q3588 -145 3611 -145Q3629 -145 3646.5 -151.0Q3664 -157 3681.5 -169.0Q3699 -181 3716 -200L3750 -120H3700V-490H3863V0H3743L3710 -101L3769 -94Q3745 -67 3714.0 -42.5Q3683 -18 3647.5 -2.5Q3612 13 3573 13Z" />
			<path transform="translate(70 0)" d="M4151 8Q4064 8 4014.5 -33.0Q3965 -74 3965 -169V-484L3963 -490L3997 -609H4127V-213Q4127 -177 4143.5 -162.0Q4160 -147 4187 -147Q4202 -147 4215.5 -150.0Q4229 -153 4238 -156V-4Q4219 2 4198.0 5.0Q4177 8 4151 8ZM3889 -340V-490H4238V-340Z" />
		</g>
		<path
			transform="translate(2887 0) rotate(-90 287.2 -237)"
			d="M537.8 -259.2 L552.5 5.6 Q553.8 29.6 529.9 28.3 L265 13.6 A258.8 258.8 0 1 1 537.8 -259.2 Z M279 -145Q321 -145 348 -172.5Q375 -200 375 -245Q375 -290 348 -317.5Q321 -345 279 -345Q238 -345 211 -317.5Q184 -290 184 -245Q184 -201 211 -173Q238 -145 279 -145Z"
			fill={ accent }
			fillRule="evenodd"
		/>
	</svg>
);

export const Pill = ( { tone, children } ) => (
	<span className={ 'ms-pill' + ( tone ? ' ms-pill--' + tone : '' ) }>
		{ children }
	</span>
);

export const Switch = ( { checked, onChange, label, disabled } ) => (
	<button
		type="button"
		role="switch"
		className="ms-switch"
		aria-checked={ checked ? 'true' : 'false' }
		aria-label={ label }
		disabled={ disabled }
		onClick={ () => onChange( ! checked ) }
	>
		<span className="ms-switch__knob" />
	</button>
);

export const Banner = ( {
	tone = 'attention',
	icon = 'refresh',
	title,
	children,
	actions,
} ) => (
	<section
		className={ 'ms-banner ms-banner--' + tone }
		role={ tone === 'error' ? 'alert' : undefined }
	>
		<span className="ms-banner__icon">
			<Icon name={ icon } size={ 24 } />
		</span>
		<div className="ms-banner__text">
			{ title && <h2>{ title }</h2> }
			{ children }
		</div>
		{ actions && <div className="ms-banner__actions">{ actions }</div> }
	</section>
);

export const Skeleton = ( { height = 120 } ) => (
	<div className="ms-skeleton" style={ { height } } aria-hidden="true" />
);

/**
 * Loads a REST resource, and reloads it on demand.
 *
 * @param {string} path
 * @param {Object} query
 * @return {Object} { data, error, loading, reload, setData }
 */
export const useResource = ( path, query = null ) => {
	const [ state, setState ] = useState( {
		data: null,
		error: null,
		loading: true,
	} );
	const queryKey = JSON.stringify( query );

	const reload = useCallback( () => {
		setState( ( previous ) => ( { ...previous, loading: true } ) );

		return get( path, query ?? {} ).then(
			( data ) => {
				setState( { data, error: null, loading: false } );

				return data;
			},
			( error ) =>
				setState( ( previous ) => ( {
					...previous,
					error: errorMessage( error ),
					loading: false,
				} ) )
		);
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ path, queryKey ] );

	useEffect( () => {
		reload();
	}, [ reload ] );

	const setData = ( data ) =>
		setState( ( previous ) => ( { ...previous, data } ) );

	return { ...state, reload, setData };
};

/**
 * Short messages at the corner of the screen.
 *
 * @return {Array} [ toast element, show( message, tone ) ]
 */
export const useToast = () => {
	const [ toast, setToast ] = useState( null );
	const timer = useRef();

	const show = useCallback( ( message, tone = 'info' ) => {
		clearTimeout( timer.current );
		setToast( { message, tone } );
		timer.current = setTimeout( () => setToast( null ), 5000 );
	}, [] );

	useEffect( () => () => clearTimeout( timer.current ), [] );

	const element = toast ? (
		<div
			className={
				'ms-toast' +
				( toast.tone === 'error' ? ' ms-toast--error' : '' )
			}
			role={ toast.tone === 'error' ? 'alert' : 'status' }
		>
			{ toast.message }
		</div>
	) : null;

	return [ element, show ];
};

/* Activity log */

const quoted = ( text ) =>
	sprintf(
		/* translators: %s: a post title or a term name, quoted */
		__( '“%s”', 'meiliscout' ),
		text
	);

/**
 * What an activity entry was, in words.
 *
 * @param {Object} entry
 * @return {string} The description.
 */
export const describeOperation = ( entry ) => {
	const label = entry.label ? quoted( entry.label ) : '';

	switch ( entry.operation ) {
		case 'full.update':
			return __( 'Full indexation · update', 'meiliscout' );
		case 'full.rebuild':
			return __( 'Full indexation · rebuild', 'meiliscout' );
		case 'post.index':
			/* translators: %s: the post title */
			return sprintf( __( 'Content saved · %s', 'meiliscout' ), label );
		case 'post.remove':
			/* translators: %s: the post title */
			return sprintf( __( 'Content removed · %s', 'meiliscout' ), label );
		case 'term.index':
			/* translators: %s: the term name */
			return sprintf( __( 'Term saved · %s', 'meiliscout' ), label );
		case 'term.remove':
			/* translators: %s: the term name */
			return sprintf( __( 'Term deleted · %s', 'meiliscout' ), label );
		case 'posts_for_term.reindex':
			return sprintf(
				/* translators: %s: the term name */
				__(
					'Term renamed, its contents re-indexed · %s',
					'meiliscout'
				),
				label
			);
		case 'documents.sync':
			return sprintf(
				/* translators: %s: an index name and the number of documents written */
				__( 'Documents written · %s', 'meiliscout' ),
				entry.label
			);
		case 'documents.delete':
			return sprintf(
				/* translators: %s: an index name and the filter of the documents deleted */
				__( 'Documents deleted · %s', 'meiliscout' ),
				entry.label
			);
		default:
			return entry.operation;
	}
};

export const StatusPill = ( { status } ) =>
	status === 'success' ? (
		<Pill tone="success">{ __( 'Succeeded', 'meiliscout' ) }</Pill>
	) : (
		<Pill tone="error">{ __( 'Failed', 'meiliscout' ) }</Pill>
	);

export const ActivityTable = ( { entries, showKind = false, onRetried } ) => {
	const [ retrying, setRetrying ] = useState( null );
	const [ toast, showToast ] = useToast();

	const retry = ( entry ) => {
		setRetrying( entry.id );
		post( `/activity/${ entry.id }/retry` )
			.then( ( result ) => {
				showToast(
					result.status === 'success'
						? __(
								'Done: the change reached Meilisearch.',
								'meiliscout'
						  )
						: __( 'It failed again: see the log.', 'meiliscout' ),
					result.status === 'success' ? 'info' : 'error'
				);
				onRetried?.();
			} )
			.catch( ( error ) => showToast( errorMessage( error ), 'error' ) )
			.finally( () => setRetrying( null ) );
	};

	if ( ! entries.length ) {
		return (
			<p className="ms-empty">
				{ __( 'Nothing indexed yet.', 'meiliscout' ) }
			</p>
		);
	}

	const columns = showKind ? 6 : 5;

	return (
		<div className="ms-table-wrap">
			{ toast }
			<table className="ms-table">
				<thead>
					<tr>
						<th scope="col">{ __( 'Status', 'meiliscout' ) }</th>
						<th scope="col">{ __( 'Operation', 'meiliscout' ) }</th>
						{ showKind && (
							<th scope="col">{ __( 'Mode', 'meiliscout' ) }</th>
						) }
						<th scope="col">{ __( 'Items', 'meiliscout' ) }</th>
						<th scope="col">{ __( 'Duration', 'meiliscout' ) }</th>
						<th scope="col">{ __( 'Date', 'meiliscout' ) }</th>
					</tr>
				</thead>
				<tbody>
					{ entries.map( ( entry ) => [
						<tr key={ entry.id }>
							<td>
								<StatusPill status={ entry.status } />
							</td>
							<td>{ describeOperation( entry ) }</td>
							{ showKind && (
								<td className="ms-table__muted">
									{ entry.kind === 'full'
										? __( 'Full', 'meiliscout' )
										: __( 'Real time', 'meiliscout' ) }
								</td>
							) }
							<td className="ms-table__num">
								{ number( entry.items ) }
							</td>
							<td className="ms-table__num">
								{ duration( entry.duration_ms ) }
							</td>
							<td className="ms-table__muted">
								{ ago( entry.time ) }
							</td>
						</tr>,
						entry.status === 'error' && (
							<tr
								key={ entry.id + '-error' }
								className="ms-table__detail"
							>
								<td colSpan={ columns }>
									{ entry.error }{ ' ' }
									{ entry.retryable && (
										<button
											type="button"
											className="ms-link-button"
											disabled={ retrying === entry.id }
											onClick={ () => retry( entry ) }
										>
											{ retrying === entry.id
												? __(
														'Retrying…',
														'meiliscout'
												  )
												: __(
														'Retry now',
														'meiliscout'
												  ) }
										</button>
									) }
									{ entry.retried && (
										<span>
											{ __( '(retried)', 'meiliscout' ) }
										</span>
									) }
								</td>
							</tr>
						),
					] ) }
				</tbody>
			</table>
		</div>
	);
};
