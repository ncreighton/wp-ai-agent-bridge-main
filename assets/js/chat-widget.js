/**
 * Front-end chat widget and semantic search behaviour.
 */
( function () {
	'use strict';

	var i18n = ( window.wpaiabConfig && window.wpaiabConfig.i18n ) || {};

	/**
	 * Append a message bubble to a chat log.
	 *
	 * @param {HTMLElement} log  The log container.
	 * @param {string}      role 'user' or 'assistant'.
	 * @param {string}      text Message text.
	 * @return {HTMLElement} The created element.
	 */
	function addMessage( log, role, text ) {
		var bubble = document.createElement( 'div' );
		bubble.className = 'wpaiab-chat__message wpaiab-chat__message--' + role;
		bubble.textContent = text;
		log.appendChild( bubble );
		log.scrollTop = log.scrollHeight;
		return bubble;
	}

	/**
	 * Wire up one chat instance.
	 *
	 * @param {HTMLElement} root The .wpaiab-chat element.
	 */
	function initChat( root ) {
		var form = root.querySelector( '.wpaiab-chat__form' );
		var input = root.querySelector( '.wpaiab-chat__input' );
		var log = root.querySelector( '.wpaiab-chat__log' );
		var send = root.querySelector( '.wpaiab-chat__send' );
		var context = parseInt( root.getAttribute( 'data-context' ), 10 ) || 0;
		var history = [];

		if ( ! form || ! input || ! log ) {
			return;
		}

		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();

			var text = input.value.trim();

			if ( ! text ) {
				return;
			}

			addMessage( log, 'user', text );
			history.push( { role: 'user', content: text } );
			input.value = '';
			input.disabled = true;

			if ( send ) {
				send.disabled = true;
			}

			var pending = addMessage( log, 'assistant', i18n.thinking || 'Thinking…' );
			pending.classList.add( 'is-pending' );

			window.wpAIBridge
				.chat( history.slice( -10 ), context ? { context: context } : {} )
				.then( function ( response ) {
					pending.classList.remove( 'is-pending' );
					pending.textContent = response.content;
					history.push( { role: 'assistant', content: response.content } );
				} )
				.catch( function ( error ) {
					pending.classList.remove( 'is-pending' );
					pending.classList.add( 'is-error' );
					pending.textContent = error.message || i18n.error || 'Something went wrong.';
					// Drop the unanswered turn so the next request is coherent.
					history.pop();
				} )
				.then( function () {
					input.disabled = false;

					if ( send ) {
						send.disabled = false;
					}

					input.focus();
				} );
		} );
	}

	/**
	 * Wire up the floating launcher.
	 */
	function initLauncher() {
		var launcher = document.querySelector( '.wpaiab-chat-launcher' );

		if ( ! launcher ) {
			return;
		}

		var panel = document.getElementById( launcher.getAttribute( 'aria-controls' ) );

		if ( ! panel ) {
			return;
		}

		launcher.addEventListener( 'click', function () {
			var opening = panel.hasAttribute( 'hidden' );

			if ( opening ) {
				panel.removeAttribute( 'hidden' );
				var field = panel.querySelector( '.wpaiab-chat__input' );

				if ( field ) {
					field.focus();
				}
			} else {
				panel.setAttribute( 'hidden', '' );
			}

			launcher.setAttribute( 'aria-expanded', opening ? 'true' : 'false' );
		} );

		var close = panel.querySelector( '.wpaiab-chat__close' );

		if ( close ) {
			close.addEventListener( 'click', function () {
				panel.setAttribute( 'hidden', '' );
				launcher.setAttribute( 'aria-expanded', 'false' );
				launcher.focus();
			} );
		}
	}

	/**
	 * Wire up one semantic search instance.
	 *
	 * @param {HTMLElement} root The .wpaiab-search element.
	 */
	function initSearch( root ) {
		var form = root.querySelector( '.wpaiab-search__form' );
		var input = root.querySelector( '.wpaiab-search__input' );
		var results = root.querySelector( '.wpaiab-search__results' );
		var limit = parseInt( root.getAttribute( 'data-limit' ), 10 ) || 5;

		if ( ! form || ! input || ! results ) {
			return;
		}

		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();

			var query = input.value.trim();

			if ( ! query ) {
				return;
			}

			results.textContent = i18n.thinking || 'Searching…';

			window.wpAIBridge
				.search( query, { limit: limit } )
				.then( function ( response ) {
					results.textContent = '';

					if ( ! response.results || ! response.results.length ) {
						results.textContent = i18n.noResults || 'No matching content found.';
						return;
					}

					var list = document.createElement( 'ul' );
					list.className = 'wpaiab-search__list';

					response.results.forEach( function ( item ) {
						var li = document.createElement( 'li' );
						var link = document.createElement( 'a' );

						link.href = item.url;
						link.textContent = item.title;

						var excerpt = document.createElement( 'p' );
						excerpt.className = 'wpaiab-search__excerpt';
						excerpt.textContent = item.excerpt;

						li.appendChild( link );
						li.appendChild( excerpt );
						list.appendChild( li );
					} );

					results.appendChild( list );
				} )
				.catch( function ( error ) {
					results.textContent = error.message || i18n.error || 'Search failed.';
				} );
		} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		Array.prototype.forEach.call( document.querySelectorAll( '.wpaiab-chat' ), initChat );
		Array.prototype.forEach.call( document.querySelectorAll( '.wpaiab-search' ), initSearch );
		initLauncher();
	} );
} )();
