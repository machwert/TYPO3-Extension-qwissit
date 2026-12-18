/**
 * Charts of the area "Results" (TYPO3 module "Qwissit" and WordPress "Qwissit · Results"; the same file in both,
 * the source is the one of the TYPO3 extension). A plain script without a library and without calls to a server:
 * the page carries the numbers as JSON in <script type="application/json" id="qw-stats"> (TYPO3) or as
 * window.qwissitStats (WordPress), this script draws SVG
 * into <div data-qw-stats>. No inline handlers and no innerHTML (content security policy of the TYPO3 backend).
 * - tiles with the numbers of the running section, lines "people and rounds", stacked columns "levels",
 *   bars "most played content", rings "shares in the period"
 * - a tooltip with the values under the mouse, on a tap and with the arrow keys
 * - drawn again when the width changes
 * - a <select data-qw-submit> sends its form on a change
 */
( function () {
	'use strict';
	var NS = 'http://www.w3.org/2000/svg';
	var serial = 0;

	function svg( name, attrs, text ) {
		var node = document.createElementNS( NS, name );
		Object.keys( attrs || {} ).forEach( function ( key ) {
			node.setAttribute( key, attrs[ key ] );
		} );
		if ( text !== undefined ) {
			node.textContent = text;
		}
		return node;
	}
	function el( name, cls, text ) {
		var node = document.createElement( name );
		if ( cls ) {
			node.className = cls;
		}
		if ( text !== undefined ) {
			node.textContent = text;
		}
		return node;
	}
	function add( parent ) {
		for ( var i = 1; i < arguments.length; i++ ) {
			if ( arguments[ i ] ) {
				parent.appendChild( arguments[ i ] );
			}
		}
		return parent;
	}
	/** Top of the axis: four steps of whole numbers. */
	function top( max ) {
		var need = Math.max( 1, max ) / 4;
		var e = Math.pow( 10, Math.floor( Math.log( need ) / Math.LN10 ) );
		var steps = [ 1, 2, 5, 10 ];
		for ( var i = 0; i < steps.length; i++ ) {
			if ( steps[ i ] * e >= need ) {
				return Math.max( 1, Math.round( steps[ i ] * e ) ) * 4;
			}
		}
		return Math.ceil( need ) * 4;
	}

	function charts( root, data ) {
		var t = data.texts;
		var whole, tenth;
		try {
			whole = new Intl.NumberFormat( data.lang );
			tenth = new Intl.NumberFormat( data.lang, { minimumFractionDigits: 1, maximumFractionDigits: 1 } );
		} catch ( e ) {
			whole = tenth = { format: String };
		}
		var num = function ( n ) {
			return whole.format( n );
		};
		var pct = function ( n ) {
			return t.percent.replace( '%d', num( n ) );
		};
		var draws = [];

		// ----- frame of a chart: SVG, tooltip, pointer and keys ---------------------------------------------------
		function chart( label ) {
			var box = el( 'div', 'qw-chart' );
			var pic = svg( 'svg', { 'aria-hidden': 'true', focusable: 'false' } );
			var tip = el( 'div', 'qw-tip' );
			tip.setAttribute( 'role', 'status' );
			box.setAttribute( 'tabindex', '0' );
			box.setAttribute( 'role', 'group' );
			box.setAttribute( 'aria-label', label );
			add( box, pic, tip );
			var c = { box: box, svg: pic, tip: tip, at: -1 };
			document.addEventListener( 'pointerdown', function ( event ) {
				if ( !box.contains( event.target ) ) {
					hide( c );
				}
			} );
			return c;
		}
		function hide( c ) {
			c.tip.style.display = 'none';
			c.at = -1;
			if ( c.mark ) {
				c.mark( -1 );
			}
		}
		function show( c, i, x, y, lines ) {
			var sections = c.list;
			var count = sections.length;
			var s = sections[ i ];
			c.at = i;
			c.tip.textContent = '';
			add( c.tip, el( 'b', '', s.title + ( i === count - 1 ? ' · ' + t.running : '' ) ) );
			lines.forEach( function ( line ) {
				var row = el( 'span', 'qw-tip-row' );
				if ( line[ 0 ] ) {
					add( row, el( 'i', 'qw-dot ' + line[ 0 ] ) );
				}
				add( row, document.createTextNode( line[ 1 ] ) );
				add( c.tip, row );
			} );
			c.tip.style.display = 'block';
			// the tooltip stays inside the chart
			var half = c.tip.offsetWidth / 2;
			var width = c.box.clientWidth;
			c.tip.style.left = Math.max( half, Math.min( width - half, x ) ) + 'px';
			c.tip.style.top = Math.max( c.tip.offsetHeight + 4, y ) + 'px';
			if ( c.mark ) {
				c.mark( i );
			}
		}
		/** index( x in px of the SVG ) → section; point( i ) → [ x, y, lines ] of its tooltip. */
		function listen( c, index, point ) {
			var sections = c.list;
			var count = sections.length;
			var to = function ( i ) {
				if ( i < 0 || i >= count ) {
					return;
				}
				var p = point( i );
				show( c, i, p[ 0 ], p[ 1 ], p[ 2 ] );
			};
			var move = function ( event ) {
				var r = c.svg.getBoundingClientRect();
				to( Math.max( 0, Math.min( count - 1, index( event.clientX - r.left ) ) ) );
			};
			c.svg.onpointermove = move;
			c.svg.onpointerdown = move;
			c.svg.onpointerleave = function ( event ) {
				// after a tap the values stay until the next tap elsewhere
				if ( event.pointerType !== 'touch' ) {
					hide( c );
				}
			};
			c.box.onkeydown = function ( event ) {
				if ( event.key === 'ArrowLeft' || event.key === 'ArrowRight' ) {
					event.preventDefault();
					to( c.at < 0 ? count - 1 : Math.max( 0, Math.min( count - 1, c.at + ( event.key === 'ArrowLeft' ? -1 : 1 ) ) ) );
				} else if ( event.key === 'Escape' ) {
					hide( c );
				}
			};
			c.box.onblur = function () {
				hide( c );
			};
		}
		/** Grid, numbers of the axis and the labels below; returns the measures. */
		function axes( c, max, centre ) {
			var sections = c.list;
			var count = sections.length;
			var W = Math.max( 240, c.box.clientWidth );
			var H = 260, B = 24, T = 8;
			var L = 14 + 7 * num( max ).length;
			var R = centre ? 0 : 10;
			c.svg.textContent = '';
			c.svg.setAttribute( 'height', H );
			c.svg.setAttribute( 'viewBox', '0 0 ' + W + ' ' + H );
			for ( var i = 0; i <= 4; i++ ) {
				var y = H - B - ( H - B - T ) * i / 4;
				add( c.svg, svg( 'line', { x1: L, x2: W, y1: y, y2: y, 'class': i ? 'qw-grid' : 'qw-base' } ),
					svg( 'text', { x: L - 6, y: y + 4, 'text-anchor': 'end' }, num( max * i / 4 ) ) );
			}
			var m = { W: W, H: H, L: L, B: B, T: T, R: R };
			m.step = centre ? ( W - L ) / count : ( W - L - R ) / Math.max( 1, count - 1 );
			m.x = function ( i ) {
				if ( centre ) {
					return L + ( i + 0.5 ) * m.step;
				}
				return count === 1 ? L + ( W - L - R ) / 2 : L + i * m.step;
			};
			m.y = function ( v ) {
				return H - B - ( H - B - T ) * v / max;
			};
			// as many labels as fit, counted from the running section
			// (the last label of the lines ends at the right edge, so its neighbour needs more room)
			var every = Math.max( 1, Math.ceil( ( centre ? 54 : 80 ) / Math.max( 1, m.step ) ) );
			sections.forEach( function ( s, k ) {
				if ( ( count - 1 - k ) % every === 0 ) {
					add( c.svg, svg( 'text', { x: m.x( k ), y: H - 6, 'text-anchor': k === count - 1 && !centre && count > 1 ? 'end' : 'middle' }, s.label ) );
				}
			} );
			return m;
		}

		// ----- people and rounds: lines ----------------------------------------------------------------------------
		function lines( c ) {
			var sections = c.list;
			var count = sections.length;
			var max = top( Math.max.apply( null, sections.map( function ( s ) {
				return Math.max( s.rounds, s.people );
			} ) ) * 1.1 );
			var m = axes( c, max, false );
			[ [ 'rounds', 'qw-c-rounds' ], [ 'people', 'qw-c-people' ] ].forEach( function ( series ) {
				var d = sections.map( function ( s, i ) {
					return ( i ? 'L' : 'M' ) + m.x( i ) + ' ' + m.y( s[ series[ 0 ] ] );
				} ).join( '' );
				add( c.svg, svg( 'path', { d: d, 'class': 'qw-line ' + series[ 1 ] } ) );
				// the running section: an open point
				add( c.svg, svg( 'circle', { cx: m.x( count - 1 ), cy: m.y( sections[ count - 1 ][ series[ 0 ] ] ), r: 4.5, 'class': 'qw-open ' + series[ 1 ] } ) );
			} );
			var hair = svg( 'line', { y1: m.T, y2: m.H - m.B, 'class': 'qw-hair' } );
			var dots = [ 'qw-c-rounds', 'qw-c-people' ].map( function ( cls ) {
				return svg( 'circle', { r: 4, 'class': 'qw-point ' + cls } );
			} );
			add( c.svg, hair, dots[ 0 ], dots[ 1 ] );
			c.mark = function ( i ) {
				var on = i >= 0 && i < count - 1;
				hair.style.opacity = i >= 0 ? 1 : 0;
				if ( i >= 0 ) {
					hair.setAttribute( 'x1', m.x( i ) );
					hair.setAttribute( 'x2', m.x( i ) );
				}
				dots.forEach( function ( dot, k ) {
					dot.style.opacity = on ? 1 : 0;
					if ( on ) {
						dot.setAttribute( 'cx', m.x( i ) );
						dot.setAttribute( 'cy', m.y( sections[ i ][ k ? 'people' : 'rounds' ] ) );
					}
				} );
			};
			c.mark( -1 );
			var scale = function () {
				return c.svg.getBoundingClientRect().width / m.W;
			};
			listen( c, function ( x ) {
				return count === 1 ? 0 : Math.round( ( x / scale() - m.L ) / m.step );
			}, function ( i ) {
				var s = sections[ i ];
				return [ m.x( i ) * scale(), m.y( Math.max( s.rounds, s.people ) ) * scale() - 12, [
					[ 'qw-c-people', t.people + ': ' + num( s.people ) ],
					[ 'qw-c-rounds', t.rounds + ': ' + num( s.rounds ) ]
				] ];
			} );
		}

		// ----- levels: stacked columns -----------------------------------------------------------------------------
		function columns( c ) {
			var sections = c.list;
			var count = sections.length;
			var sum = function ( s ) {
				return data.shown.reduce( function ( a, level ) {
					return a + s.levels[ level ];
				}, 0 );
			};
			var max = top( Math.max.apply( null, sections.map( sum ) ) * 1.1 );
			var m = axes( c, max, true );
			var bw = Math.max( 3, Math.min( 48, m.step * 0.62 ) );
			var id = 'qw-hatch-' + ( ++serial );
			var defs = svg( 'defs' );
			var pattern = svg( 'pattern', { id: id, width: 6, height: 6, patternUnits: 'userSpaceOnUse', patternTransform: 'rotate(45)' } );
			add( pattern, svg( 'line', { x1: 0, y1: 0, x2: 0, y2: 6, 'class': 'qw-hatch' } ) );
			add( c.svg, add( defs, pattern ) );
			var bars = [];
			sections.forEach( function ( s, i ) {
				var x = m.x( i ) - bw / 2;
				var y = m.H - m.B;
				var group = svg( 'g', { 'class': 'qw-col' } );
				var last = -1;
				data.shown.forEach( function ( level, k ) {
					if ( s.levels[ level ] > 0 ) {
						last = k;
					}
				} );
				data.shown.forEach( function ( level, k ) {
					var h = ( m.H - m.B - m.T ) * s.levels[ level ] / max;
					if ( h <= 0 ) {
						return;
					}
					// a gap of 2 px between the parts, the part on top with round corners
					var gap = y < m.H - m.B && h > 3 ? 2 : 0;
					add( group, svg( 'rect', { x: x, y: y - h, width: bw, height: Math.max( 1, h - gap ), rx: k === last ? Math.min( 3, bw / 2 ) : 0, 'class': 'qw-c-' + level } ) );
					y -= h;
				} );
				if ( i === count - 1 && y < m.H - m.B ) {
					// the running section: hatched
					add( group, svg( 'rect', { x: x, y: y, width: bw, height: m.H - m.B - y, fill: 'url(#' + id + ')' } ) );
				}
				bars.push( group );
				add( c.svg, group );
			} );
			c.mark = function ( i ) {
				bars.forEach( function ( bar, k ) {
					bar.style.opacity = i < 0 || i === k ? 1 : 0.45;
				} );
			};
			var scale = function () {
				return c.svg.getBoundingClientRect().width / m.W;
			};
			listen( c, function ( x ) {
				return Math.floor( ( x / scale() - m.L ) / m.step );
			}, function ( i ) {
				var s = sections[ i ];
				var rows = data.shown.map( function ( level ) {
					return [ 'qw-c-' + level, t.levels[ level ] + ': ' + num( s.levels[ level ] ) ];
				} );
				return [ m.x( i ) * scale(), m.y( sum( s ) ) * scale() - 10, rows ];
			} );
		}

		// ----- shares: rings ---------------------------------------------------------------------------------------
		function ring( title, parts, centre, below ) {
			var total = parts.reduce( function ( a, p ) {
				return a + p[ 1 ];
			}, 0 ) || 1;
			var R = 48, C = 2 * Math.PI * R, off = 0;
			var gap = parts.filter( function ( p ) {
				return p[ 1 ] > 0;
			} ).length > 1 ? 3 : 0;
			var box = el( 'div', 'qw-ring' );
			var pic = svg( 'svg', { viewBox: '0 0 120 120', role: 'img', 'aria-label': title } );
			var list = el( 'ul' );
			parts.forEach( function ( p ) {
				var share = pct( Math.round( p[ 1 ] / total * 100 ) );
				if ( p[ 1 ] > 0 ) {
					var len = C * p[ 1 ] / total;
					var arc = svg( 'circle', { r: R, cx: 60, cy: 60, 'stroke-dasharray': Math.max( 0.5, len - gap ) + ' ' + C, 'stroke-dashoffset': -off, transform: 'rotate(-90 60 60)', 'class': 'qw-arc ' + p[ 2 ] } );
					add( arc, svg( 'title', {}, p[ 0 ] + ': ' + num( p[ 1 ] ) + ' (' + share + ')' ) );
					add( pic, arc );
					off += len;
				}
				var item = el( 'li' );
				item.title = num( p[ 1 ] );
				add( list, add( item, el( 'i', 'qw-dot ' + p[ 2 ] ), el( 'span', '', p[ 0 ] ), el( 'b', '', share ) ) );
			} );
			add( pic, svg( 'text', { x: 60, y: 62, 'text-anchor': 'middle', 'class': 'qw-ring-n' }, centre ), svg( 'text', { x: 60, y: 78, 'text-anchor': 'middle', 'class': 'qw-ring-s' }, below ) );
			return add( box, el( 'h3', '', title ), pic, list );
		}
		function rings() {
			var r = data.rings;
			var box = el( 'div', 'qw-rings' );
			if ( !r.rounds ) {
				return el( 'p', 'qw-mut', t.none );
			}
			add( box, ring( t.ringLevels, data.shown.map( function ( level ) {
				return [ t.levels[ level ], r.levels[ level ], 'qw-c-' + level ];
			} ), num( r.rounds ), t.roundsBelow ) );
			add( box, ring( t.ringWho, [ [ t.users, r.who.users, 'qw-c-users' ], [ t.guests, r.who.guests, 'qw-c-guests' ] ],
				pct( Math.round( r.who.users / r.rounds * 100 ) ), t.usersBelow ) );
			if ( r.pass ) {
				add( box, ring( t.ringPass, [ [ t.passed, r.pass.passed, 'qw-c-passed' ], [ t.failed, r.pass.failed, 'qw-c-failed' ] ],
					pct( Math.round( r.pass.passed / ( r.pass.passed + r.pass.failed ) * 100 ) ), t.passedBelow ) );
			}
			return box;
		}

		// ----- most played content: bars ---------------------------------------------------------------------------
		function most() {
			if ( !data.top.length ) {
				return el( 'p', 'qw-mut', t.none );
			}
			var box = el( 'div', 'qw-hb' );
			data.top.forEach( function ( item ) {
				var name = el( 'span', 'qw-hb-l', item.label );
				var track = el( 'div', 'qw-hb-t' );
				var bar = el( 'i' );
				name.title = item.label;
				bar.style.width = ( item.rounds / data.top[ 0 ].rounds * 100 ) + '%';
				add( box, name, add( track, bar ), el( 'span', 'qw-hb-n', num( item.rounds ) ) );
			} );
			return box;
		}

		// ----- tiles -----------------------------------------------------------------------------------------------
		function tile( label, value, change, note ) {
			var box = el( 'div', 'qw-kpi' );
			var small = el( 'small' );
			add( box, el( 'span', '', label ), el( 'strong', '', value ) );
			if ( change !== null && change !== undefined ) {
				add( small, el( 'span', change > 0 ? 'qw-up' : 'qw-same', ( change > 0 ? '▲ ' : ( change < 0 ? '▼ ' : '± ' ) ) + pct( Math.abs( change ) ) ), document.createTextNode( ' ' + note ) );
			} else if ( note && change === undefined ) {
				small.textContent = note;
			} else {
				small.textContent = '\u00a0';
			}
			return add( box, small );
		}
		function card( title, sub ) {
			var box = el( 'div', 'qw-card' );
			add( box, el( 'h2', '', title ), sub ? el( 'p', 'qw-mut qw-sub', sub ) : null );
			return box;
		}
		function legend( items, note ) {
			var box = el( 'div', 'qw-legend' );
			items.forEach( function ( item ) {
				add( box, add( el( 'span' ), el( 'i', 'qw-dot ' + item[ 0 ] ), document.createTextNode( item[ 1 ] ) ) );
			} );
			return add( box, note ? el( 'span', '', note ) : null );
		}

		var now = data.now;
		add( root, add( el( 'div', 'qw-kpis' ),
			tile( t.nowPeople, num( now.people ), now.peopleChange, now.compare ),
			tile( t.nowRounds, num( now.rounds ), now.roundsChange, now.compare ),
			tile( t.perPerson, now.perPerson === null ? '–' : tenth.format( now.perPerson ), undefined, t.samePeriod ) ) );

		var a = chart( t.lineTitle );
		// all years: the lines have a point per month, the columns one per year
		a.list = data.months || data.sections;
		add( root, add( card( t.lineTitle ), a.box, legend( [ [ 'qw-c-people', t.people ], [ 'qw-c-rounds', t.rounds ] ], t.lineNote ) ) );
		draws.push( function () {
			lines( a );
		} );

		var b = chart( t.levelsTitle );
		b.list = data.sections;
		var two = el( 'div', 'qw-two' );
		add( two, add( card( t.levelsTitle, t.levelsSub ), b.box, legend( data.shown.map( function ( level ) {
			return [ 'qw-c-' + level, t.levels[ level ] ];
		} ), t.levelsNote ) ) );
		if ( data.all ) {
			add( two, add( card( t.topTitle, t.topSub ), most() ) );
		}
		add( root, two );
		draws.push( function () {
			columns( b );
		} );

		add( root, add( card( t.sharesTitle, t.sharesSub.replace( '%s', num( data.rings.rounds ) ) ), rings() ) );

		var width = -1;
		var draw = function () {
			var w = root.clientWidth;
			if ( w === width || w === 0 ) {
				return;
			}
			width = w;
			[ a, b ].forEach( hide );
			draws.forEach( function ( fn ) {
				fn();
			} );
		};
		draw();
		if ( typeof ResizeObserver === 'function' ) {
			new ResizeObserver( function () {
				window.requestAnimationFrame( draw );
			} ).observe( root );
		} else {
			window.addEventListener( 'resize', draw );
		}
	}

	function start() {
		document.querySelectorAll( 'select[data-qw-submit]' ).forEach( function ( select ) {
			select.addEventListener( 'change', function () {
				select.form.submit();
			} );
		} );
		var source = document.getElementById( 'qw-stats' );
		var root = document.querySelector( '[data-qw-stats]' );
		// WordPress hands the numbers over as window.qwissitStats (wp_add_inline_script)
		var data = window.qwissitStats;
		if ( !root || ( !source && !data ) ) {
			return;
		}
		if ( !data ) {
			try {
				data = JSON.parse( source.textContent );
			} catch ( e ) {
				return;
			}
		}
		charts( root, data );
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
