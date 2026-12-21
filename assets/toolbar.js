/* 4WP Social front-end toolbar (administrators only): loads its sections on the first open. */
( function () {
	'use strict';

	var cfg = window.forwpSocialToolbar;
	if ( ! cfg || ! window.wp || ! window.wp.apiFetch ) {
		return;
	}
	var KEY = 'forwpSocialToolbarOpen';
	var loaded = false;

	function el( tag, name, text ) {
		var node = document.createElement( tag );
		if ( name ) {
			node.className = 'forwp-social-tb__' + name;
		}
		if ( undefined !== text ) {
			node.textContent = text;
		}
		return node;
	}

	function link( url, text, name ) {
		var a = el( 'a', name, text );
		a.href = url;
		return a;
	}

	var root = el( 'aside' );
	root.className = 'forwp-social-tb';
	root.setAttribute( 'aria-label', cfg.i18n.open );
	var panel = el( 'div', 'panel' );
	panel.id = 'forwp-social-tb-panel';
	panel.hidden = true;
	var toggle = el( 'button', 'toggle', cfg.i18n.open );
	toggle.type = 'button';
	toggle.setAttribute( 'aria-controls', panel.id );
	root.appendChild( panel );
	root.appendChild( toggle );
	document.body.appendChild( root );

	function section( data ) {
		var box = el( 'section', 'section' );
		box.appendChild( el( 'h3', 'title', data.title ) );
		if ( data.stats ) {
			var stats = el( 'div', 'stats' );
			data.stats.forEach( function ( item ) {
				var cell = el( 'div', 'stat' );
				cell.appendChild( el( 'span', 'label', item.label ) );
				cell.appendChild( el( 'strong', 'number', item.value ) );
				if ( null !== item.delta && undefined !== item.delta ) {
					cell.appendChild( el( 'em', item.delta >= 0 ? 'up' : 'down', ( item.delta >= 0 ? '▲ ' : '▼ ' ) + Math.abs( item.delta ) + '%' ) );
				}
				stats.appendChild( cell );
			} );
			box.appendChild( stats );
		}
		if ( data.rows ) {
			var list = el( 'ul', 'list' );
			data.rows.forEach( function ( item ) {
				var row = el( 'li', 'row' );
				if ( item.icon ) {
					var icon = el( 'span', 'icon' );
					icon.innerHTML = item.icon; // Built by Platform_Icons on the server.
					row.appendChild( icon );
				}
				row.appendChild( item.url ? link( item.url, item.label, 'name' ) : el( 'span', 'name', item.label ) );
				if ( item.url && item.external ) {
					var go = link( item.url, '↗', 'go' );
					go.target = '_blank';
					go.rel = 'noopener';
					go.title = item.label;
					go.setAttribute( 'aria-label', item.label );
					row.appendChild( go );
				}
				if ( item.value ) {
					row.appendChild( el( 'span', 'value', item.value ) );
				}
				if ( item.state ) {
					var state = el( 'span', 'state', item.state );
					state.setAttribute( 'data-status', item.status || '' );
					row.appendChild( state );
				}
				list.appendChild( row );
			} );
			box.appendChild( list );
		}
		if ( data.note ) {
			box.appendChild( el( 'p', 'note', data.note ) );
		}
		return box;
	}

	function load() {
		loaded = true;
		panel.textContent = '';
		panel.appendChild( el( 'p', 'note', cfg.i18n.loading ) );
		var c = cfg.context;
		window.wp
			.apiFetch( { path: '/forwp-social/v1/toolbar?view=' + encodeURIComponent( c.view ) + '&id=' + encodeURIComponent( c.id ) + '&type=' + encodeURIComponent( c.type ) } )
			.then( function ( data ) {
				panel.textContent = '';
				var head = el( 'header', 'head' );
				head.appendChild( el( 'strong', 'heading', data.title ) );
				data.links.forEach( function ( item ) {
					head.appendChild( link( item.url, item.label, 'link' ) );
				} );
				panel.appendChild( head );
				data.sections.forEach( function ( item ) {
					panel.appendChild( section( item ) );
				} );
			} )
			.catch( function ( err ) {
				loaded = false;
				panel.textContent = '';
				panel.appendChild( el( 'p', 'note', ( err && err.message ) || cfg.i18n.error ) );
			} );
	}

	function set( open ) {
		panel.hidden = ! open;
		toggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		toggle.textContent = open ? cfg.i18n.close : cfg.i18n.open;
		try {
			window.localStorage.setItem( KEY, open ? '1' : '' );
		} catch ( e ) {} // Private mode: the state is just not remembered.
		if ( open && ! loaded ) {
			load();
		}
	}

	toggle.addEventListener( 'click', function () {
		set( panel.hidden );
	} );
	root.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' === e.key && ! panel.hidden ) {
			set( false );
			toggle.focus();
		}
	} );

	var remembered = '';
	try {
		remembered = window.localStorage.getItem( KEY );
	} catch ( e ) {
		remembered = '';
	}
	set( '1' === remembered );
} )();
