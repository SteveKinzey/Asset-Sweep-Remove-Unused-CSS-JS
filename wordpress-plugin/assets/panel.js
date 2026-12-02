/**
 * Asset Sweep front-end panel (administrators only).
 *
 * Lists every stylesheet and script the current page loads, measures how
 * much of each stylesheet the page actually uses, and saves unload rules.
 */
( function () {
	'use strict';

	var data = null;
	var panel = null;
	var pending = {};
	var els = {};
	var UNLOAD_ACTIONS = [ 'here', 'type', 'everywhere', 'except_here' ];

	function fill( template ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var next = 0;
		return String( template ).replace( /%(?:(\d+)\$)?s/g, function ( match, index ) {
			var value = index ? args[ parseInt( index, 10 ) - 1 ] : args[ next++ ];
			return undefined === value ? '' : value;
		} ).replace( /%%/g, '%' );
	}

	function formatBytes( bytes ) {
		if ( bytes < 1024 ) {
			return bytes + ' B';
		}
		if ( bytes < 1048576 ) {
			return ( bytes / 1024 ).toFixed( 1 ) + ' KB';
		}
		return ( bytes / 1048576 ).toFixed( 2 ) + ' MB';
	}

	function el( tag, className, text ) {
		var node = document.createElement( tag );
		if ( className ) {
			node.className = className;
		}
		if ( undefined !== text && null !== text ) {
			node.textContent = text;
		}
		return node;
	}

	function weight( asset ) {
		return ( asset.size || 0 ) + ( asset.inline || 0 );
	}

	function sizeLabel( asset ) {
		if ( null !== asset.size ) {
			return formatBytes( asset.size ) + ( asset.inline ? ' + ' + formatBytes( asset.inline ) + ' ' + data.i18n.inline : '' );
		}
		if ( asset.inline ) {
			return formatBytes( asset.inline ) + ' ' + data.i18n.inline;
		}
		return data.i18n.unknownSize;
	}

	function summarise() {
		var loaded = { count: 0, bytes: 0 };
		var unloaded = { count: 0, bytes: 0 };
		[ 'style', 'script' ].forEach( function ( type ) {
			data.assets[ type ].forEach( function ( asset ) {
				var bucket = asset.unloaded ? unloaded : loaded;
				bucket.count++;
				bucket.bytes += weight( asset );
			} );
		} );
		var text = fill( data.i18n.loaded, loaded.count, formatBytes( loaded.bytes ) );
		if ( unloaded.count ) {
			text += ' · ' + fill( data.i18n.unloaded, unloaded.count, formatBytes( unloaded.bytes ) );
		}
		return text;
	}

	function buildSelect( type, asset, warn ) {
		var select = el( 'select', 'asw-select' );
		var options = [ [ 'reset', data.i18n.optReset ] ];
		if ( data.context ) {
			options.push( [ 'here', data.i18n.optHere ] );
		}
		if ( data.typeContext ) {
			options.push( [ 'type', fill( data.i18n.optType, data.typeLabel ) ] );
		}
		options.push( [ 'everywhere', data.i18n.optAll ] );
		if ( data.context ) {
			options.push( [ 'except_here', data.i18n.optExcept ] );
			if ( 'reset' !== asset.state && 'elsewhere' !== asset.state && 'except_here' !== asset.state ) {
				options.push( [ 'keep_here', data.i18n.optKeep ] );
			}
		}
		if ( 'custom' === asset.state ) {
			options.push( [ 'custom', data.i18n.optCustom ] );
		}
		if ( 'elsewhere' === asset.state ) {
			options.push( [ 'elsewhere', data.i18n.optElsewhere ] );
		}
		options.forEach( function ( pair ) {
			var option = el( 'option', '', pair[ 1 ] );
			option.value = pair[ 0 ];
			if ( pair[ 0 ] === asset.state ) {
				option.selected = true;
			}
			select.appendChild( option );
		} );
		select.setAttribute( 'aria-label', asset.handle );
		select.addEventListener( 'change', function () {
			var key = type + '|' + asset.handle;
			var action = select.value;
			if ( action === asset.state || 'custom' === action || 'elsewhere' === action ) {
				delete pending[ key ];
			} else {
				pending[ key ] = { type: type, handle: asset.handle, action: action };
			}
			var risky = -1 !== UNLOAD_ACTIONS.indexOf( action ) && asset.requiredBy.length;
			warn.textContent = risky ? fill( data.i18n.depWarning, asset.requiredBy.join( ', ' ) ) : '';
			warn.hidden = ! risky;
			updateSaveState();
		} );
		return select;
	}

	function buildRow( type, asset ) {
		var row = el( 'div', 'asw-row' + ( asset.unloaded ? ' asw-unloaded' : '' ) );
		var main = el( 'div', 'asw-main' );
		var head = el( 'div', 'asw-head' );
		var name = el( 'strong', 'asw-handle', asset.handle );
		if ( asset.url ) {
			name.title = asset.url;
		}
		head.appendChild( name );
		head.appendChild( el( 'span', 'asw-size', sizeLabel( asset ) ) );
		main.appendChild( head );

		var meta = asset.origin;
		if ( asset.requiredBy.length ) {
			meta += ' · ' + fill( data.i18n.requiredBy, asset.requiredBy.join( ', ' ) );
		}
		main.appendChild( el( 'div', 'asw-meta', meta ) );
		if ( asset.rule ) {
			main.appendChild( el( 'div', 'asw-meta asw-rule', asset.rule ) );
		}

		var usage = el( 'div', 'asw-usage' );
		usage.hidden = true;
		asset.usageEl = usage;
		main.appendChild( usage );

		var warn = el( 'div', 'asw-warn' );
		warn.hidden = true;
		main.appendChild( warn );
		row.appendChild( main );

		if ( asset.unloaded && 'setting' === asset.reason && 'reset' === asset.state ) {
			row.appendChild( el( 'span', 'asw-fixed', data.i18n.bySetting ) );
		} else {
			row.appendChild( buildSelect( type, asset, warn ) );
		}
		return row;
	}

	function buildList( type ) {
		var list = el( 'div', 'asw-list' );
		data.assets[ type ].slice().sort( function ( a, b ) {
			return weight( b ) - weight( a );
		} ).forEach( function ( asset ) {
			list.appendChild( buildRow( type, asset ) );
		} );
		return list;
	}

	function updateSaveState() {
		var count = Object.keys( pending ).length;
		els.save.disabled = ! count;
		els.status.textContent = count ? fill( data.i18n.pending, count ) : '';
	}

	/* ---- CSS usage scan ------------------------------------------------ */

	var IGNORED_PSEUDO = /::?(?:before|after|first-line|first-letter|selection|placeholder|marker|backdrop|file-selector-button|-webkit-[\w-]+|-moz-[\w-]+|-ms-[\w-]+)|:(?:hover|focus-within|focus-visible|focus|active|visited|link|any-link|checked|disabled|enabled|target|placeholder-shown|invalid|valid|required|optional|read-only|read-write|indeterminate|default|autofill|open|fullscreen)(?![\w-])/gi;

	function selectorMatches( selectorText ) {
		var selector = selectorText.replace( IGNORED_PSEUDO, '' );
		try {
			return null !== document.querySelector( selector );
		} catch ( error ) {
			// A selector we cannot evaluate is counted as used, to stay safe.
			return true;
		}
	}

	function countRules( rules, totals ) {
		for ( var i = 0; i < rules.length; i++ ) {
			var rule = rules[ i ];
			if ( 'CSSFontFaceRule' === rule.constructor.name ) {
				totals.fonts++;
			}
			if ( rule.selectorText ) {
				totals.total++;
				if ( panel && rule.selectorText.indexOf( 'asset-sweep-panel' ) !== -1 ) {
					totals.used++;
				} else if ( selectorMatches( rule.selectorText ) ) {
					totals.used++;
				}
			}
			if ( rule.cssRules && rule.cssRules.length && ! rule.selectorText ) {
				countRules( rule.cssRules, totals );
			}
		}
	}

	function findStyleElement( handle ) {
		return document.getElementById( handle + '-css' ) || document.getElementById( handle + '-inline-css' );
	}

	function scan() {
		var missing = 0;
		data.assets.style.forEach( function ( asset ) {
			if ( asset.unloaded || ! asset.usageEl ) {
				return;
			}
			var node = findStyleElement( asset.handle );
			var text;
			var className = 'asw-usage';
			if ( ! node || ! node.sheet ) {
				text = data.i18n.usageMissing;
				if ( asset.url ) {
					missing++;
				}
			} else {
				var rules = null;
				try {
					rules = node.sheet.cssRules;
				} catch ( error ) {
					rules = null;
				}
				if ( ! rules ) {
					text = data.i18n.usageBlocked;
				} else {
					var totals = { total: 0, used: 0, fonts: 0 };
					countRules( rules, totals );
					if ( ! totals.total ) {
						text = totals.fonts ? data.i18n.usageFonts : data.i18n.usageEmpty;
					} else if ( ! totals.used && totals.fonts ) {
						text = data.i18n.usageNoneFonts;
						className += ' asw-usage-low';
					} else if ( ! totals.used ) {
						text = data.i18n.usageNone;
						className += ' asw-usage-none';
					} else {
						var percent = Math.max( 1, Math.round( ( totals.used / totals.total ) * 100 ) );
						text = fill( data.i18n.usage, percent, totals.used, totals.total );
						if ( percent < 10 ) {
							className += ' asw-usage-low';
						}
					}
				}
			}
			asset.usageEl.className = className;
			asset.usageEl.textContent = text;
			asset.usageEl.hidden = false;
		} );

		els.scanNote.hidden = false;
		if ( missing && 'raw' !== data.flag ) {
			els.rawHint.hidden = false;
		}
	}

	/* ---- Saving -------------------------------------------------------- */

	function save() {
		var changes = Object.keys( pending ).map( function ( key ) {
			return pending[ key ];
		} );
		if ( ! changes.length ) {
			return;
		}
		els.save.disabled = true;
		els.status.textContent = data.i18n.saving;
		window.fetch( data.restUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': data.nonce },
			body: JSON.stringify( { changes: changes, context: data.context, typeContext: data.typeContext } )
		} ).then( function ( response ) {
			if ( ! response.ok ) {
				return response.json().catch( function () {
					return {};
				} ).then( function ( body ) {
					throw new Error( body && body.message ? body.message : '' );
				} );
			}
			return response.json().catch( function () {
				return {};
			} ).then( function ( body ) {
				if ( body && body.skipped && body.skipped.length ) {
					// Some changes were saved and some refused: say which,
					// and let the user reload when they have read it.
					// The panel still shows the state from before the save, so
					// lock it until the page is reloaded.
					pending = {};
					Array.prototype.forEach.call( panel.querySelectorAll( 'select' ), function ( select ) {
						select.disabled = true;
					} );
					els.save.disabled = true;
					els.status.textContent = fill( data.i18n.savedPartial, body.skipped.join( ', ' ) );
					return;
				}
				window.location.hash = 'asset-sweep';
				window.location.reload();
			} );
		} ).catch( function ( error ) {
			els.status.textContent = error && error.message ? error.message : data.i18n.saveFailed;
			els.save.disabled = false;
		} );
	}

	/* ---- Panel --------------------------------------------------------- */

	function rawUrl() {
		var url = new URL( window.location.href );
		url.searchParams.set( 'asset-sweep', 'raw' );
		url.hash = 'asset-sweep';
		return url.toString();
	}

	function notice( text, className ) {
		return el( 'div', 'asw-notice' + ( className ? ' ' + className : '' ), text );
	}

	function build() {
		panel = el( 'div' );
		panel.id = 'asset-sweep-panel';
		panel.setAttribute( 'role', 'dialog' );
		panel.setAttribute( 'aria-label', data.i18n.title );
		panel.hidden = true;

		var header = el( 'div', 'asw-header' );
		var titles = el( 'div', 'asw-titles' );
		titles.appendChild( el( 'div', 'asw-title', data.i18n.title ) );
		if ( data.contextLabel ) {
			titles.appendChild( el( 'div', 'asw-sub', fill( data.i18n.viewing, data.contextLabel ) ) );
		}
		titles.appendChild( el( 'div', 'asw-sub', summarise() ) );
		header.appendChild( titles );
		var close = el( 'button', 'asw-close', '×' );
		close.type = 'button';
		close.setAttribute( 'aria-label', data.i18n.close );
		close.addEventListener( 'click', toggle );
		header.appendChild( close );
		panel.appendChild( header );

		if ( 'off' === data.flag ) {
			panel.appendChild( notice( data.i18n.bypassed, 'asw-notice-warn' ) );
		} else if ( data.testMode ) {
			panel.appendChild( notice( data.i18n.testMode ) );
		}

		var bar = el( 'div', 'asw-bar' );
		var scanButton = el( 'button', 'asw-button', data.i18n.scan );
		scanButton.type = 'button';
		scanButton.addEventListener( 'click', scan );
		bar.appendChild( scanButton );
		els.save = el( 'button', 'asw-button asw-primary', data.i18n.save );
		els.save.type = 'button';
		els.save.disabled = true;
		els.save.addEventListener( 'click', save );
		bar.appendChild( els.save );
		els.status = el( 'span', 'asw-status' );
		els.status.setAttribute( 'aria-live', 'polite' );
		bar.appendChild( els.status );
		var settings = el( 'a', 'asw-link', data.i18n.settings );
		settings.href = data.settingsUrl;
		bar.appendChild( settings );
		panel.appendChild( bar );

		els.scanNote = notice( data.i18n.scanNote );
		els.scanNote.hidden = true;
		panel.appendChild( els.scanNote );

		els.rawHint = notice( data.i18n.rawHint + ' ', 'asw-notice-warn' );
		var rawLink = el( 'a', 'asw-link', data.i18n.rawLink );
		rawLink.href = rawUrl();
		els.rawHint.appendChild( rawLink );
		els.rawHint.hidden = true;
		panel.appendChild( els.rawHint );

		var body = el( 'div', 'asw-body' );
		[ [ 'style', data.i18n.styles ], [ 'script', data.i18n.scripts ] ].forEach( function ( section ) {
			body.appendChild( el( 'h2', 'asw-section', section[ 1 ] + ' (' + data.assets[ section[ 0 ] ].length + ')' ) );
			body.appendChild( buildList( section[ 0 ] ) );
		} );
		panel.appendChild( body );

		document.body.appendChild( panel );
	}

	function toggle( event ) {
		if ( event ) {
			event.preventDefault();
		}
		if ( ! panel ) {
			build();
		}
		panel.hidden = ! panel.hidden;
	}

	function init() {
		var source = document.getElementById( 'asset-sweep-data' );
		if ( ! source ) {
			return;
		}
		// WordPress 6.4 wraps inline script contents in JavaScript CDATA
		// comments on themes without HTML5 script support, even for JSON.
		var json = source.textContent
			.replace( /^\s*\/\*\s*<!\[CDATA\[\s*\*\/\s*/, '' )
			.replace( /\s*\/\*\s*\]\]>\s*\*\/\s*$/, '' );
		try {
			data = JSON.parse( json );
		} catch ( error ) {
			return;
		}

		var trigger = document.querySelector( '#wp-admin-bar-asset-sweep > a' );
		if ( ! trigger ) {
			trigger = el( 'button', '', data.i18n.title );
			trigger.type = 'button';
			trigger.id = 'asset-sweep-launcher';
			document.body.appendChild( trigger );
		}
		trigger.addEventListener( 'click', toggle );
		document.addEventListener( 'keydown', function ( event ) {
			if ( 'Escape' === event.key && panel && ! panel.hidden ) {
				panel.hidden = true;
			}
		} );

		if ( '#asset-sweep' === window.location.hash ) {
			toggle();
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
