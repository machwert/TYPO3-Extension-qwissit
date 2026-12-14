/**
 * Qwissit content element on a page (TYPO3 extension qwissit, ported from the WordPress plugin): tabs, levels,
 * start screens, player and learning page.
 *
 * The player and the learning page run in frames that are closed off from this page (sandbox without
 * allow-same-origin): they are filled through the proxy of this site with a POST form (no token in an address) and
 * speak to this page only with messages, which are taken from their own frame only. Nothing of qwissit.com runs in
 * this page, and the browser never connects to qwissit.com.
 *
 * License: GPL-2.0-or-later
 */
( function () {
	'use strict';

	/**
	 * Load a page of the proxy into a frame with a POST form.
	 *
	 * @param {HTMLIFrameElement} frame
	 * @param {string} url
	 * @param {Object} fields
	 */
	function fill( frame, url, fields ) {
		var form = document.createElement( 'form' );
		form.method = 'post';
		form.action = url;
		form.target = frame.name;
		Object.keys( fields ).forEach( function ( name ) {
			var input = document.createElement( 'input' );
			input.type = 'hidden';
			input.name = name;
			input.value = fields[ name ];
			form.appendChild( input );
		} );
		document.body.appendChild( form );
		form.submit();
		form.remove();
	}

	/** Frames and what to do with their messages. */
	var frames = [];

	window.addEventListener( 'message', function ( event ) {
		var data = event.data;
		if ( ! data || typeof data.type !== 'string' ) {
			return;
		}
		frames.forEach( function ( entry ) {
			// A closed-off frame has no origin to check ("null"): the sender must be the window of this frame.
			if ( ! entry.frame.isConnected || event.source !== entry.frame.contentWindow ) {
				return;
			}
			if ( data.type === 'qwissit:height' && isFinite( data.height ) ) {
				entry.frame.style.height = Math.max( 320, Math.min( 50000, Math.ceil( data.height ) ) ) + 'px';
			} else if ( data.type === 'qwissit:scroll' && isFinite( data.top ) ) {
				var top = entry.frame.getBoundingClientRect().top + Math.max( 0, data.top );
				var full = entry.frame.closest( '.qw-full' );
				if ( full ) {
					// In full screen the block scrolls, not the page.
					full.scrollTo( { top: top - full.getBoundingClientRect().top + full.scrollTop - 20, behavior: 'smooth' } );
				} else {
					window.scrollTo( { top: top + window.scrollY - 70, behavior: 'smooth' } );
				}
			} else if ( entry.handlers[ data.type ] ) {
				entry.handlers[ data.type ]( data );
			}
		} );
	} );

	/**
	 * Follow the messages of a frame.
	 *
	 * @param {HTMLIFrameElement} frame
	 * @param {Object} handlers message type => function
	 */
	function listen( frame, handlers ) {
		frames = frames.filter( function ( entry ) {
			return entry.frame.isConnected;
		} );
		frames.push( { frame: frame, handlers: handlers || {} } );
	}

	/**
	 * Calls of the endpoints of the extension for one content element (page and uid go with every call). The site
	 * checks that a call comes from its own pages (same origin), so there is no token in the page: pages from the
	 * page cache work as well.
	 *
	 * @param {Object} config post (page), uid, rest
	 * @return {Function} call( route, body )
	 */
	function caller( config ) {
		return function call( route, body ) {
			body.post = config.post;
			body.uid = config.uid;
			if ( config.locale ) {
				// Own sets: the language of this page.
				body.locale = config.locale;
			}
			return fetch( config.rest + route, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
				body: JSON.stringify( body ),
			} ).then( function ( response ) {
				return response.json().then( function ( json ) {
					if ( ! response.ok ) {
						throw new Error( ( json && json.message ) || 'Error' );
					}
					return json;
				} );
			} );
		};
	}

	/**
	 * One block.
	 *
	 * @param {HTMLElement} root
	 */
	function Block( root ) {
		var config = JSON.parse( root.getAttribute( 'data-qwissit' ) );
		var call = caller( config );
		var loaded = {};

		/**
		 * Show an answer of pane or start in the slot of its pane.
		 *
		 * @param {HTMLElement} slot
		 * @param {Object} answer
		 */
		function show( slot, answer ) {
			// HTML of this site's own route, made from escaped values.
			slot.innerHTML = answer.html || '';
			var pv = root.querySelector( '.qw-pv' );
			if ( pv ) {
				pv.hidden = ! answer.preview;
			}
			var note = root.querySelector( '.qw-admin-note' );
			if ( note && typeof answer.note === 'string' ) {
				note.innerHTML = answer.note;
			}
			slot.querySelectorAll( '[data-qw-start]' ).forEach( function ( button ) {
				button.addEventListener( 'click', function () {
					button.disabled = true;
					call( 'start', { mode: button.getAttribute( 'data-qw-start' ) } )
						.then( function ( next ) {
							show( slot, next );
						} )
						.catch( function () {
							button.disabled = false;
						} );
				} );
			} );
			var frame = slot.querySelector( 'iframe.qw-frame' );
			if ( ! frame || ! answer.token ) {
				return;
			}
			if ( answer.review ) {
				var again = slot.querySelector( '[data-qw-review]' );
				var box = slot.querySelector( '.qw-review' );
				if ( again && box ) {
					again.addEventListener( 'click', function () {
						again.disabled = true;
						box.hidden = false;
						listen( frame );
						fill( frame, answer.play, { token: answer.token, theme: 'light', review: '1' } );
					} );
				}
				return;
			}
			var submitted = false;
			listen( frame, {
				'qwissit:result': function ( data ) {
					if ( submitted || typeof data.result !== 'string' ) {
						return;
					}
					submitted = true;
					// preview: an editor played, nothing is saved on purpose (the player says so instead of an error)
					var reply = function ( ok, preview ) {
						frame.contentWindow.postMessage( { type: 'qwissit:saved', ok: ok, preview: !! preview }, '*' );
					};
					call( 'result', { token: data.result } )
						.then( function ( result ) {
							reply( !! result.saved, result.preview );
							var line = slot.querySelector( '.qw-saved' );
							if ( line && result.message ) {
								line.textContent = result.message;
								line.hidden = false;
							}
						} )
						.catch( function () {
							reply( false );
						} );
				},
			} );
			fill( frame, answer.play, { token: answer.token, theme: 'light' } );
		}

		/**
		 * Load the state of a mode into the slot of a pane.
		 *
		 * @param {HTMLElement} pane
		 * @param {string} mode
		 */
		function loadPane( pane, mode ) {
			var slot = pane.querySelector( '.qw-slot' );
			if ( ! slot ) {
				return;
			}
			call( 'pane', mode ? { mode: mode } : {} )
				.then( function ( answer ) {
					show( slot, answer );
				} )
				.catch( function () {} );
		}

		/**
		 * The learning page into its frame.
		 *
		 * @param {HTMLElement} pane
		 */
		function loadLearning( pane ) {
			var frame = pane.querySelector( 'iframe.qw-frame' );
			if ( ! frame ) {
				// The learning page of an own set is in the page already.
				return;
			}
			listen( frame );
			call( 'learning', {} )
				.then( function ( answer ) {
					if ( ! answer.token ) {
						frame.insertAdjacentText( 'beforebegin', answer.message || '' );
						return;
					}
					fill( frame, answer.url, { token: answer.token, theme: 'light' } );
				} )
				.catch( function () {} );
		}

		/**
		 * Open a pane the first time.
		 *
		 * @param {HTMLElement} pane
		 */
		function open( pane ) {
			var name = pane.getAttribute( 'data-qw-pane' );
			if ( loaded[ name ] ) {
				return;
			}
			loaded[ name ] = true;
			if ( name === 'learn' ) {
				loadLearning( pane );
			} else if ( name === 'exam' ) {
				loadPane( pane, 'exam' );
			} else {
				var level = pane.querySelector( '[data-qw-level][aria-pressed="true"]' );
				loadPane( pane, level ? level.getAttribute( 'data-qw-level' ) : '' );
			}
		}

		var tabs = root.querySelectorAll( '[data-qw-tab]' );
		tabs.forEach( function ( tab ) {
			tab.addEventListener( 'click', function () {
				tabs.forEach( function ( t ) {
					var active = t === tab;
					t.setAttribute( 'aria-selected', active ? 'true' : 'false' );
					root.querySelector( '[data-qw-pane="' + t.getAttribute( 'data-qw-tab' ) + '"]' ).hidden = ! active;
				} );
				open( root.querySelector( '[data-qw-pane="' + tab.getAttribute( 'data-qw-tab' ) + '"]' ) );
			} );
		} );
		root.querySelectorAll( '[data-qw-level]' ).forEach( function ( button, i, all ) {
			button.addEventListener( 'click', function () {
				all.forEach( function ( b ) {
					b.setAttribute( 'aria-pressed', b === button ? 'true' : 'false' );
				} );
				loadPane( button.closest( '[data-qw-pane]' ), button.getAttribute( 'data-qw-level' ) );
			} );
		} );
		root.querySelectorAll( '[data-qw-pane]' ).forEach( function ( pane ) {
			if ( ! pane.hidden ) {
				open( pane );
			}
		} );
	}

	/**
	 * A set block: the list of courses with the own progress, a course opens in the same block. The open course is
	 * in the address (#qwissit-<uid>-<course>), so the back button of the browser and links to a course work.
	 *
	 * @param {HTMLElement} root
	 */
	function SetBlock( root ) {
		var config = JSON.parse( root.getAttribute( 'data-qwissit-set' ) );
		var call = caller( config );
		var list = root.querySelector( '.qw-set-list' );
		var view = root.querySelector( '.qw-set-course' );
		var slot = root.querySelector( '.qw-set-slot' );
		var prefix = 'qwissit-' + config.uid;
		var labels = config.labels || {};
		var levels = [ 'easy', 'medium', 'hard', 'extra' ];
		var current = '';

		/** Light up the first n tiles of a mosaic. */
		function tiles( row, share ) {
			var all = row.querySelectorAll( '.qw-mosaic i' );
			var on = Math.round( Math.max( 0, Math.min( 1, share ) ) * all.length );
			all.forEach( function ( tile, i ) {
				tile.classList.toggle( 'qw-on', i < on );
			} );
		}

		/** The own progress per course (best result per level), from this site. */
		function overview() {
			call( 'overview', {} )
				.then( function ( answer ) {
					var courses = answer.courses || {};
					var passed = 0;
					var count = 0;
					root.querySelectorAll( '[data-qw-course]' ).forEach( function ( row ) {
						var id = row.getAttribute( 'data-qw-course' );
						var best = courses[ id ] || {};
						var dots = row.querySelector( '[data-qw-dots]' );
						if ( id === 'exam' ) {
							tiles( row, ( best.exam || 0 ) / 100 );
							dots.textContent = best.exam !== undefined ? labels.best.replace( '%d', best.exam ) : '';
							return;
						}
						count++;
						var shown = levels.filter( function ( level ) {
							return level !== 'extra' || best.extra !== undefined;
						} ).slice( 0, best.extra !== undefined ? 4 : 3 );
						var sum = 0;
						var done = 0;
						dots.textContent = '';
						shown.forEach( function ( level ) {
							var value = best[ level ];
							var dot = document.createElement( 'span' );
							var state = value === undefined ? 'none' : value >= config.pass ? 'passed' : 'played';
							dot.className = 'qw-dot qw-dot-' + state;
							dot.title = ( labels[ level ] || level ) + ': ' + ( value === undefined ? labels.none : value + ' %' );
							dots.appendChild( dot );
							sum += value || 0;
							done += state === 'passed' ? 1 : 0;
						} );
						var text = document.createElement( 'span' );
						text.className = 'qw-dots-text';
						text.textContent = labels.of.replace( '%1$d', done ).replace( '%2$d', shown.length );
						dots.appendChild( text );
						tiles( row, sum / ( 100 * shown.length ) );
						passed += done === shown.length ? 1 : 0;
					} );
					var line = root.querySelector( '[data-qw-sum]' );
					if ( line && labels.sum && Object.keys( courses ).length ) {
						line.textContent = labels.sum.replace( '%1$d', passed ).replace( '%2$d', count );
					}
				} )
				.catch( function () {} );
		}

		/** Show the list, or the course named in the address. */
		function route() {
			var hash = window.location.hash.slice( 1 );
			var which = hash.indexOf( prefix + '-' ) === 0 ? hash.slice( prefix.length + 1 ) : '';
			if ( ! /^([1-9][0-9]*|exam)$/.test( which ) || ! root.querySelector( '[data-qw-course="' + which + '"]' ) ) {
				which = '';
			}
			if ( which === current ) {
				return;
			}
			current = which;
			if ( ! which ) {
				slot.innerHTML = '';
				view.hidden = true;
				list.hidden = false;
				overview();
				return;
			}
			list.hidden = true;
			view.hidden = false;
			slot.innerHTML = '<p class="qw-loading">…</p>';
			if ( root.classList.contains( 'qw-full' ) ) {
				root.scrollTop = 0;
			} else {
				root.scrollIntoView( { block: 'start', behavior: 'smooth' } );
			}
			call( 'course', { course: which } )
				.then( function ( answer ) {
					if ( current !== which ) {
						return;
					}
					// HTML of this site's own route, made from escaped values.
					slot.innerHTML = answer.html || '';
					var inner = slot.querySelector( '.qw-block[data-qwissit]' );
					if ( inner ) {
						Block( inner );
					}
				} )
				.catch( function ( error ) {
					slot.textContent = error.message;
				} );
		}

		root.querySelectorAll( '[data-qw-course]' ).forEach( function ( row ) {
			row.addEventListener( 'click', function () {
				window.location.hash = prefix + '-' + row.getAttribute( 'data-qw-course' );
			} );
		} );
		root.querySelector( '[data-qw-back]' ).addEventListener( 'click', function () {
			window.location.hash = prefix;
		} );
		window.addEventListener( 'hashchange', route );
		current = null;
		route();
	}

	/**
	 * Full screen: the block fills the window (over the page and its bars), and where the browser can, the window
	 * goes full screen as well. Nothing in the block loads a page, so the full screen stays while learning,
	 * practising and switching courses. Escape or the button ends it.
	 */
	var fullBlock = null;

	/** The colour of the page behind the block (for full screen with a transparent block). */
	function pageColour( root ) {
		for ( var el = root.parentElement; el; el = el.parentElement ) {
			var colour = getComputedStyle( el ).backgroundColor;
			if ( colour && colour !== 'transparent' && ! /rgba\(.*,\s*0\)$/.test( colour ) ) {
				return colour;
			}
		}
		return '#fff';
	}

	function showFull( root, on ) {
		if ( on ) {
			root.style.setProperty( '--qw-page', pageColour( root ) );
		}
		root.classList.toggle( 'qw-full', on );
		document.documentElement.classList.toggle( 'qw-full-on', on );
		root.querySelectorAll( '[data-qw-full]' ).forEach( function ( button ) {
			if ( button.closest( '.qw-block' ) !== root ) {
				return;
			}
			var text = on ? button.getAttribute( 'data-exit' ) : button.getAttribute( 'data-enter' );
			button.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
			button.title = text;
			button.querySelector( 'span' ).textContent = text;
		} );
		fullBlock = on ? root : null;
	}

	function leaveFull() {
		if ( fullBlock ) {
			showFull( fullBlock, false );
		}
		if ( document.fullscreenElement && document.exitFullscreen ) {
			document.exitFullscreen().catch( function () {} );
		}
	}

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest && event.target.closest( '[data-qw-full]' );
		if ( ! button ) {
			return;
		}
		var root = button.closest( '.qw-block' );
		if ( fullBlock ) {
			leaveFull();
			return;
		}
		showFull( root, true );
		root.scrollTop = 0;
		if ( document.documentElement.requestFullscreen ) {
			document.documentElement.requestFullscreen().catch( function () {} );
		}
		button.focus();
	} );
	document.addEventListener( 'keydown', function ( event ) {
		if ( event.key === 'Escape' && fullBlock ) {
			leaveFull();
		}
	} );
	document.addEventListener( 'fullscreenchange', function () {
		if ( ! document.fullscreenElement && fullBlock ) {
			leaveFull();
		}
	} );

	function start() {
		document.querySelectorAll( '.qw-block[data-qwissit]' ).forEach( Block );
		document.querySelectorAll( '.qw-block[data-qwissit-set]' ).forEach( SetBlock );
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
} )();
