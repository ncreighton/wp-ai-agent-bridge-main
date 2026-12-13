/**
 * Settings screen behaviour: provider connection tests.
 */
( function () {
	'use strict';

	var config = window.wpaiabAdmin || {};
	var i18n = config.i18n || {};

	/**
	 * Run a live test against one provider.
	 *
	 * @param {HTMLElement} button The clicked button.
	 */
	function testProvider( button ) {
		var provider = button.getAttribute( 'data-provider' );
		var output = button.parentNode.querySelector( '.wpaiab-test-result' );

		button.disabled = true;
		output.className = 'wpaiab-test-result';
		output.textContent = i18n.testing || 'Testing…';

		window
			.fetch( ( config.restUrl || '' ).replace( /\/$/, '' ) + '/status/test', {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': config.nonce,
				},
				body: JSON.stringify( { provider: provider } ),
			} )
			.then( function ( response ) {
				return response
					.json()
					.catch( function () {
						return {};
					} )
					.then( function ( payload ) {
						return { ok: response.ok, payload: payload };
					} );
			} )
			.then( function ( result ) {
				if ( result.ok ) {
					output.className = 'wpaiab-test-result is-ok';
					output.textContent =
						( i18n.success || 'Connection successful.' ) +
						' (' +
						result.payload.duration_ms +
						' ms)';
				} else {
					output.className = 'wpaiab-test-result is-error';
					output.textContent =
						( i18n.failure || 'Connection failed:' ) + ' ' + ( result.payload.message || '' );
				}
			} )
			.catch( function ( error ) {
				output.className = 'wpaiab-test-result is-error';
				output.textContent = ( i18n.failure || 'Connection failed:' ) + ' ' + error.message;
			} )
			.then( function () {
				button.disabled = false;
			} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		Array.prototype.forEach.call(
			document.querySelectorAll( '.wpaiab-test-provider' ),
			function ( button ) {
				button.addEventListener( 'click', function () {
					testProvider( button );
				} );
			}
		);
	} );
} )();
