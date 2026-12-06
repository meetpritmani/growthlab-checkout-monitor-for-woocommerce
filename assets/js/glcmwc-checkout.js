/**
 * GrowthLab Checkout Monitor: browser capture.
 *
 * Reports JavaScript errors and the error notices a shopper actually sees on the
 * cart and checkout pages. No personal data is read from form fields.
 */
( function () {
	'use strict';

	var cfg = window.glcmwcConfig;

	if ( ! cfg || ! cfg.endpoint || ! cfg.nonce ) {
		return;
	}

	var MAX_EVENTS = 20;
	var sent = 0;
	var attempt = '';
	var lastEventAt = 0;
	var lastSubmitAt = 0;
	var recent = {};
	var seenNodes = typeof WeakSet === 'function' ? new WeakSet() : null;
	var leaving = false;

	// Browser noise that is not a checkout problem.
	var BENIGN = /transition was (aborted|skipped)|view ?transition|the operation was aborted|aborterror|resizeobserver loop/i;

	var BANNERS = '.woocommerce-error, .woocommerce-NoticeGroup-checkout .woocommerce-error, .wc-block-components-notice-banner.is-error, .wc-block-store-notice.is-error';
	var INLINE = '.wc-block-components-validation-error';
	var SUBMIT = '#place_order, .wc-block-components-checkout-place-order-button';

	function newId() {
		return Date.now().toString( 36 ) + Math.random().toString( 36 ).slice( 2, 10 );
	}

	function tidy( text ) {
		return String( text || '' ).replace( /\s+/g, ' ' ).trim().slice( 0, 500 );
	}

	function send( type, message, extra ) {
		message = tidy( message );

		if ( ! message || sent >= MAX_EVENTS ) {
			return;
		}

		var now = Date.now();
		var key = type + '|' + message;

		if ( recent[ key ] && now - recent[ key ] < 2000 ) {
			return;
		}

		recent[ key ] = now;

		// Events within three seconds of each other belong to one attempt.
		if ( ! attempt || now - lastEventAt > 3000 ) {
			attempt = newId();
		}

		lastEventAt = now;
		sent++;

		var body = new URLSearchParams();
		body.append( 'glcmwc_nonce', cfg.nonce );
		body.append( 'type', type );
		body.append( 'message', message );
		body.append( 'page', cfg.page || 'checkout' );
		body.append( 'checkout_type', cfg.checkoutType || '' );
		body.append( 'attempt', attempt );
		body.append( 'url', window.location.pathname );

		if ( cfg.restNonce ) {
			body.append( '_wpnonce', cfg.restNonce );
		}

		if ( extra && extra.file ) {
			body.append( 'file', String( extra.file ).slice( 0, 500 ) );
			body.append( 'line', String( parseInt( extra.line, 10 ) || 0 ) );
		}

		try {
			if ( navigator.sendBeacon && navigator.sendBeacon( cfg.endpoint, body ) ) {
				return;
			}
		} catch ( e ) {
			// Fall through to fetch.
		}

		if ( window.fetch ) {
			window.fetch( cfg.endpoint, {
				method: 'POST',
				body: body,
				credentials: 'same-origin',
				keepalive: true,
			} ).catch( function () {} );
		}
	}

	// Errors thrown while the page is being left (redirect to order received, etc.) are not shopper-facing.
	window.addEventListener( 'pagehide', function () {
		leaving = true;
	} );

	window.addEventListener( 'beforeunload', function () {
		leaving = true;
	} );

	// JavaScript errors.
	window.addEventListener( 'error', function ( event ) {
		if ( leaving ) {
			return;
		}

		// Ignore failed resource loads and opaque cross-origin errors.
		if ( event.target && event.target !== window ) {
			return;
		}

		if ( ! event.message || event.message === 'Script error.' || BENIGN.test( event.message ) ) {
			return;
		}

		if ( event.filename && event.filename.indexOf( 'glcmwc-checkout' ) !== -1 ) {
			return;
		}

		send( 'js', event.message, { file: event.filename, line: event.lineno } );
	} );

	window.addEventListener( 'unhandledrejection', function ( event ) {
		var reason = event.reason;
		var message = reason && reason.message ? reason.message : String( reason || '' );

		if ( leaving || ! message || message === 'undefined' ) {
			return;
		}

		// Aborted fetches and page/view transitions are normal browser behaviour, not errors.
		if ( ( reason && reason.name === 'AbortError' ) || BENIGN.test( message ) ) {
			return;
		}

		send( 'js', 'Unhandled promise rejection: ' + message );
	} );

	// Remember Place order clicks so inline field errors count only after a real attempt.
	document.addEventListener(
		'click',
		function ( event ) {
			if ( event.target && event.target.closest && event.target.closest( SUBMIT ) ) {
				lastSubmitAt = Date.now();

				// Field errors already on screen before the click block this attempt too,
				// but no new node appears for the observer, so look for them directly.
				window.setTimeout( function () {
					scan( document.body );
				}, 500 );
			}
		},
		true
	);

	document.addEventListener(
		'submit',
		function ( event ) {
			if ( event.target && event.target.matches && event.target.matches( 'form.checkout, form.woocommerce-cart-form' ) ) {
				lastSubmitAt = Date.now();
			}
		},
		true
	);

	function reportNotice( el ) {
		if ( seenNodes ) {
			if ( seenNodes.has( el ) ) {
				return;
			}
			seenNodes.add( el );
		}

		var items = el.querySelectorAll( 'li' );

		if ( items.length ) {
			for ( var i = 0; i < items.length; i++ ) {
				send( 'notice', items[ i ].textContent );
			}
			return;
		}

		// Block banners: read only the message, not button labels.
		var content = el.querySelector( '.wc-block-components-notice-banner__content' );
		send( 'notice', ( content || el ).textContent );
	}

	function scan( root ) {
		if ( ! root || root.nodeType !== 1 ) {
			return;
		}

		var afterSubmit = Date.now() - lastSubmitAt < 5000;
		var selector = afterSubmit ? BANNERS + ', ' + INLINE : BANNERS;
		var found = [];

		if ( root.matches( selector ) ) {
			found.push( root );
		}

		var inner = root.querySelectorAll( selector );

		for ( var i = 0; i < inner.length; i++ ) {
			found.push( inner[ i ] );
		}

		for ( var j = 0; j < found.length; j++ ) {
			// Skip a list nested inside a banner already reported.
			if ( found[ j ].parentElement && found[ j ].parentElement.closest( BANNERS ) ) {
				continue;
			}
			reportNotice( found[ j ] );
		}
	}

	function start() {
		scan( document.body );

		if ( typeof MutationObserver !== 'function' ) {
			return;
		}

		new MutationObserver( function ( mutations ) {
			for ( var i = 0; i < mutations.length; i++ ) {
				var added = mutations[ i ].addedNodes;

				for ( var j = 0; j < added.length; j++ ) {
					scan( added[ j ] );
				}
			}
		} ).observe( document.body, { childList: true, subtree: true } );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
} )();
