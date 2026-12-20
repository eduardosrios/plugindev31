( function () {
	'use strict';
	function pcovMount( root ) {
		var form = root.querySelector( '[data-pcov-inspect-form]' );
		var post = root.querySelector( '[data-pcov-post]' );
		var original = root.querySelector( '[data-pcov-original]' );
		var inspect = root.querySelector( '[data-pcov-inspect]' );
		var keep = root.querySelector( '[data-pcov-keep]' );
		var confirm = root.querySelector( '[data-pcov-confirm]' );
		var facts = root.querySelector( '[data-pcov-facts]' );
		var status = root.querySelector( '[data-pcov-status]' );
		var inspection = null;
		var busy = false;
		var endpoint;
		try {
			endpoint = new URL( root.getAttribute( 'data-pcov-endpoint' ), window.location.href );
			if ( endpoint.origin !== window.location.origin ) {
				throw new Error( 'Invalid reconciliation endpoint.' );
			}
		} catch ( error ) {
			status.textContent = root.getAttribute( 'data-pcov-failed' );
			return;
		}
		function pcovUrl( suffix ) {
			var url = new URL( endpoint.href );
			if ( url.searchParams.has( 'rest_route' ) ) {
				url.searchParams.set( 'rest_route', url.searchParams.get( 'rest_route' ).replace( /\/?$/, '/' ) + suffix );
			} else {
				url.pathname = url.pathname.replace( /\/?$/, '/' ) + suffix;
			}
			return url.href;
		}
		function pcovMessage( name ) {
			status.textContent = root.getAttribute( 'data-pcov-' + name ) || '';
		}
		function pcovReset() {
			inspection = null;
			confirm.checked = false;
			confirm.disabled = true;
			keep.disabled = true;
			facts.hidden = true;
			facts.textContent = '';
		}
		function pcovBusy( state ) {
			busy = state;
			inspect.disabled = state;
			post.disabled = state;
			original.disabled = state;
			confirm.disabled = state || ! inspection;
			keep.disabled = state || ! inspection || ! confirm.checked;
			root.setAttribute( 'aria-busy', state ? 'true' : 'false' );
		}
		function pcovText( tag, value, parent ) {
			var element = document.createElement( tag );
			element.textContent = value;
			parent.appendChild( element );
			return element;
		}
		function pcovShow( result ) {
			pcovText( 'h3', result.current.title, facts );
			pcovText( 'p', result.current.status + ' · ' + result.resource.type + ' #' + result.resource.id +
				' · revision ' + result.resource.revision + ' · form #' + result.form_id + '/' + result.form_revision, facts );
			pcovText( 'p', result.original.operation_id + ' · ' + result.original.state + ' · ' + result.original.actor, facts );
			[ [ 'content', result.current.content ], [ 'excerpt', result.current.excerpt ] ].forEach( function ( item ) {
				pcovText( 'h4', root.getAttribute( 'data-pcov-' + item[ 0 ] ), facts );
				var text = document.createElement( 'textarea' );
				text.readOnly = true;
				text.className = 'large-text';
				text.rows = 6;
				text.setAttribute( 'aria-label', root.getAttribute( 'data-pcov-' + item[ 0 ] ) );
				text.value = item[ 1 ];
				facts.appendChild( text );
			} );
			pcovText( 'h4', root.getAttribute( 'data-pcov-files' ), facts );
			if ( result.current.assets.length ) {
				var list = document.createElement( 'ul' );
				result.current.assets.forEach( function ( asset ) {
					pcovText( 'li', '#' + asset.id + '/' + asset.revision + ' · ' + asset.filename + ' · ' +
						asset.mime + ' · ' + asset.bytes + ' bytes · ' + asset.visibility + ' · ' + asset.state +
						' · ' + asset.field_id, list );
				} );
				facts.appendChild( list );
			} else {
				pcovText( 'p', root.getAttribute( 'data-pcov-empty' ), facts );
			}
			facts.hidden = false;
		}
		function pcovRequest( url, body ) {
			return window.fetch( url, {
				method: body ? 'POST' : 'GET', credentials: 'same-origin', cache: 'no-store',
				headers: { 'X-WP-Nonce': root.getAttribute( 'data-pcov-nonce' ), 'Content-Type': 'application/json' },
				body: body ? JSON.stringify( body ) : undefined
			} ).then( function ( response ) {
				return response.json().then( function ( result ) {
					if ( ! response.ok ) {
						var error = new Error( result.message || root.getAttribute( 'data-pcov-failed' ) );
						error.code = result.code;
						throw error;
					}
					return result;
				} );
			} );
		}
		function pcovFailure( error ) {
			pcovReset();
			pcovMessage( 'failed' );
			if ( error && error.message ) {
				status.textContent += ' ' + error.message;
			}
			if ( error && error.code ) {
				status.textContent += ' (' + error.code + ')';
			}
		}
		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			if ( busy || ! form.reportValidity() ) {
				return;
			}
			pcovReset();
			pcovBusy( true );
			pcovMessage( 'loading' );
			pcovRequest( pcovUrl( encodeURIComponent( post.value ) + '/' + encodeURIComponent( original.value ) ) ).then( function ( result ) {
				inspection = result.inspection;
				pcovShow( result );
				pcovMessage( 'ready' );
			} ).catch( pcovFailure ).then( function () {
				pcovBusy( false );
			} );
		} );
		[ post, original ].forEach( function ( input ) {
			input.addEventListener( 'input', function () {
				pcovReset();
				status.textContent = '';
			} );
		} );
		confirm.addEventListener( 'change', function () {
			keep.disabled = busy || ! inspection || ! confirm.checked;
		} );
		keep.addEventListener( 'click', function () {
			if ( busy || ! inspection || ! confirm.checked ) {
				return;
			}
			pcovBusy( true );
			pcovMessage( 'releasing' );
			pcovRequest( pcovUrl( inspection.post_id + '/keep-current' ), { decision: 'keep_current', inspection: inspection } ).then( function ( result ) {
				pcovReset();
				pcovMessage( 'complete' );
				status.textContent += ' ' + result.operation_id;
			} ).catch( pcovFailure ).then( function () {
				pcovBusy( false );
			} );
		} );
	}
	document.querySelectorAll( '[data-pcov-reconciliation]' ).forEach( pcovMount );
}() );
