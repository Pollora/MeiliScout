/** Started a little before it is seen. */
const NEAR_MARGIN = '200px';

/**
 * Waits for an element to come near the screen. A hidden one (a closed
 * panel, a tab) waits until it shows.
 *
 * @param {HTMLElement} element
 * @param {Function}    start   Called once.
 * @return {Function} Stops waiting.
 */
export const whenNear = ( element, start ) => {
	const observer = new window.IntersectionObserver(
		( entries ) => {
			if ( entries.some( ( { isIntersecting } ) => isIntersecting ) ) {
				observer.disconnect();
				start();
			}
		},
		{ rootMargin: NEAR_MARGIN }
	);
	observer.observe( element );
	return () => observer.disconnect();
};
