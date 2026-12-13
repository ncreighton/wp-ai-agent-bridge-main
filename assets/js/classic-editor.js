/**
 * Classic editor meta box behaviour.
 */
( function () {
	'use strict';

	var settings = window.wpaiabEditor || {};
	var REST_PATH = '/' + ( settings.restUrl || '' ).split( '/wp-json/' ).pop();

	/**
	 * Read the post body out of TinyMCE or the plain textarea.
	 *
	 * @return {string} Plain text source.
	 */
	function sourceText() {
		var title = document.getElementById( 'title' );
		var content = '';
		var editor = window.tinyMCE && window.tinyMCE.get( 'content' );

		if ( editor && ! editor.isHidden() ) {
			content = editor.getContent( { format: 'text' } );
		} else {
			var textarea = document.getElementById( 'content' );
			content = textarea ? textarea.value : '';
		}

		return ( ( title ? title.value : '' ) + '\n\n' + content ).trim();
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		var box = document.querySelector( '.wpaiab-metabox' );

		if ( ! box ) {
			return;
		}

		var taskField = box.querySelector( '#wpaiab-task' );
		var languageRow = box.querySelector( '.wpaiab-language-row' );
		var languageField = box.querySelector( '#wpaiab-language' );
		var runButton = box.querySelector( '#wpaiab-run' );
		var spinner = box.querySelector( '#wpaiab-spinner' );
		var outputBox = box.querySelector( '#wpaiab-output' );
		var outputField = outputBox.querySelector( 'textarea' );
		var copyButton = box.querySelector( '#wpaiab-copy' );
		var errorBox = box.querySelector( '#wpaiab-error' );

		/**
		 * Show or hide the language selector.
		 */
		function syncLanguageRow() {
			if ( 'translate' === taskField.value ) {
				languageRow.removeAttribute( 'hidden' );
			} else {
				languageRow.setAttribute( 'hidden', '' );
			}
		}

		taskField.addEventListener( 'change', syncLanguageRow );
		syncLanguageRow();

		runButton.addEventListener( 'click', function () {
			var text = sourceText();

			errorBox.setAttribute( 'hidden', '' );

			if ( ! text ) {
				errorBox.textContent = 'Add some content first.';
				errorBox.removeAttribute( 'hidden' );
				return;
			}

			runButton.disabled = true;
			spinner.classList.add( 'is-active' );

			var data = {
				task: taskField.value,
				text: text,
				post_id: parseInt( box.getAttribute( 'data-post-id' ), 10 ) || 0,
			};

			if ( 'translate' === taskField.value ) {
				data.language = languageField.value;
			}

			window.wp
				.apiFetch( {
					path: REST_PATH + '/content',
					method: 'POST',
					data: data,
				} )
				.then( function ( response ) {
					outputField.value = response.result;
					outputBox.removeAttribute( 'hidden' );
				} )
				.catch( function ( error ) {
					errorBox.textContent = error.message || 'The request failed.';
					errorBox.removeAttribute( 'hidden' );
				} )
				.then( function () {
					runButton.disabled = false;
					spinner.classList.remove( 'is-active' );
				} );
		} );

		copyButton.addEventListener( 'click', function () {
			outputField.select();

			if ( navigator.clipboard ) {
				navigator.clipboard.writeText( outputField.value );
			} else {
				document.execCommand( 'copy' );
			}
		} );
	} );
} )();
