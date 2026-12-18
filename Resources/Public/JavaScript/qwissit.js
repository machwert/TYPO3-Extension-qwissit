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

	/**
	 * The accent colour of the element (extension configuration or the site's CSS, --qw-accent) for the player's
	 * buttons; only a plain #rrggbb.
	 *
	 * @param {Object} fields Fields of the player's form.
	 * @return {Object}
	 */
	function accented( fields ) {
		var block = document.querySelector( '.qw-block' );
		var accent = block ? getComputedStyle( block ).getPropertyValue( '--qw-accent' ).trim() : '';
		if ( /^#[0-9a-f]{6}$/i.test( accent ) ) {
			fields.accent = accent;
		}
		return fields;
	}

	/**
	 * The close button (×) at the top right of a dialog of the page.
	 *
	 * @param {HTMLDialogElement} dialog
	 * @param {string} label Text for screen readers ("Close").
	 * @return {HTMLButtonElement}
	 */
	function dialogX( dialog, label ) {
		var x = document.createElement( 'button' );
		x.type = 'button';
		x.className = 'qw-x qw-dlgx';
		x.setAttribute( 'aria-label', label || 'Close' );
		x.title = label || 'Close';
		x.textContent = '\u00d7';
		x.addEventListener( 'click', function () {
			dialog.close();
		} );
		return x;
	}

	/**
	 * A note of the player (e.g. "report sent") in a dialog of the page, centred; OK or Escape closes it.
	 *
	 * @param {Element} near Element inside the block (the dialog takes its colours).
	 * @param {string} text Plain text.
	 */
	function notice( near, text, close ) {
		var dialog = document.createElement( 'dialog' );
		dialog.className = 'qw-notice';
		var p = document.createElement( 'p' );
		p.textContent = String( text ).slice( 0, 300 );
		var ok = document.createElement( 'button' );
		ok.type = 'button';
		ok.className = 'qw-go';
		ok.textContent = 'OK';
		ok.addEventListener( 'click', function () {
			dialog.close();
		} );
		dialog.addEventListener( 'close', function () {
			dialog.remove();
		} );
		dialog.appendChild( dialogX( dialog, close ) );
		dialog.appendChild( p );
		dialog.appendChild( ok );
		( near.closest( '.qw-block' ) || document.body ).appendChild( dialog );
		if ( typeof dialog.showModal === 'function' ) {
			dialog.showModal();
		} else {
			dialog.setAttribute( 'open', '' );
		}
		ok.focus();
	}

	/**
	 * The player's form "Report a faulty question" in a dialog of the page: the player gives its texts, the dialog gives
	 * back the reason and the text, the player sends the report and answers (qwissit:report-done).
	 *
	 * @param {Element} near Element inside the block (the dialog takes its colours).
	 * @param {HTMLIFrameElement} frame The player.
	 * @param {Object} texts Texts of the player.
	 * @return {Function} for the answer of the player ({ok, text})
	 */
	function reportDialog( near, frame, texts, close ) {
		var str = function ( value ) {
			return String( value || '' ).slice( 0, 400 );
		};
		var make = function ( tag, cls, text ) {
			var node = document.createElement( tag );
			if ( cls ) {
				node.className = cls;
			}
			if ( text ) {
				node.textContent = str( text );
			}
			return node;
		};
		var dialog = make( 'dialog', 'qw-notice qw-reportdlg' );
		dialog.setAttribute( 'aria-label', str( texts.label ) );
		var x = dialogX( dialog, close );
		dialog.appendChild( x );
		dialog.appendChild( make( 'p', 'qw-reporth', texts.title ) );
		var reason = 'answer';
		var chips = make( 'div', 'qw-chips' );
		var choices = [];
		( Array.isArray( texts.reasons ) ? texts.reasons : [] ).slice( 0, 6 ).forEach( function ( r ) {
			var b = make( 'button', 'qw-chip', r[ 1 ] );
			b.type = 'button';
			b.setAttribute( 'aria-pressed', String( r[ 0 ] === reason ) );
			b.addEventListener( 'click', function () {
				reason = String( r[ 0 ] );
				choices.forEach( function ( o ) {
					o.b.setAttribute( 'aria-pressed', String( o.k === reason ) );
				} );
			} );
			choices.push( { k: String( r[ 0 ] ), b: b } );
			chips.appendChild( b );
		} );
		dialog.appendChild( chips );
		var area = make( 'textarea', 'qw-reporttext' );
		area.maxLength = 1000;
		area.rows = 3;
		area.placeholder = str( texts.placeholder );
		area.setAttribute( 'aria-label', str( texts.placeholder ) );
		dialog.appendChild( area );
		var note = make( 'p', 'qw-reportnote', texts.note );
		dialog.appendChild( note );
		var row = make( 'div', 'qw-reportrow' );
		var send = make( 'button', 'qw-go', texts.send );
		var cancel = make( 'button', 'qw-ghost', texts.cancel );
		send.type = cancel.type = 'button';
		row.appendChild( send );
		row.appendChild( cancel );
		dialog.appendChild( row );
		cancel.addEventListener( 'click', function () {
			dialog.close();
		} );
		dialog.addEventListener( 'close', function () {
			dialog.remove();
		} );
		send.addEventListener( 'click', function () {
			var message = area.value.trim();
			if ( 'other' === reason && message.length < 3 ) {
				note.textContent = str( texts.need );
				area.focus();
				return;
			}
			send.disabled = cancel.disabled = true;
			frame.contentWindow.postMessage( { type: 'qwissit:report-send', reason: reason, message: message }, '*' );
		} );
		( near.closest( '.qw-block' ) || document.body ).appendChild( dialog );
		if ( typeof dialog.showModal === 'function' ) {
			dialog.showModal();
		} else {
			dialog.setAttribute( 'open', '' );
		}
		if ( choices.length ) {
			choices[ 0 ].b.focus();
		}
		return function ( data ) {
			if ( ! dialog.isConnected ) {
				return;
			}
			if ( ! data.ok ) {
				note.textContent = str( data.text );
				send.disabled = cancel.disabled = false;
				return;
			}
			// sent: the thanks in the same dialog, OK closes it
			while ( dialog.firstChild ) {
				dialog.removeChild( dialog.firstChild );
			}
			dialog.classList.remove( 'qw-reportdlg' );
			dialog.appendChild( x );
			dialog.appendChild( make( 'p', '', data.text ) );
			var ok = make( 'button', 'qw-go', 'OK' );
			ok.type = 'button';
			ok.addEventListener( 'click', function () {
				dialog.close();
			} );
			dialog.appendChild( ok );
			ok.focus();
		};
	}

	/** Frames and what to do with their messages. */
	var frames = [];

	/**
	 * Sounds of the player before its first click of its own (Safari): the click on "Start round" happened on this
	 * page, not in the player's frame, and Safari lets only this page play sounds then. This page unlocks an
	 * AudioContext in that click; the player asks for its sounds (qwissit:sound) until a click in the player lets it
	 * play them itself. Only the player's sound files of this site.
	 */
	var audio = { ctx: null, buffers: {} };

	function audioUnlock() {
		var AC = window.AudioContext || window.webkitAudioContext;
		if ( ! AC ) {
			return;
		}
		try {
			audio.ctx = audio.ctx || new AC();
			if ( audio.ctx.state !== 'running' && audio.ctx.resume ) {
				audio.ctx.resume();
			}
		} catch ( e ) {
			audio.ctx = null;
		}
	}

	function audioReady() {
		return !! audio.ctx && audio.ctx.state === 'running';
	}

	function audioPlay( data ) {
		var ctx = audio.ctx;
		var url;
		if ( ! audioReady() || ! window.fetch || ! /^[a-z0-9]{1,20}$/.test( String( data.name ) ) ) {
			return;
		}
		try {
			url = new URL( String( data.root || '' ), window.location.href );
		} catch ( e ) {
			return;
		}
		if ( url.origin !== window.location.origin || ! /\/audio\/$/.test( url.pathname ) ) {
			return;
		}
		url = url.origin + url.pathname + 'widget-' + data.name + '.mp3';
		if ( ! audio.buffers[ url ] ) {
			audio.buffers[ url ] = fetch( url )
				.then( function ( response ) {
					return response.ok ? response.arrayBuffer() : Promise.reject( new Error( 'audio' ) );
				} )
				.then( function ( bytes ) {
					return new Promise( function ( resolve, reject ) {
						ctx.decodeAudioData( bytes, resolve, reject );
					} );
				} );
		}
		audio.buffers[ url ].then( function ( buffer ) {
			var source = ctx.createBufferSource();
			var gain = ctx.createGain();
			source.buffer = buffer;
			gain.gain.value = data.volume > 0 && data.volume < 1 ? data.volume : 1;
			source.connect( gain );
			gain.connect( ctx.destination );
			source.start( 0 );
		}, function () {
			delete audio.buffers[ url ];
		} );
	}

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
			// the player's first message comes right at its start, well before the load event of the frame
			if ( entry.hello && ! entry.greeted ) {
				entry.greeted = true;
				entry.hello();
			}
			if ( data.type === 'qwissit:height' && isFinite( data.height ) ) {
				entry.frame.style.height = Math.max( 320, Math.min( 50000, Math.ceil( data.height ) ) ) + 'px';
			} else if ( data.type === 'qwissit:scroll' && isFinite( data.top ) ) {
				var top = entry.frame.getBoundingClientRect().top + Math.max( 0, data.top );
				var full = entry.frame.closest( '.qw-window-body' ) || entry.frame.closest( '.qw-full' );
				if ( full ) {
					// In a window or in full screen the box scrolls, not the page.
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
		var entry = { frame: frame, handlers: handlers || {} };
		frames.push( entry );
		return entry;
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
		// "Open in a window of its own": rounds play in a dialog over the page, the element stays as it is
		var windowed = !! config.window;

		/**
		 * A window over the page for a round: title, X, and a slot of its own. Closed (X, Escape), the player stops
		 * and the slot on the page it came from shows the new state.
		 *
		 * @param {string} mode level, exam or trial
		 * @param {HTMLElement|null} origin the slot on the page, if any
		 * @return {HTMLElement} the slot in the window
		 */
		function windowFor( mode, origin ) {
			var dialog = document.createElement( 'dialog' );
			dialog.className = 'qw-window';
			var head = document.createElement( 'div' );
			head.className = 'qw-window-head';
			var title = document.createElement( 'b' );
			title.textContent = config.title || '';
			dialog.setAttribute( 'aria-label', config.title || '' );
			head.appendChild( title );
			head.appendChild( dialogX( dialog, config.close ) );
			var body = document.createElement( 'div' );
			body.className = 'qw-body qw-window-body';
			var slot = document.createElement( 'div' );
			slot.className = 'qw-slot';
			slot.setAttribute( 'aria-live', 'polite' );
			slot.setAttribute( 'data-qw-mode', mode );
			slot.qwWindow = dialog;
			body.appendChild( slot );
			dialog.appendChild( head );
			dialog.appendChild( body );
			// inside the block: the window takes its colours
			root.appendChild( dialog );
			dialog.addEventListener( 'close', function () {
				var frame = slot.querySelector( 'iframe.qw-frame' );
				if ( frame && frame.contentWindow ) {
					frame.contentWindow.postMessage( { type: 'qwissit:stop' }, '*' );
				}
				dialog.remove();
				// a list of courses around it shows the new progress
				root.dispatchEvent( new CustomEvent( 'qwissit:window-closed', { bubbles: true } ) );
				if ( origin && origin.isConnected ) {
					loadPane( origin.closest( '[data-qw-pane]' ), origin.getAttribute( 'data-qw-mode' ) || '' );
				}
			} );
			if ( typeof dialog.showModal === 'function' ) {
				dialog.showModal();
			} else {
				dialog.setAttribute( 'open', '' );
			}
			return slot;
		}

		/**
		 * Start a round in a window (inside the click: sounds, see audioUnlock).
		 *
		 * @param {string} mode
		 * @param {HTMLElement|null} origin
		 */
		function startInWindow( mode, origin ) {
			audioUnlock();
			var slot = windowFor( mode, origin );
			call( 'start', { mode: mode } )
				.then( function ( next ) {
					show( slot, next );
				} )
				.catch( function () {
					slot.qwWindow.close();
				} );
		}

		/**
		 * Show an answer of pane or start in the slot of its pane.
		 *
		 * @param {HTMLElement} slot
		 * @param {Object} answer
		 */
		/**
		 * An X above a frame of the player: closes it (after the round, also once the picture is finished).
		 *
		 * @param {HTMLElement} before the frame or the box it stands in
		 * @param {Function} onClose
		 */
		function closer( before, onClose ) {
			if ( before.previousElementSibling && before.previousElementSibling.classList.contains( 'qw-closebar' ) ) {
				return;
			}
			var bar = document.createElement( 'div' );
			bar.className = 'qw-closebar';
			var button = document.createElement( 'button' );
			button.type = 'button';
			button.className = 'qw-x';
			button.setAttribute( 'aria-label', config.close || 'Close' );
			button.title = config.close || 'Close';
			button.textContent = '\u00d7';
			button.addEventListener( 'click', onClose );
			bar.appendChild( button );
			before.parentNode.insertBefore( bar, before );
		}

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
					if ( windowed && ! slot.qwWindow ) {
						startInWindow( button.getAttribute( 'data-qw-start' ), slot );
						return;
					}
					// inside this click: sounds for the start of the round (see audioUnlock)
					audioUnlock();
					button.disabled = true;
					slot.setAttribute( 'data-qw-mode', button.getAttribute( 'data-qw-start' ) );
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
			if ( windowed && ! slot.qwWindow && ! answer.review ) {
				// a round still running: it goes on in the window, the page offers to open it
				slot.textContent = '';
				var box = document.createElement( 'div' );
				box.className = 'qw-continue';
				var go = document.createElement( 'button' );
				go.type = 'button';
				go.className = 'qw-go';
				go.setAttribute( 'aria-haspopup', 'dialog' );
				go.textContent = config.continue || 'Continue the round';
				go.addEventListener( 'click', function () {
					audioUnlock();
					show( windowFor( slot.getAttribute( 'data-qw-mode' ) || '', slot ), answer );
				} );
				box.appendChild( go );
				slot.appendChild( box );
				return;
			}
			if ( answer.review ) {
				var again = slot.querySelector( '[data-qw-review]' );
				var box = slot.querySelector( '.qw-review' );
				if ( again && box ) {
					// the button opens the animation in a dialog (it plays at once); opened anew it starts over
					// (the player gets its token once, so the frame stays loaded and is asked to play again)
					var loaded = false;
					again.setAttribute( 'aria-haspopup', 'dialog' );
					again.addEventListener( 'click', function () {
						if ( typeof box.showModal === 'function' ) {
							box.showModal();
						} else {
							box.setAttribute( 'open', '' );
						}
						var x = box.querySelector( '.qw-x' );
						if ( x ) {
							x.focus();
						}
						if ( loaded ) {
							frame.contentWindow.postMessage( { type: 'qwissit:replay' }, '*' );
							return;
						}
						loaded = true;
						listen( frame );
						frame.addEventListener( 'load', function () {
							if ( typeof answer.passed === 'boolean' ) {
								frame.contentWindow.postMessage( { type: 'qwissit:passed', passed: answer.passed }, '*' );
							}
						} );
						// closed (X or Escape): the finale and its sound stop at once
						box.addEventListener( 'close', function () {
							frame.contentWindow.postMessage( { type: 'qwissit:stop' }, '*' );
							again.focus();
						} );
						closer( frame, function () {
							if ( typeof box.close === 'function' ) {
								box.close();
							} else {
								box.removeAttribute( 'open' );
								frame.contentWindow.postMessage( { type: 'qwissit:stop' }, '*' );
								again.focus();
							}
						} );
						box.querySelector( '.qw-x' ).focus();
						fill( frame, answer.play, accented( { token: answer.token, theme: 'light', review: '1', bg: 'transparent' } ) );
					} );
				}
				return;
			}
			var submitted = false;
			var reported = null;
			var ready = false;
			var finaleDone = false;
			var timer = 0;
			var gone = false;
			var back = function () {
				if ( gone || ! frame.isConnected ) {
					return;
				}
				gone = true;
				clearTimeout( timer );
				var mode = slot.getAttribute( 'data-qw-mode' );
				call( 'pane', mode ? { mode: mode } : {} )
					.then( function ( next ) {
						show( slot, next );
					} )
					.catch( function () {
						gone = false;
					} );
			};
			var later = function () {
				clearTimeout( timer );
				timer = setTimeout( back, 4000 );
			};
			// what this page does for the player: dialogs, and sounds while the player may not play them yet
			var hello = function () {
				frame.contentWindow.postMessage( { type: 'qwissit:host', dialogs: true, sound: audioReady() }, '*' );
			};
			frame.addEventListener( 'load', hello );
			listen( frame, {
				'qwissit:sound': audioPlay,
				'qwissit:report': function ( data ) {
					if ( data.texts && typeof data.texts === 'object' ) {
						reported = reportDialog( slot, frame, data.texts, config.close );
					}
				},
				'qwissit:report-done': function ( data ) {
					if ( reported ) {
						reported( data );
					}
				},
				'qwissit:notice': function ( data ) {
					if ( typeof data.text === 'string' && data.text ) {
						notice( slot, data.text, config.close );
					}
				},
				'qwissit:close': back,
				'qwissit:finale': function () {
					finaleDone = true;
					if ( ready ) {
						later();
					}
				},
				'qwissit:replaying': function () {
					finaleDone = false;
					clearTimeout( timer );
				},
				'qwissit:result': function ( data ) {
					if ( submitted || typeof data.result !== 'string' ) {
						return;
					}
					submitted = true;
					// preview: an editor played, nothing is saved on purpose (the player says so instead of an error)
					var reply = function ( ok, preview, passed ) {
						frame.contentWindow.postMessage( { type: 'qwissit:saved', ok: ok, preview: !! preview, passed: typeof passed === 'boolean' ? passed : null, closable: true }, '*' );
						// the round is over: the player shows an X beside its sound switch; it and the end of the
						// finale lead back to the finished screen (picture and result side by side)
						ready = true;
						if ( finaleDone ) {
							later();
						}
					};
					call( 'result', { token: data.result } )
						.then( function ( result ) {
							reply( !! result.saved, result.preview, result.passed );
							var line = slot.querySelector( '.qw-saved' );
							// saved: the player says so itself; the line only for a problem (nothing moves when all is well)
							if ( line && result.message && ! result.saved ) {
								line.textContent = result.message;
								line.hidden = false;
							}
						} )
						.catch( function () {
							reply( false );
						} );
				},
			} ).hello = hello;
			fill( frame, answer.play, accented( { token: answer.token, theme: 'light' } ) );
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
			if ( mode ) {
				slot.setAttribute( 'data-qw-mode', mode );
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
		// display "Buttons": each button starts the round of its level in a window
		root.querySelectorAll( '[data-qw-go]' ).forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				startInWindow( button.getAttribute( 'data-qw-go' ), null );
			} );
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
					var trial = false;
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
						// the row names its circles: the trial round, or the levels of the course; Extra once played
						var own = ( row.getAttribute( 'data-qw-levels' ) || 'easy,medium,hard' ).split( ',' ).filter( Boolean );
						trial = own[ 0 ] === 'trial';
						var shown = trial ? own : levels.filter( function ( level ) {
							return own.indexOf( level ) !== -1 || ( level === 'extra' && best.extra !== undefined );
						} );
						if ( ! shown.length ) {
							shown = levels.slice( 0, 3 );
						}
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
					if ( line && labels.sum && ! trial && Object.keys( courses ).length ) {
						line.textContent = labels.sum.replace( '%1$d', passed ).replace( '%2$d', count );
					}
				} )
				.catch( function () {} );
		}

		/** Show the list, or the course named in the address. */
		function route() {
			var hash = window.location.hash.slice( 1 );
			var which = hash.indexOf( prefix + '-' ) === 0 ? hash.slice( prefix.length + 1 ) : '';
			// rows with buttons (display "Buttons") start their rounds themselves and open no course here
			if ( ! /^([1-9][0-9]*|exam)$/.test( which ) || ! root.querySelector( 'button[data-qw-course="' + which + '"]' ) ) {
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
					// Learning page of an own set: its content elements came with the page (TYPO3 only).
					slot.querySelectorAll( '[data-qw-learn-from]' ).forEach( function ( box ) {
						var source = root.querySelector( 'template[data-qw-learn="' + box.getAttribute( 'data-qw-learn-from' ) + '"]' );
						if ( source ) {
							box.appendChild( source.content.cloneNode( true ) );
						}
					} );
					var inner = slot.querySelector( '.qw-block[data-qwissit]' );
					if ( inner ) {
						Block( inner );
					}
				} )
				.catch( function ( error ) {
					slot.textContent = error.message;
				} );
		}

		root.addEventListener( 'qwissit:window-closed', overview );
		root.querySelectorAll( 'button[data-qw-course]' ).forEach( function ( row ) {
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
