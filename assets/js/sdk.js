/**
 * WP AI Agent Bridge — browser SDK.
 *
 * Exposes `window.wpAIBridge`, a thin promise-based wrapper around the
 * `ai-bridge/v1` REST namespace. No build step, no dependencies.
 *
 * @example
 * const { content } = await wpAIBridge.chat( 'Summarise this page', { context: 42 } );
 */
( function ( global ) {
	'use strict';

	var config = global.wpaiabConfig || {};

	/**
	 * Error thrown for any non-2xx response, carrying the REST error code.
	 *
	 * @param {string} message Human readable message.
	 * @param {string} code    REST error code, e.g. wpaiab_rate_limited.
	 * @param {number} status  HTTP status.
	 */
	function BridgeError( message, code, status ) {
		this.name = 'BridgeError';
		this.message = message;
		this.code = code || 'wpaiab_error';
		this.status = status || 0;
	}

	BridgeError.prototype = Object.create( Error.prototype );
	BridgeError.prototype.constructor = BridgeError;

	/**
	 * Issue a request against the plugin's REST namespace.
	 *
	 * @param {string} route  Route path, e.g. '/chat'.
	 * @param {Object} body   JSON body. Omit for GET.
	 * @param {string} method HTTP method. Defaults to POST when a body is given.
	 * @return {Promise<Object>} Parsed response body.
	 */
	function request( route, body, method ) {
		var base = ( config.restUrl || '' ).replace( /\/$/, '' );
		var httpMethod = method || ( body ? 'POST' : 'GET' );

		var options = {
			method: httpMethod,
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
			},
		};

		if ( config.nonce ) {
			options.headers[ 'X-WP-Nonce' ] = config.nonce;
		}

		if ( body ) {
			options.body = JSON.stringify( body );
		}

		return global.fetch( base + route, options ).then( function ( response ) {
			return response
				.json()
				.catch( function () {
					return {};
				} )
				.then( function ( payload ) {
					if ( ! response.ok ) {
						throw new BridgeError(
							payload.message || ( config.i18n && config.i18n.error ) || 'Request failed',
							payload.code,
							response.status
						);
					}

					return payload;
				} );
		} );
	}

	var sdk = {
		BridgeError: BridgeError,
		request: request,

		/**
		 * Send a chat message.
		 *
		 * @param {string|Array} message Prompt string, or an array of role/content messages.
		 * @param {Object}       options Optional provider, model, system, context, temperature.
		 * @return {Promise<Object>} `{ content, model, provider, usage }`.
		 */
		chat: function ( message, options ) {
			var body = Object.assign( {}, options || {} );

			if ( Array.isArray( message ) ) {
				body.messages = message;
			} else {
				body.message = message;
			}

			return request( '/chat', body );
		},

		/**
		 * Run a content generation task.
		 *
		 * @param {string} task    Task slug, e.g. 'summarize'.
		 * @param {Object} options Must include `text` or `post_id`.
		 * @return {Promise<Object>} `{ task, result, post_id, saved }`.
		 */
		content: function ( task, options ) {
			return request( '/content', Object.assign( { task: task }, options || {} ) );
		},

		/**
		 * Run a structured analysis.
		 *
		 * @param {string} analysis Analysis slug, e.g. 'sentiment'.
		 * @param {Object} options  Must include `text` or `post_id`.
		 * @return {Promise<Object>} `{ analysis, result }`.
		 */
		analyze: function ( analysis, options ) {
			return request( '/analyze', Object.assign( { analysis: analysis }, options || {} ) );
		},

		/**
		 * Create embedding vectors.
		 *
		 * @param {string|Array} input   One or more strings.
		 * @param {Object}       options Optional provider and model.
		 * @return {Promise<Object>} `{ model, dimensions, vectors }`.
		 */
		embed: function ( input, options ) {
			return request( '/embeddings', Object.assign( { input: input }, options || {} ) );
		},

		/**
		 * Semantic search over indexed posts.
		 *
		 * @param {string} query   Natural language query.
		 * @param {Object} options Optional limit and min_score.
		 * @return {Promise<Object>} `{ results: [ { post_id, title, url, excerpt, score } ] }`.
		 */
		search: function ( query, options ) {
			return request( '/embeddings/search', Object.assign( { query: query }, options || {} ) );
		},

		/**
		 * Read plugin configuration state.
		 *
		 * @return {Promise<Object>} Status payload.
		 */
		status: function () {
			return request( '/status', null, 'GET' );
		},
	};

	global.wpAIBridge = sdk;
} )( window );
