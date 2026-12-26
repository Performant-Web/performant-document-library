/* Performant Document Library: the library's results without a page load (SPEC F4). Each container is independent. */
( function () {
	var KEYS = [ 'dl_s', 'dl_cat', 'dl_type', 'dl_sort', 'dl_page', 'dl_per' ];

	function init( box ) {
		var form = box.querySelector( 'form' );
		var region = box.querySelector( '.perfdocs-results' );
		if ( ! form || ! region || ! box.dataset.rest ) {
			return;
		}
		var settings = JSON.parse( box.dataset.settings || '{}' );

		function values( link ) {
			var out = {};
			var source = link ? new URL( link.href, location.href ).searchParams : new FormData( form );
			KEYS.forEach( function ( key ) {
				var value = source.get( key );
				if ( value ) {
					out[ key ] = String( value );
				}
			} );
			return out;
		}

		function local( dl ) {
			var url = new URL( location.href );
			KEYS.forEach( function ( key ) {
				url.searchParams.delete( key );
			} );
			Object.keys( dl ).forEach( function ( key ) {
				url.searchParams.set( key, dl[ key ] );
			} );
			return url;
		}

		function fallback( dl, link ) {
			if ( link ) {
				location.assign( local( dl ).href );
			} else {
				HTMLFormElement.prototype.submit.call( form );
			}
		}

		function load( dl, link ) {
			var url = new URL( box.dataset.rest, location.href );
			Object.keys( settings ).forEach( function ( key ) {
				url.searchParams.set( key, settings[ key ] );
			} );
			[ [ 'dl_s', 's' ], [ 'dl_cat', 'cat' ], [ 'dl_type', 'type' ], [ 'dl_sort', 'sort' ], [ 'dl_page', 'page' ], [ 'dl_per', 'per' ] ].forEach( function ( pair ) {
				if ( dl[ pair[ 0 ] ] ) {
					url.searchParams.set( pair[ 1 ], dl[ pair[ 0 ] ] );
				}
			} );
			var headers = box.dataset.nonce ? { 'X-WP-Nonce': box.dataset.nonce } : {};
			region.setAttribute( 'aria-busy', 'true' );
			region.textContent = region.dataset.loading || '';
			fetch( url.href, { credentials: 'same-origin', headers: headers } )
				.then( function ( response ) {
					if ( response.status !== 200 ) {
						throw new Error( 'status' );
					}
					return response.json();
				} )
				.then( function ( data ) {
					if ( typeof data.html !== 'string' ) {
						throw new Error( 'shape' );
					}
					region.innerHTML = data.html;
					region.removeAttribute( 'aria-busy' );
					ticks();
					history.replaceState( null, '', local( dl ) );
				} )
				.catch( function () {
					fallback( dl, link );
				} );
		}

		var zip = box.querySelector( '.perfdocs-zip' );

		// The zip form (F11): the button waits for a tick, and ten ticks is the most.
		function ticks() {
			if ( ! zip ) {
				return;
			}
			var note = zip.querySelector( '.perfdocs-zip__note' );
			var boxes = box.querySelectorAll( 'input[name="perfdocs_zip[]"]' );
			var count = Array.prototype.filter.call( boxes, function ( b ) {
				return b.checked;
			} ).length;
			Array.prototype.forEach.call( boxes, function ( b ) {
				b.disabled = count >= 10 && ! b.checked;
			} );
			zip.querySelector( 'button' ).disabled = count < 1;
			note.textContent = count >= 10 ? note.dataset.max : '';
		}

		box.addEventListener( 'change', function ( event ) {
			if ( event.target.name === 'perfdocs_zip[]' ) {
				ticks();
			}
		} );
		ticks();

		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			load( values( null ), null );
		} );
		form.addEventListener( 'change', function ( event ) {
			if ( event.target.tagName === 'SELECT' ) {
				load( values( null ), null );
			}
		} );
		region.addEventListener( 'click', function ( event ) {
			var link = event.target.closest ? event.target.closest( 'a' ) : null;
			if ( ! link || ( link.closest( 'table, .perfdocs-cards' ) && ! link.closest( '.perfdocs-folder' ) ) || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ) {
				return;
			}
			event.preventDefault();
			var dl = values( link );
			if ( link.closest( '.perfdocs-folder, .perfdocs-path' ) ) {
				// A folder or the path: the form keeps the folder you are in.
				if ( form.elements.dl_cat ) {
					form.elements.dl_cat.value = dl.dl_cat || '';
				}
			} else if ( ! link.closest( '.perfdocs-pages' ) ) {
				// "Clear": empty the form too.
				form.reset();
				Array.prototype.forEach.call( form.elements, function ( field ) {
					if ( field.name === 'dl_s' || field.name === 'dl_cat' || field.name === 'dl_type' ) {
						field.value = '';
					}
				} );
			}
			load( dl, link );
		} );
	}

	Array.prototype.forEach.call( document.querySelectorAll( '[data-perfdocs-library]' ), init );
}() );
