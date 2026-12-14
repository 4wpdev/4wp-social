/* 4WP Social analytics panel: fetch button, chart tooltip, top items of a day, table sort. */
( function () {
	'use strict';

	var cfg = window.forwpSocialAnalytics || { i18n: {} };
	var t = function ( key, fallback ) {
		return ( cfg.i18n && cfg.i18n[ key ] ) || fallback;
	};

	// "Fetch data" takes a few seconds: show it and block a second click.
	document.querySelectorAll( '.forwp-social-an-fetch' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function () {
			var button = form.querySelector( 'button' );
			button.disabled = true;
			button.textContent = t( 'fetch', 'Fetching…' );
		} );
	} );

	document.querySelectorAll( '.forwp-social-ga' ).forEach( gaPanel );

	document.querySelectorAll( '.forwp-social-an-panel' ).forEach( function ( panel ) {
		var source = panel.getAttribute( 'data-source' );
		var wrap = panel.querySelector( '.forwp-social-an__chart-wrap' );
		var tip = panel.querySelector( '.forwp-social-an__tip' );
		var top = panel.querySelector( '.forwp-social-an__top' );

		if ( wrap && tip ) {
			wrap.addEventListener( 'mousemove', function ( e ) {
				var hit = e.target.closest( '.forwp-social-an__hit' );
				if ( ! hit ) {
					tip.hidden = true;
					return;
				}
				tip.textContent = hit.getAttribute( 'data-tip' );
				tip.hidden = false;
				var box = wrap.getBoundingClientRect();
				var x = e.clientX - box.left + 12;
				if ( x + tip.offsetWidth > box.width ) {
					x = e.clientX - box.left - tip.offsetWidth - 12;
				}
				tip.style.left = Math.max( 0, x ) + 'px';
				tip.style.top = Math.max( 0, e.clientY - box.top - tip.offsetHeight - 8 ) + 'px';
				panel.querySelectorAll( '.forwp-social-an__bar.is-hover' ).forEach( function ( bar ) {
					bar.classList.remove( 'is-hover' );
				} );
				var bar = panel.querySelector( '.forwp-social-an__bar[data-day="' + hit.getAttribute( 'data-day' ) + '"]' );
				if ( bar ) {
					bar.classList.add( 'is-hover' );
				}
			} );
			wrap.addEventListener( 'mouseleave', function () {
				tip.hidden = true;
				panel.querySelectorAll( '.forwp-social-an__bar.is-hover' ).forEach( function ( bar ) {
					bar.classList.remove( 'is-hover' );
				} );
			} );

			// Click a day: its top 5 items.
			wrap.addEventListener( 'click', function ( e ) {
				var hit = e.target.closest( '.forwp-social-an__hit' );
				if ( ! hit || ! top || ! window.wp || ! window.wp.apiFetch ) {
					return;
				}
				var day = hit.getAttribute( 'data-day' );
				panel.querySelectorAll( '.forwp-social-an__bar.is-active' ).forEach( function ( bar ) {
					bar.classList.remove( 'is-active' );
				} );
				var bar = panel.querySelector( '.forwp-social-an__bar[data-day="' + day + '"]' );
				if ( bar ) {
					bar.classList.add( 'is-active' );
				}
				top.hidden = false;
				top.textContent = '';
				renderDay( top, hit );
				var list = document.createElement( 'div' );
				list.className = 'forwp-social-an__top-list';
				list.textContent = t( 'loading', 'Loading…' );
				top.appendChild( list );
				window.wp
					.apiFetch( {
						path: '/forwp-social/v1/analytics/items?source=' + encodeURIComponent( source ) + '&start=' + day + '&end=' + day + '&limit=5',
					} )
					.then( function ( res ) {
						renderTop( list, day, ( res && res.items ) || [] );
					} )
					.catch( function ( err ) {
						list.textContent = ( err && err.message ) || t( 'error', 'Request failed.' );
					} );
			} );
		}

		var table = panel.querySelector( 'table[data-sortable]' );
		if ( table ) {
			sortable( table );
		}
	} );

	// Stats of the chosen day, as tiles.
	function renderDay( box, hit ) {
		var stats = [];
		try {
			stats = JSON.parse( hit.getAttribute( 'data-stats' ) || '[]' );
		} catch ( e ) {
			stats = [];
		}
		var title = document.createElement( 'h4' );
		title.textContent = hit.getAttribute( 'data-date' ) || hit.getAttribute( 'data-day' );
		box.appendChild( title );
		var tiles = document.createElement( 'div' );
		tiles.className = 'forwp-social-an__tiles forwp-social-an__tiles--day';
		stats.forEach( function ( pair ) {
			var tile = document.createElement( 'div' );
			tile.className = 'forwp-social-an__tile';
			var value = document.createElement( 'strong' );
			value.textContent = pair[ 1 ];
			var label = document.createElement( 'span' );
			label.textContent = pair[ 0 ];
			tile.appendChild( value );
			tile.appendChild( label );
			tiles.appendChild( tile );
		} );
		box.appendChild( tiles );
	}

	function renderTop( box, day, items, heading ) {
		box.textContent = '';
		var title = document.createElement( 'h4' );
		title.textContent = ( heading || t( 'top', 'Top 5' ) ) + ' · ' + day;
		box.appendChild( title );
		if ( ! items.length ) {
			var none = document.createElement( 'p' );
			none.className = 'forwp-social-muted';
			none.textContent = t( 'empty', 'No views this day.' );
			box.appendChild( none );
			return;
		}
		var max = Math.max.apply(
			null,
			items.map( function ( item ) {
				return Number( item.views ) || 0;
			} ).concat( [ 1 ] )
		);
		var list = document.createElement( 'ol' );
		items.forEach( function ( item ) {
			var li = document.createElement( 'li' );
			var a = document.createElement( 'a' );
			a.href = item.url || '#';
			a.target = '_blank';
			a.rel = 'noopener noreferrer';
			a.textContent = item.title || item.id;
			var meter = document.createElement( 'span' );
			meter.className = 'forwp-social-an__meter';
			meter.style.width = Math.round( ( 100 * ( Number( item.views ) || 0 ) ) / max ) + '%';
			var num = document.createElement( 'strong' );
			num.textContent = ( Number( item.views ) || 0 ).toLocaleString();
			li.appendChild( a );
			li.appendChild( meter );
			li.appendChild( num );
			list.appendChild( li );
		} );
		box.appendChild( list );
	}

	function sortable( table, after ) {
		var heads = table.querySelectorAll( 'thead th[data-sort]' );
		var body = table.querySelector( 'tbody.forwp-social-an__rows' );
		heads.forEach( function ( th, index ) {
			var button = th.querySelector( 'button' );
			if ( ! button || ! body ) {
				return;
			}
			button.addEventListener( 'click', function () {
				var desc = 'descending' !== th.getAttribute( 'aria-sort' );
				var numeric = 'num' === th.getAttribute( 'data-sort' );
				// Text columns start ascending.
				if ( ! numeric && ! th.hasAttribute( 'aria-sort' ) ) {
					desc = false;
				}
				heads.forEach( function ( other ) {
					other.removeAttribute( 'aria-sort' );
					other.classList.remove( 'is-sorted' );
				} );
				th.setAttribute( 'aria-sort', desc ? 'descending' : 'ascending' );
				th.classList.add( 'is-sorted' );

				var rows = Array.prototype.slice.call( body.rows );
				rows.sort( function ( a, b ) {
					var va = a.cells[ index ].getAttribute( 'data-v' ) || '';
					var vb = b.cells[ index ].getAttribute( 'data-v' ) || '';
					var cmp = numeric ? ( parseFloat( va ) || 0 ) - ( parseFloat( vb ) || 0 ) : va.localeCompare( vb );
					return desc ? -cmp : cmp;
				} );
				rows.forEach( function ( row ) {
					body.appendChild( row );
				} );
				if ( after ) {
					after();
				}
			} );
		} );
	}

	// Google Analytics and YouTube: metric cards switch the chart, the page list is searchable.
	function gaPanel( panel ) {
		var data = JSON.parse( panel.querySelector( '.forwp-social-ga__data' ).textContent );
		var box = panel.querySelector( '.forwp-social-ga__chart' );
		var tip = panel.querySelector( '.forwp-social-an__tip' );
		var top = panel.querySelector( '.forwp-social-an__top' );
		var cards = panel.querySelectorAll( '.forwp-social-ga__card' );
		var locale = document.documentElement.lang || undefined;
		var metric = panel.querySelector( '.forwp-social-ga__card[aria-pressed="true"]' ).getAttribute( 'data-metric' );
		var active = -1;
		var geo = null;

		function date( day, withYear ) {
			var opts = { day: 'numeric', month: 'short', timeZone: 'UTC' };
			if ( withYear ) {
				opts.year = 'numeric';
			}
			return new Date( day + 'T00:00:00Z' ).toLocaleDateString( locale, opts );
		}

		function format( value ) {
			if ( null === value || undefined === value ) {
				return '—';
			}
			var type = data.metrics[ metric ].format;
			if ( 'time' === type ) {
				var sec = Math.round( value );
				return Math.floor( sec / 60 ) + ':' + ( '0' + ( sec % 60 ) ).slice( -2 );
			}
			return Number( value ).toLocaleString( locale, { maximumFractionDigits: 1 } ) + ( 'percent' === type ? '%' : '' );
		}

		function node( name, attrs, text ) {
			var el = document.createElementNS( 'http://www.w3.org/2000/svg', name );
			Object.keys( attrs ).forEach( function ( key ) {
				el.setAttribute( key, attrs[ key ] );
			} );
			if ( undefined !== text ) {
				el.textContent = text;
			}
			return el;
		}

		// Axis step: 1, 2 or 5 × 10ⁿ; whole minutes or parts of them for time.
		function niceStep( max ) {
			var raw = max / 4;
			if ( 'time' === data.metrics[ metric ].format ) {
				var steps = [ 5, 10, 15, 30, 60, 120, 300, 600, 1200, 1800, 3600 ];
				for ( var i = 0; i < steps.length; i++ ) {
					if ( steps[ i ] >= raw ) {
						return steps[ i ];
					}
				}
				return 3600 * Math.ceil( raw / 3600 );
			}
			var pow = Math.pow( 10, Math.floor( Math.log( raw ) / Math.LN10 ) );
			var unit = raw / pow;
			return Math.max( 1, ( unit <= 1 ? 1 : unit <= 2 ? 2 : unit <= 5 ? 5 : 10 ) * pow );
		}

		function path( values ) {
			var out = '';
			var pen = false;
			values.forEach( function ( value, i ) {
				if ( null === value ) {
					pen = false;
					return;
				}
				out += ( pen ? 'L' : 'M' ) + geo.x( i ).toFixed( 1 ) + ' ' + geo.y( value ).toFixed( 1 );
				pen = true;
			} );
			return out;
		}

		function draw() {
			var set = data.metrics[ metric ];
			var count = data.days.length;
			var width = box.clientWidth;
			var height = 260;
			var pad = { top: 12, right: 12, bottom: 26, left: 48 };
			if ( ! width ) {
				return;
			}
			var max = Math.max.apply( null, set.cur.concat( set.prev, [ 1 ] ).map( Number ) );
			var step = niceStep( max );
			var ceil = step * Math.ceil( max / step );
			// Lost subscribers go below zero.
			var low = Math.min.apply( null, set.cur.concat( set.prev, [ 0 ] ).map( Number ) );
			var floor = low < 0 ? step * Math.floor( low / step ) : 0;
			geo = {
				left: pad.left,
				inner: width - pad.left - pad.right,
				x: function ( i ) {
					return pad.left + ( count > 1 ? ( i * ( width - pad.left - pad.right ) ) / ( count - 1 ) : ( width - pad.left - pad.right ) / 2 );
				},
				y: function ( value ) {
					return height - pad.bottom - ( ( value - floor ) / ( ceil - floor ) ) * ( height - pad.top - pad.bottom );
				},
			};

			var svg = node( 'svg', { width: width, height: height, role: 'img', 'aria-label': set.label } );
			for ( var v = floor; v <= ceil + step / 2; v += step ) {
				svg.appendChild( node( 'line', { class: 'forwp-social-ga__grid', x1: pad.left, x2: width - pad.right, y1: geo.y( v ), y2: geo.y( v ) } ) );
				svg.appendChild( node( 'text', { class: 'forwp-social-ga__tick', x: pad.left - 8, y: geo.y( v ) + 4, 'text-anchor': 'end' }, format( v ) ) );
			}
			var labels = Math.max( 2, Math.min( count, Math.floor( geo.inner / 90 ) ) );
			for ( var n = 0; n < labels && count > 0; n++ ) {
				var i = count > 1 ? Math.round( ( n * ( count - 1 ) ) / ( labels - 1 ) ) : 0;
				svg.appendChild( node( 'text', { class: 'forwp-social-ga__tick', x: geo.x( i ), y: height - 6, 'text-anchor': 0 === n ? 'start' : n === labels - 1 ? 'end' : 'middle' }, date( data.days[ i ], count > 180 ) ) );
				if ( 1 === count ) {
					break;
				}
			}
			svg.appendChild( node( 'path', { class: 'forwp-social-ga__prev', d: path( set.prev ) } ) );
			svg.appendChild( node( 'path', { class: 'forwp-social-ga__line', d: path( set.cur ) } ) );
			svg.appendChild( node( 'line', { class: 'forwp-social-ga__cross', y1: pad.top, y2: height - pad.bottom, visibility: 'hidden' } ) );
			svg.appendChild( node( 'circle', { class: 'forwp-social-ga__dot', r: 5, visibility: 'hidden' } ) );
			box.textContent = '';
			box.appendChild( svg );
			point( -1 );
		}

		function point( i ) {
			var cross = box.querySelector( '.forwp-social-ga__cross' );
			var dot = box.querySelector( '.forwp-social-ga__dot' );
			active = i;
			tip.hidden = i < 0;
			cross.setAttribute( 'visibility', i < 0 ? 'hidden' : 'visible' );
			dot.setAttribute( 'visibility', 'hidden' );
			if ( i < 0 ) {
				return;
			}
			var set = data.metrics[ metric ];
			var x = geo.x( i );
			cross.setAttribute( 'x1', x );
			cross.setAttribute( 'x2', x );
			if ( null !== set.cur[ i ] ) {
				dot.setAttribute( 'cx', x );
				dot.setAttribute( 'cy', geo.y( set.cur[ i ] ) );
				dot.setAttribute( 'visibility', 'visible' );
			}
			tip.textContent = set.label + '\n' + date( data.days[ i ], true ) + ': ' + format( set.cur[ i ] ) + '\n' + date( data.prevDays[ i ], true ) + ': ' + format( set.prev[ i ] );
			tip.style.top = '8px';
			tip.style.left = ( x + 14 + tip.offsetWidth > box.clientWidth ? x - 14 - tip.offsetWidth : x + 14 ) + 'px';
		}

		function openDay( i ) {
			if ( i < 0 || ! window.wp || ! window.wp.apiFetch ) {
				return;
			}
			var day = data.days[ i ];
			var label = date( day, true );
			top.hidden = false;
			top.textContent = t( 'loading', 'Loading…' );
			top.setAttribute( 'data-day', day );
			window.wp
				.apiFetch( { path: '/forwp-social/v1/analytics/items?source=' + encodeURIComponent( data.source ) + '&start=' + day + '&end=' + day + '&limit=5' } )
				.then( function ( res ) {
					if ( day === top.getAttribute( 'data-day' ) ) {
						renderTop( top, label, ( res && res.items ) || [], data.top );
					}
				} )
				.catch( function ( err ) {
					if ( day === top.getAttribute( 'data-day' ) ) {
						top.textContent = ( err && err.message ) || t( 'error', 'Request failed.' );
					}
				} );
		}

		box.addEventListener( 'mousemove', function ( e ) {
			var count = data.days.length;
			var pos = ( e.clientX - box.getBoundingClientRect().left - geo.left ) / geo.inner;
			point( Math.max( 0, Math.min( count - 1, Math.round( pos * ( count - 1 ) ) ) ) );
		} );
		box.addEventListener( 'mouseleave', function () {
			point( -1 );
		} );
		box.addEventListener( 'blur', function () {
			point( -1 );
		} );
		box.addEventListener( 'click', function () {
			openDay( active );
		} );
		box.addEventListener( 'keydown', function ( e ) {
			var last = data.days.length - 1;
			if ( 'ArrowRight' === e.key ) {
				point( Math.min( last, active + 1 ) );
			} else if ( 'ArrowLeft' === e.key ) {
				point( active < 0 ? last : Math.max( 0, active - 1 ) );
			} else if ( 'Enter' === e.key ) {
				openDay( active );
			} else {
				return;
			}
			e.preventDefault();
		} );
		cards.forEach( function ( card ) {
			card.addEventListener( 'click', function () {
				cards.forEach( function ( other ) {
					other.setAttribute( 'aria-pressed', other === card ? 'true' : 'false' );
				} );
				metric = card.getAttribute( 'data-metric' );
				draw();
			} );
		} );
		window.addEventListener( 'resize', draw );
		draw();

		// Pages: top 10, the rest on demand; search looks through all.
		var table = panel.querySelector( 'table[data-sortable]' );
		if ( ! table ) {
			return;
		}
		var search = panel.querySelector( '.forwp-social-ga__search' );
		var more = panel.querySelector( '.forwp-social-ga__more' );
		var limit = 10;
		var body = table.querySelector( '.forwp-social-an__rows' );
		function closeDetails() {
			body.querySelectorAll( '.forwp-social-ga__detail' ).forEach( function ( row ) {
				row.remove();
			} );
			body.querySelectorAll( '.forwp-social-ga__who' ).forEach( function ( button ) {
				button.setAttribute( 'aria-expanded', 'false' );
			} );
		}
		function filter() {
			var query = search.value.trim().toLowerCase();
			var found = 0;
			closeDetails();
			Array.prototype.forEach.call( body.rows, function ( row ) {
				var match = ! query || -1 !== row.cells[ 0 ].getAttribute( 'data-v' ).indexOf( query );
				row.hidden = ! match || found >= limit;
				found += match ? 1 : 0;
			} );
			more.hidden = found <= limit;
			more.textContent = t( 'more', 'Show 10 more' ) + ' (' + Math.min( limit, found ) + ' / ' + found + ')';
		}
		search.addEventListener( 'input', function () {
			limit = 10;
			filter();
		} );
		more.addEventListener( 'click', function () {
			limit += 10;
			filter();
		} );
		// Opened rows go before the sort, so it moves pages only.
		table.querySelector( 'thead' ).addEventListener( 'click', closeDetails, true );
		sortable( table, filter );

		// "Sources" of a page: who opens it, loaded on demand.
		body.addEventListener( 'click', function ( e ) {
			var button = e.target.closest( '.forwp-social-ga__who' );
			if ( ! button ) {
				return;
			}
			var row = button.closest( 'tr' );
			var open = 'true' === button.getAttribute( 'aria-expanded' );
			closeDetails();
			if ( open ) {
				return;
			}
			button.setAttribute( 'aria-expanded', 'true' );
			var detail = document.createElement( 'tr' );
			detail.className = 'forwp-social-ga__detail';
			var cell = document.createElement( 'td' );
			cell.colSpan = row.cells.length;
			cell.textContent = t( 'loading', 'Loading…' );
			detail.appendChild( cell );
			row.after( detail );
			window.wp
				.apiFetch( { path: '/forwp-social/v1/analytics/details?source=' + encodeURIComponent( data.source ) + '&item=' + encodeURIComponent( button.getAttribute( 'data-item' ) ) + '&start=' + data.days[ 0 ] + '&end=' + data.days[ data.days.length - 1 ] } )
				.then( function ( parts ) {
					renderVisitors( cell, parts );
				} )
				.catch( function ( err ) {
					cell.textContent = ( err && err.message ) || t( 'error', 'Request failed.' );
				} );
		} );
		filter();
	}

	function renderVisitors( cell, parts ) {
		cell.textContent = '';
		var grid = document.createElement( 'div' );
		grid.className = 'forwp-social-ga__who-grid';
		parts.forEach( function ( part ) {
			if ( ! part.rows.length ) {
				return;
			}
			var table = document.createElement( 'table' );
			var head = table.createTHead().insertRow();
			[ part.title, t( 'views', 'Views' ), t( 'time', 'Avg time' ) ].forEach( function ( text ) {
				var th = document.createElement( 'th' );
				th.scope = 'col';
				th.textContent = text;
				head.appendChild( th );
			} );
			var body = table.createTBody();
			part.rows.forEach( function ( item ) {
				var row = body.insertRow();
				var sec = Math.round( item.avgEngagement );
				[ item.name, Number( item.views ).toLocaleString(), Math.floor( sec / 60 ) + ':' + ( '0' + ( sec % 60 ) ).slice( -2 ) ].forEach( function ( text ) {
					row.insertCell().textContent = text;
				} );
			} );
			grid.appendChild( table );
		} );
		cell.appendChild( grid );
	}
} )();
