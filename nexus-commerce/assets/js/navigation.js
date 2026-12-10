/**
 * File navigation.js.
 *
 * Toggles the navigation menu on small screens and keeps aria-expanded
 * in sync for assistive technologies.
 */
( function () {
	var container = document.getElementById( 'site-navigation' );

	if ( ! container ) {
		return;
	}

	var button = container.getElementsByTagName( 'button' )[0];

	if ( 'undefined' === typeof button ) {
		return;
	}

	var menu = container.getElementsByTagName( 'ul' )[0];

	// Hide menu toggle button if menu is empty and return early.
	if ( 'undefined' === typeof menu ) {
		button.style.display = 'none';
		return;
	}

	menu.setAttribute( 'aria-expanded', 'false' );

	if ( -1 === menu.className.indexOf( 'nav-menu' ) ) {
		menu.className += ' nav-menu';
	}

	button.addEventListener(
		'click',
		function () {
			if ( -1 !== container.className.indexOf( 'toggled' ) ) {
				container.className = container.className.replace( ' toggled', '' );
				button.setAttribute( 'aria-expanded', 'false' );
				menu.setAttribute( 'aria-expanded', 'false' );
			} else {
				container.className += ' toggled';
				button.setAttribute( 'aria-expanded', 'true' );
				menu.setAttribute( 'aria-expanded', 'true' );
			}
		},
		false
	);

	// Close the menu when the Escape key is pressed.
	document.addEventListener(
		'keyup',
		function ( event ) {
			if ( 27 === event.keyCode && -1 !== container.className.indexOf( 'toggled' ) ) {
				container.className = container.className.replace( ' toggled', '' );
				button.setAttribute( 'aria-expanded', 'false' );
				menu.setAttribute( 'aria-expanded', 'false' );
				button.focus();
			}
		},
		false
	);
} )();