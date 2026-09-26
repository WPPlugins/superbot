/**
 * SuperBot AI admin settings page.
 *
 * One job: copy a feed URL to the clipboard. Delegated from the document so it
 * keeps working regardless of where the fields are rendered, and it announces
 * the result through the button label because there is no other feedback.
 */
( function () {
	'use strict';

	var RESET_MS = 1200;

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '[data-superbot-copy]' );
		if ( ! button ) {
			return;
		}

		var input = document.getElementById( button.getAttribute( 'data-superbot-copy' ) );
		if ( ! input ) {
			return;
		}

		var original = button.getAttribute( 'data-label-idle' ) || button.textContent;
		var copied = button.getAttribute( 'data-label-copied' ) || 'Copied';

		var done = function () {
			button.textContent = copied;
			window.setTimeout( function () {
				button.textContent = original;
			}, RESET_MS );
		};

		input.select();

		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( input.value ).then( done, function () {
				// Clipboard permission can be refused; the text is selected, so
				// the manual copy the user already knows still works.
				done();
			} );
			return;
		}

		try {
			document.execCommand( 'copy' );
		} catch ( error ) {
			// Selected either way.
		}
		done();
	} );

	// The feed URLs are long and are meant to be copied whole, so focusing one
	// selects it. This lived in an inline onfocus attribute; inline handlers
	// are exactly what a content-security policy blocks.
	document.addEventListener(
		'focus',
		function ( event ) {
			var field = event.target;
			if ( field && field.matches && field.matches( '.superbot-ai-url-row input' ) ) {
				field.select();
			}
		},
		true
	);
} )();
