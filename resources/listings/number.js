/**
 * Numbers as PHP rounds and prints them, for the URL and the filters.
 */

/**
 * Moves the decimal point of a number written in base 10, without the binary
 * error of a multiplication (1.005 * 100 is 100.49999999999999).
 *
 * @param {number} value
 * @param {number} places
 * @return {number} The number.
 */
const shift = ( value, places ) => {
	const [ mantissa, exponent = '0' ] = String( value ).split( 'e' );
	return Number( `${ mantissa }e${ Number( exponent ) + places }` );
};

/**
 * As PHP's round() (8.4): half away from zero, on the number as written.
 *
 * @param {number} value
 * @param {number} decimals
 * @return {number} The rounded number.
 */
export const round = ( value, decimals ) => {
	const n = Number( value );
	if ( ! Number.isFinite( n ) ) {
		return NaN;
	}
	const rounded = shift(
		Math.round( shift( Math.abs( n ), decimals ) ),
		-decimals
	);
	return n < 0 && rounded !== 0 ? -rounded : rounded;
};

/**
 * A bound as UrlCodec::number() writes it: 1500, 1500.5.
 *
 * @param {number|null|undefined} value
 * @param {number}                decimals
 * @return {string} The bound.
 */
export const formatNumber = ( value, decimals ) =>
	value === null || value === undefined || Number.isNaN( Number( value ) )
		? ''
		: String( round( value, decimals ) );
