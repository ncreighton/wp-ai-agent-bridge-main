/**
 * "Generate with AI" button in the media library attachment details panel.
 *
 * Uses event delegation because the media modal renders its fields lazily.
 */
( function () {
	'use strict';

	var config = window.wpaiabAltText || {};

	/**
	 * Find the alt text input that belongs to an attachment.
	 *
	 * @param {number} attachmentId Attachment post ID.
	 * @return {HTMLElement|null} The input, if the panel is rendered.
	 */
	function findAltField( attachmentId ) {
		return (
			document.querySelector( '#attachments-' + attachmentId + '-alt' ) ||
			document.querySelector(
				'.attachment-details [data-setting="alt"] input, .attachment-details [data-setting="alt"] textarea'
			)
		);
	}

	/**
	 * Request alt text for an attachment.
	 *
	 * @param {HTMLElement} button The clicked button.
	 */
	function generate( button ) {
		var attachmentId = parseInt( button.getAttribute( 'data-attachment' ), 10 );
		var status = button.parentNode.querySelector( '.wpaiab-alt-status' );
		var body = new window.FormData();

		body.append( 'action', 'wpaiab_generate_alt_text' );
		body.append( 'nonce', config.nonce );
		body.append( 'attachment_id', attachmentId );

		button.disabled = true;

		if ( status ) {
			status.textContent = config.working || 'Generating…';
			status.className = 'wpaiab-alt-status';
		}

		window
			.fetch( config.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				body: body,
			} )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( payload ) {
				if ( ! payload.success ) {
					throw new Error( ( payload.data && payload.data.message ) || 'Request failed' );
				}

				var field = findAltField( attachmentId );

				if ( field ) {
					field.value = payload.data.alt;
					// Let the media library's own change handler persist it.
					field.dispatchEvent( new window.Event( 'change', { bubbles: true } ) );
				}

				if ( status ) {
					status.textContent = payload.data.alt;
					status.className = 'wpaiab-alt-status is-ok';
				}
			} )
			.catch( function ( error ) {
				if ( status ) {
					status.textContent = error.message;
					status.className = 'wpaiab-alt-status is-error';
				}
			} )
			.then( function () {
				button.disabled = false;
			} );
	}

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest && event.target.closest( '.wpaiab-generate-alt' );

		if ( button ) {
			event.preventDefault();
			generate( button );
		}
	} );
} )();
