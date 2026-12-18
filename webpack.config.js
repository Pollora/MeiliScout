const path = require('path');
const DependencyExtractionWebpackPlugin = require('@wordpress/dependency-extraction-webpack-plugin');

// Two builds: the admin app and the listings' blocks (scripts), and the
// clients of the listings and the suggest fields (script modules, for the Interactivity API). wp-scripts
// builds modules with this flag.
process.env.WP_EXPERIMENTAL_MODULES = 'true';

const [scriptConfig, moduleConfig] = require('@wordpress/scripts/config/webpack.config');

// The maps' module (Listings::MAP_MODULE): the client imports it through the import map, never by a
// path relative to its own URL, which an optimisation plugin's minified copy would break
const MAP_MODULE = '@meiliscout/listing-map';

module.exports = [
	{
		...scriptConfig,
		entry: {
			// Not admin.js: wp i18n make-json turns any name ending in "min.js" into a wrong file name
			app: path.resolve(__dirname, 'resources/admin/index.js'),
			// The listings' blocks in the editor, and their default look (build/listings/style.css)
			'listings/editor': path.resolve(__dirname, 'resources/listings/editor/index.js'),
			'listings/style': path.resolve(__dirname, 'resources/listings/front.css'),
			// Not listings/map: the maps' code, which the listings' client loads, has that name
			'listings/map-style': [
				'leaflet/dist/leaflet.css',
				'leaflet.markercluster/dist/MarkerCluster.Default.css',
				path.resolve(__dirname, 'resources/listings/map.css'),
			],
			// The search fields with suggestions' default look
			'suggest/style': path.resolve(__dirname, 'resources/suggest/front.css'),
		},
		output: {
			...scriptConfig.output,
			path: path.resolve(__dirname, 'build'),
		},
		optimization: {
			...scriptConfig.optimization,
			splitChunks: {
				...scriptConfig.optimization.splitChunks,
				cacheGroups: {
					...scriptConfig.optimization.splitChunks.cacheGroups,
					// Leaflet stays in listings/editor-map.js, rather than in a chunk named after a number
					defaultVendors: false,
				},
			},
		},
	},
	{
		...moduleConfig,
		entry: {
			'listings/view': path.resolve(__dirname, 'resources/listings/view.js'),
			'listings/map': path.resolve(__dirname, 'resources/listings/map.js'),
			'suggest/view': path.resolve(__dirname, 'resources/suggest/view.js'),
		},
		output: {
			...moduleConfig.output,
			path: path.resolve(__dirname, 'build'),
		},
		optimization: {
			...moduleConfig.optimization,
			// Leaflet stays in listings/map.js, rather than in a chunk named after a number
			splitChunks: false,
		},
		plugins: [
			...moduleConfig.plugins.filter((plugin) => !(plugin instanceof DependencyExtractionWebpackPlugin)),
			// The client's asset file then lists the maps' module as a dynamic dependency
			new DependencyExtractionWebpackPlugin({
				requestToExternalModule: (request) => (request === MAP_MODULE ? true : undefined),
			}),
		],
	},
];
