/* Bellora Push Notify: the Dashboard "Preview" window.
   Kept in its own file so nothing else on the admin screen can stop it working, and written so that
   other plugins' and themes' styles cannot break it: the window is moved to <body> (no parent can
   clip or trap it), clicks are handled for the whole page, and the button needs no icon font. */
( function () {
	'use strict';

	function $( sel, root ) { return ( root || document ).querySelector( sel ); }
	function $$( sel, root ) { return Array.prototype.slice.call( ( root || document ).querySelectorAll( sel ) ); }

	var pvm = null, pvmStage = null;
	var state = { card: null, design: 1, mode: 'desktop', opener: null, name: 'Popup' };
	var topDesigns = { 10: 1, 11: 1 };

	function lines( design ) {
		var start = topDesigns[ design ] ? 90 : 28, widths = [ 38, 84, 66, 76, 58, 80, 48 ], out = '';
		widths.forEach( function ( w, i ) {
			out += '<span class="wppn-pvm-line" style="top:' + ( start + ( 0 === i ? 0 : 14 + i * 18 ) ) + 'px;width:' + w + '%;' + ( 0 === i ? 'height:14px;' : '' ) + '"></span>';
		} );
		return out;
	}

	function render() {
		var pv = state.card ? $( '.wppn-pv', state.card ) : null;
		var src = pv ? $( '.wppn-modal', pv ) : null;
		pvmStage.innerHTML = '';
		if ( ! pv || ! src ) {
			var msg = document.createElement( 'p' );
			msg.className = 'description';
			msg.textContent = 'This preview could not be drawn. Reload the page and try again.';
			pvmStage.appendChild( msg );
			return;
		}
		var mobile = 'mobile' === state.mode;
		var view = document.createElement( 'div' );
		view.className = 'wppn-pvm-view' + ( 13 === state.design ? ' is-glass' : '' );
		view.innerHTML = 13 === state.design ? '' : lines( state.design );
		var ov = document.createElement( 'div' );
		ov.className = 'wppn-modal-overlay wppn-open wppn-pvm-ov' + pv.className.replace( 'wppn-pv', '' ) + ( mobile ? ' wppn-pvm-mobile' : '' );
		ov.style.cssText = pv.style.cssText;
		var grid = $( '#wppn-preview-grid' );
		var acc = grid ? grid.style.getPropertyValue( '--wppn-accent' ) : '';
		if ( acc ) { ov.style.setProperty( '--wppn-accent', acc ); }
		var wInp = $( '#wppn_popup_size' );
		var wpx = wInp ? parseInt( wInp.value, 10 ) : 0;
		if ( wpx >= 200 && wpx <= 900 ) { ov.style.setProperty( '--wppn-modal-w', wpx + 'px' ); }
		[ [ 'wppn_box_w', 'w' ], [ 'wppn_box_wm', 'wm' ], [ 'wppn_box_minh', 'minh' ], [ 'wppn_box_pad', 'pad' ], [ 'wppn_box_radius', 'radius' ], [ 'wppn_box_btn_h', 'btn-h' ], [ 'wppn_box_btn_fs', 'btn-fs' ], [ 'wppn_box_icon', 'icon' ], [ 'wppn_box_edge', 'edge' ] ].forEach( function ( pair ) {
			var inp = $( '#' + pair[ 0 ] );
			var n = inp && '' !== inp.value ? parseInt( inp.value, 10 ) : NaN;
			if ( ! isNaN( n ) && n >= 0 && ! ( 'wm' === pair[ 1 ] && ! mobile ) ) {
				ov.style.setProperty( '--wppn-box-' + pair[ 1 ], n + 'px' );
				ov.classList.add( 'wppn-has-' + pair[ 1 ] );
			}
		} );
		ov.appendChild( src.cloneNode( true ) );
		view.appendChild( ov );
		var frame = document.createElement( 'div' );
		if ( mobile ) {
			frame.className = 'wppn-pvm-phone';
			frame.appendChild( view );
		} else {
			frame.className = 'wppn-pvm-browser';
			var chrome = document.createElement( 'div' );
			chrome.className = 'wppn-pvm-chrome';
			chrome.innerHTML = '<i></i><i></i><i></i><span></span>';
			$( 'span', chrome ).textContent = window.location.hostname || 'yoursite.com';
			frame.appendChild( chrome );
			frame.appendChild( view );
		}
		pvmStage.appendChild( frame );
		$$( '[data-pvm-mode]', pvm ).forEach( function ( b ) { b.classList.toggle( 'is-on', b.getAttribute( 'data-pvm-mode' ) === state.mode ); } );
		$( '#wppn-pvm-title' ).textContent = 'Preview: ' + state.name + ( mobile ? ' on a phone' : ' on desktop' );
	}

	function open( btn ) {
		state.card = btn.closest( '.wppn-dcard' );
		state.design = parseInt( btn.getAttribute( 'data-design' ), 10 ) || 1;
		state.name = btn.getAttribute( 'data-name' ) || 'Popup';
		state.opener = btn;
		var grid = $( '#wppn-preview-grid' );
		state.mode = grid && grid.classList.contains( 'is-mobile' ) ? 'mobile' : 'desktop';
		pvm.hidden = false;
		document.body.classList.add( 'wppn-pvm-lock' );
		render();
		var closeBtn = $( '.wppn-pvm-close', pvm );
		if ( closeBtn ) { closeBtn.focus(); }
	}

	function close() {
		pvm.hidden = true;
		pvmStage.innerHTML = '';
		document.body.classList.remove( 'wppn-pvm-lock' );
		if ( state.opener && state.opener.focus ) { state.opener.focus(); }
	}

	function init() {
		pvm = $( '#wppn-pvm' );
		if ( ! pvm ) { return; }
		pvmStage = $( '#wppn-pvm-stage', pvm );
		if ( ! pvmStage ) { return; }
		if ( pvm.parentNode !== document.body ) { document.body.appendChild( pvm ); }

		document.addEventListener( 'click', function ( e ) {
			var t = e.target;
			if ( ! t || ! t.closest ) { return; }
			var btn = t.closest( '.wppn-pv-open' );
			if ( btn ) {
				e.preventDefault();
				e.stopPropagation();
				open( btn );
				return;
			}
			if ( pvm.hidden ) { return; }
			var mode = t.closest( '[data-pvm-mode]' );
			if ( mode && pvm.contains( mode ) ) {
				state.mode = mode.getAttribute( 'data-pvm-mode' );
				render();
				return;
			}
			if ( t.closest( '.wppn-pvm-close' ) || t === pvm ) { close(); }
		}, true );
		document.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key && ! pvm.hidden ) { close(); }
		} );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
