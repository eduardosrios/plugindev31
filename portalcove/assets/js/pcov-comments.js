( function () {
	'use strict';
	var pcovStates = new window.WeakMap();

	function pcovState( root ) {
		var state = pcovStates.get( root );
		var transport;
		if ( state ) {
			return state;
		}
		try {
			transport = JSON.parse( root.getAttribute( 'data-pcov-comments' ) );
			[ 'list', 'editor', 'ticket', 'actions' ].forEach( function ( key ) {
				var url = new URL( transport[ key ], window.location.href );
				if ( url.origin !== window.location.origin ) {
					throw new Error( 'Invalid comment transport.' );
				}
				transport[ key ] = url.href;
			} );
			state = { transport: transport, busy: false, generation: 0, controller: null, original: null };
			pcovStates.set( root, state );
			return state;
		} catch ( error ) {
			return null;
		}
	}
	function pcovSay( root, message ) {
		var feedback = root.querySelector( '[data-pcov-comment-feedback]' );
		if ( feedback ) {
			feedback.textContent = message;
		}
	}
	function pcovRequest( url, state, body, signal ) {
		var options = {
			method: body ? 'POST' : 'GET',
			credentials: 'same-origin',
			cache: 'no-store',
			headers: { 'X-WP-Nonce': state.transport.nonce, Accept: 'application/json' },
			signal: signal
		};
		if ( body ) {
			options.headers[ 'Content-Type' ] = 'application/json';
			options.body = JSON.stringify( body );
		}
		return fetch( url, options ).then( function ( response ) {
			return response.json().then( function ( value ) {
				var error;
				if ( ! response.ok ) {
					error = new Error( value.message || state.transport.strings.failed );
					error.data = value.data || {};
					error.code = value.code || '';
					throw error;
				}
				return value;
			} );
		} );
	}
	function pcovQuery( root, page ) {
		var form = root.querySelector( '[data-pcov-comment-filters]' );
		var values = new FormData( form );
		var query = {
			post_type: values.get( 'post_type' ),
			status: values.get( 'status' ),
			search: values.get( 'search' ),
			per_page: values.get( 'per_page' ),
			page: String( page || 1 ),
			instance_id: root.id
		};
		return query;
	}
	function pcovGet( root, kind, query, after ) {
		var state = pcovState( root );
		var generation;
		var url;
		if ( ! state || state.busy ) {
			return window.Promise.resolve();
		}
		if ( state.controller ) {
			state.controller.abort();
		}
		state.controller = new window.AbortController();
		generation = ++state.generation;
		url = new URL( state.transport[ kind ] );
		Object.keys( query ).forEach( function ( key ) {
			url.searchParams.set( key, query[ key ] );
		} );
		pcovSay( root, state.transport.strings.loading );
		return pcovRequest( url.href, state, null, state.controller.signal ).then( function ( value ) {
			var parsed;
			var replacement;
			var form;
			if ( generation !== state.generation || ! root.isConnected ) {
				return;
			}
			if ( typeof value.html !== 'string' ) {
				throw new Error( state.transport.strings.failed );
			}
			parsed = new DOMParser().parseFromString( value.html, 'text/html' );
			if ( kind === 'list' ) {
				replacement = parsed.querySelector( '[data-pcov-comments]' );
				if ( ! replacement || replacement.id !== root.id ) {
					throw new Error( state.transport.strings.failed );
				}
				root.replaceWith( replacement );
				pcovSay( replacement, after || state.transport.strings.loaded );
				replacement.querySelector( '[data-pcov-comment-feedback]' ).focus();
			} else {
				form = parsed.querySelector( '[data-pcov-comment-edit]' );
				if ( ! form ) {
					throw new Error( state.transport.strings.failed );
				}
				root.querySelector( '[data-pcov-comment-editor]' ).replaceChildren( form );
				state.original = {};
				new FormData( form ).forEach( function ( value, key ) {
					state.original[ key ] = value;
				} );
				form.querySelector( 'input' ).focus();
				pcovSay( root, '' );
			}
		} ).catch( function ( error ) {
			if ( error.name !== 'AbortError' && generation === state.generation && root.isConnected ) {
				pcovSay( root, after ? after + ' ' + state.transport.strings.refresh_failed : ( error.message || state.transport.strings.failed ) );
			}
		} );
	}
	function pcovRef( row ) {
		return JSON.parse( row.getAttribute( 'data-pcov-comment-ref' ) );
	}

	function pcovSummary( state, data ) {
		var message = state.transport.strings.result
			.replace( '%1$d', String( data.changed ) )
			.replace( '%2$d', String( data.failed ) );
		var items = ( data.items || [] ).filter( function ( item ) {
			return [ 'failed', 'uncertain', 'not_attempted' ].indexOf( item.effect ) !== -1;
		} ).map( function ( item ) {
			return String( item.id ) + ': ' + state.transport.strings[ 'effect_' + item.effect ];
		} );
		if ( items.length ) {
			message += ' ' + items.join( '; ' ) + '.';
		}
		return message;
	}
	function pcovRun( root, command, label ) {
		var state = pcovState( root );
		var question;
		var controls;
		if ( ! state || state.busy ) {
			return;
		}
		if ( ! command.targets.length ) {
			pcovSay( root, state.transport.strings.empty );
			return;
		}
		question = state.transport.strings.confirm
			.replace( '%1$s', label )
			.replace( '%2$d', String( command.targets.length ) )
			.replace( '%3$s', command.targets.map( function ( ref ) { return ref.id; } ).join( ', ' ) );
		if ( command.action !== 'quick_edit' && ! window.confirm( question ) ) {
			return;
		}
		if ( state.controller ) {
			state.controller.abort();
			++state.generation;
		}
		state.busy = true;
		root.setAttribute( 'aria-busy', 'true' );
		controls = Array.from( root.querySelectorAll( 'button,input[type="checkbox"]' ) ).map( function ( control ) {
			var item = { control: control, disabled: control.disabled };
			control.disabled = true;
			return item;
		} );
		pcovSay( root, state.transport.strings.working );
		// Tickets preauthorize, but only the action endpoint performs a native effect.
		pcovRequest( state.transport.ticket, state, { command: command } ).then( function ( ticket ) {
			return pcovRequest( state.transport.actions, state, {
				command: command,
				operation_id: ticket.operation_id,
				operation_nonce: ticket.operation_nonce
			} );
		} ).then( function ( result ) {
			var message;
			state.busy = false;
			message = pcovSummary( state, result.data );
			return pcovGet( root, 'list', pcovQuery( root ), message );
		} ).catch( function ( error ) {
			var message = error.message || state.transport.strings.failed;
			if ( error.data && error.data.results ) {
				message += ' ' + pcovSummary( state, error.data.results );
			}
			pcovSay( root, message );
		} ).finally( function () {
			state.busy = false;
			root.removeAttribute( 'aria-busy' );
			controls.forEach( function ( item ) {
				item.control.disabled = item.disabled;
			} );
		} );
	}
	document.addEventListener( 'submit', function ( event ) {
		var form = event.target;
		var root = form.closest( '[data-pcov-comments]' );
		var state;
		var command;
		var patch;
		var select;
		if ( ! root ) {
			return;
		}
		state = pcovState( root );
		if ( ! state ) {
			return;
		}
		if ( form.matches( '[data-pcov-comment-filters]' ) ) {
			event.preventDefault();
			pcovGet( root, 'list', pcovQuery( root ) );
		} else if ( form.matches( '[data-pcov-comment-bulk]' ) ) {
			event.preventDefault();
			select = form.elements.action;
			command = {
				action: select.value, post_type: pcovQuery( root ).post_type, patch: {},
				targets: Array.from( form.querySelectorAll( 'input[name="selected"]:checked' ) ).map( function ( input ) {
					return pcovRef( input.closest( '[data-pcov-comment-row]' ) );
				} )
			};
			pcovRun( root, command, select.options[ select.selectedIndex ].text );
		} else if ( form.matches( '[data-pcov-comment-edit]' ) ) {
			event.preventDefault();
			patch = {};
			new FormData( form ).forEach( function ( value, key ) {
				if ( ! state.original || state.original[ key ] !== value ) {
					patch[ key ] = value;
				}
			} );
			if ( Object.keys( patch ).length ) {
				pcovRun( root, {
					action: 'quick_edit', post_type: form.getAttribute( 'data-pcov-comment-type' ),
					targets: [ pcovRef( form ) ], patch: patch
				}, form.querySelector( '[type="submit"]' ).textContent );
			}
		}
	} );
	document.addEventListener( 'change', function ( event ) {
		var input = event.target;
		var root = input.closest( '[data-pcov-comments]' );
		if ( root && input.matches( '[data-pcov-comment-select-all]' ) ) {
			root.querySelectorAll( 'input[name="selected"]:not(:disabled)' ).forEach( function ( checkbox ) {
				checkbox.checked = input.checked;
			} );
		}
	} );
	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( 'button' );
		var root = button && button.closest( '[data-pcov-comments]' );
		var row;
		var action;
		var state;
		if ( ! root ) {
			return;
		}
		state = pcovState( root );
		if ( ! state || state.busy ) {
			return;
		}
		if ( button.hasAttribute( 'data-pcov-comment-action' ) ) {
			row = button.closest( '[data-pcov-comment-row]' );
			action = button.getAttribute( 'data-pcov-comment-action' );
			if ( action === 'quick_edit' ) {
				pcovGet( root, 'editor', { comment_id: pcovRef( row ).id, instance_id: root.id } );
			} else {
				pcovRun( root, { action: action, post_type: pcovQuery( root ).post_type, targets: [ pcovRef( row ) ], patch: {} }, button.textContent );
			}
		} else if ( button.hasAttribute( 'data-pcov-comment-cancel' ) ) {
			root.querySelector( '[data-pcov-comment-editor]' ).replaceChildren();
			state.original = null;
		} else if ( button.hasAttribute( 'data-pcov-comment-page' ) ) {
			pcovGet( root, 'list', pcovQuery( root, Number( button.getAttribute( 'data-pcov-comment-page' ) ) ) );
		} else if ( button.hasAttribute( 'data-pcov-comment-refresh' ) ) {
			pcovGet( root, 'list', pcovQuery( root ) );
		}
	} );
}() );
