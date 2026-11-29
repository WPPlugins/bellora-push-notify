( function () {
	'use strict';

	function $( sel, root ) { return ( root || document ).querySelector( sel ); }
	function $$( sel, root ) { return Array.prototype.slice.call( ( root || document ).querySelectorAll( sel ) ); }


	/* Instant tab switching: every tab is already in the page, so this only
	   shows one panel and hides the rest. No reload, no waiting. */
	var tabLinks = $$( '[data-wppn-tab]' );
	var panels = $$( '[data-wppn-panel]' );
	function showTab( slug, mode ) {
		var found = false;
		tabLinks.forEach( function ( a ) {
			var on = a.getAttribute( 'data-wppn-tab' ) === slug;
			a.classList.toggle( 'is-active', on );
			a.setAttribute( 'aria-selected', on ? 'true' : 'false' );
			found = found || on;
		} );
		if ( ! found ) { return false; }
		panels.forEach( function ( p ) { p.hidden = p.getAttribute( 'data-wppn-panel' ) !== slug; } );
		var flash = $( '.wppn-flash' );
		if ( flash && mode ) { flash.style.display = 'none'; }
		if ( mode ) {
			var url = new URL( window.location.href );
			url.searchParams.set( 'tab', slug );
			url.searchParams.delete( 'paged' );
			url.searchParams.delete( 'reuse' );
			url.searchParams.delete( 'edit' );
			if ( 'push' === mode ) { history.pushState( { wppnTab: slug }, '', url.toString() ); }
		}
		return true;
	}
	tabLinks.forEach( function ( a ) {
		a.addEventListener( 'click', function ( e ) {
			if ( e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0 ) { return; }
			e.preventDefault();
			showTab( a.getAttribute( 'data-wppn-tab' ), 'push' );
		} );
	} );
	window.addEventListener( 'popstate', function () {
		var slug = new URL( window.location.href ).searchParams.get( 'tab' ) || 'dashboard';
		showTab( slug, 'pop' );
	} );

	/* Dashboard: "Use sample text" on a design card fills the text boxes with that design's sample copy. */
	document.addEventListener( 'click', function ( e ) {
		var b = e.target && e.target.closest ? e.target.closest( '.wppn-use-sample' ) : null;
		if ( ! b ) { return; }
		e.preventDefault();
		e.stopPropagation();
		var map = { modal_title: 'title', modal_body: 'body', modal_allow_label: 'allow', modal_later_label: 'later', reward_badge: 'badge' };
		Object.keys( map ).forEach( function ( name ) {
			var attr = 'data-' + map[ name ];
			var el = $( '[name="' + name + '"]' );
			if ( el && b.hasAttribute( attr ) ) {
				el.value = b.getAttribute( attr );
				el.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			}
		} );
		var card = b.closest( '.wppn-dcard' );
		var radio = card ? $( 'input[name="popup_design"]', card ) : null;
		if ( radio ) {
			radio.checked = true;
			radio.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		}
		b.textContent = 'Filled. Click Save to apply';
		setTimeout( function () { b.textContent = 'Use sample text'; }, 3500 );
	}, true );

	/* Dashboard: popup design picker, accent colour, pixel readouts. */
	$$( '.wppn-dcard' ).forEach( function ( card ) {
		var inp = $( 'input[name="popup_design"]', card );
		if ( ! inp ) { return; }
		inp.addEventListener( 'change', function () {
			$$( '.wppn-dcard' ).forEach( function ( c ) {
				var ci = $( 'input[name="popup_design"]', c );
				c.classList.toggle( 'is-selected', !! ( ci && ci.checked ) );
			} );
		} );
	} );
	var accent = $( '#wppn_popup_accent' );
	if ( accent ) {
		accent.addEventListener( 'input', function () {
			var grid = $( '#wppn-preview-grid' );
			if ( grid ) { grid.style.setProperty( '--wppn-accent', accent.value ); }
			var hex = $( '#wppn-accent-hex' );
			if ( hex ) { hex.textContent = accent.value; }
			var dot = $( '#wppn-bell-dot' );
			if ( dot ) { dot.style.background = accent.value; }
		} );
	}
	/* Dashboard: logo choice and "Customize" values update the previews as you type. */
	var CU = [ [ 'bg', '--wppn-cu-bg', '' ], [ 'title', '--wppn-cu-title', '' ], [ 'body', '--wppn-cu-body', '' ], [ 'tsize', '--wppn-cu-tsize', 'px' ], [ 'bsize', '--wppn-cu-bsize', 'px' ], [ 'bell', '--wppn-cu-bell', '' ], [ 'bellbg', '--wppn-cu-bellbg', '' ], [ 'bellsize', '--wppn-cu-bellsize', 'px' ] ];
	function refreshPreviewLook() {
		var master = $( '#wppn_style_custom' );
		var on = master && master.checked;
		var modeEl = $( 'input[name="logo_mode"]:checked' );
		var mode = modeEl ? modeEl.value : 'show';
		$$( '.wppn-pv' ).forEach( function ( pv ) {
			pv.classList.toggle( 'wppn-logo-transparent', 'transparent' === mode );
			pv.classList.toggle( 'wppn-logo-none', 'hide' === mode );
			$$( '.wppn-modal', pv ).forEach( function ( m ) {
				var logo = $( '.wppn-modal-logo', m );
				if ( logo ) { logo.style.display = 'hide' === mode ? 'none' : ''; }
				m.classList.toggle( 'wppn-no-logo', 'hide' === mode || '1' === m.getAttribute( 'data-nologo' ) );
			} );
			CU.forEach( function ( f ) {
				var inp = $( '[data-cu="' + f[ 0 ] + '"]' );
				var has = on && inp && inp.value;
				pv.classList.toggle( 'wppn-cu-' + f[ 0 ], !! has );
				if ( has ) { pv.style.setProperty( f[ 1 ], inp.value + f[ 2 ] ); } else { pv.style.removeProperty( f[ 1 ] ); }
			} );
		} );
	}
	$$( '#wppn_style_custom, input[name="logo_mode"], [data-cu]' ).forEach( function ( el ) {
		el.addEventListener( 'input', refreshPreviewLook );
		el.addEventListener( 'change', refreshPreviewLook );
	} );
	refreshPreviewLook();
	$$( '[data-pv-mode]' ).forEach( function ( b ) {
		b.addEventListener( 'click', function () {
			var mobile = 'mobile' === b.getAttribute( 'data-pv-mode' );
			var grid = $( '#wppn-preview-grid' );
			if ( grid ) { grid.classList.toggle( 'is-mobile', mobile ); }
			$$( '[data-pv-mode]' ).forEach( function ( x ) { x.classList.toggle( 'is-on', x === b ); } );
		} );
	} );
	$$( 'input[data-px-out]' ).forEach( function ( inp ) {
		function update() {
			var out = document.getElementById( inp.getAttribute( 'data-px-out' ) );
			var min = parseInt( inp.min, 10 ) || 0, max = parseInt( inp.max, 10 ) || 9999;
			var px = parseInt( inp.value, 10 );
			var ok = ! isNaN( px ) && px >= min && px <= max;
			inp.classList.toggle( 'wppn-invalid', ! ok );
			if ( ! ok ) {
				if ( out ) { out.textContent = 'Use ' + min + ' to ' + max + ' px'; }
				return;
			}
			if ( out ) { out.textContent = px + ( 'wppn-bell-px' === out.id ? ' px bell' : ' px wide' ); }
			if ( 'wppn_bell_size' === inp.id ) {
				var dot = $( '#wppn-bell-dot' );
				if ( dot ) {
					dot.style.width = px + 'px';
					dot.style.height = px + 'px';
					var ic = $( '.dashicons', dot );
					if ( ic ) { ic.style.fontSize = Math.round( px * 0.5 ) + 'px'; }
				}
			}
		}
		inp.addEventListener( 'input', update );
		inp.addEventListener( 'change', update );
	} );
	$$( '[data-reset]' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var inp = document.getElementById( btn.getAttribute( 'data-reset' ) );
			if ( ! inp ) { return; }
			inp.value = inp.getAttribute( 'data-default' ) || '';
			inp.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		} );
	} );

	/* Confirm before anything marked data-confirm (links and forms). */
	document.addEventListener( 'click', function ( e ) {
		var el = e.target.closest ? e.target.closest( 'a[data-confirm]' ) : null;
		if ( el && ! window.confirm( el.getAttribute( 'data-confirm' ) ) ) {
			e.preventDefault();
		}
	} );
	$$( 'form[data-confirm]' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function ( e ) {
			if ( ! window.confirm( form.getAttribute( 'data-confirm' ) ) ) {
				e.preventDefault();
			}
		} );
	} );

	/* WordPress media library for "Upload an image" buttons. */
	$$( '.wppn-upload' ).forEach( function ( btn ) {
		var frame = null;
		btn.addEventListener( 'click', function ( e ) {
			e.preventDefault();
			if ( ! window.wp || ! wp.media ) { return; }
			if ( ! frame ) {
				frame = wp.media( { title: 'Choose an image', button: { text: 'Use this image' }, library: { type: 'image' }, multiple: false } );
				frame.on( 'select', function () {
					var att = frame.state().get( 'selection' ).first().toJSON();
					var input = document.getElementById( btn.getAttribute( 'data-target' ) );
					if ( input && att.url ) {
						input.value = att.url;
						input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
					}
				} );
			}
			frame.open();
		} );
	} );

	/* Campaigns: select all + bulk delete button. */
	var checkAll = $( '#wppn-check-all' );
	var bulkBtn = $( '#wppn-bulk-delete' );
	if ( checkAll && bulkBtn ) {
		var boxes = function () { return $$( 'input[name="campaign_ids[]"]' ); };
		var refresh = function () {
			var any = boxes().some( function ( b ) { return b.checked; } );
			bulkBtn.disabled = ! any;
		};
		checkAll.addEventListener( 'change', function () {
			boxes().forEach( function ( b ) { b.checked = checkAll.checked; } );
			refresh();
		} );
		boxes().forEach( function ( b ) { b.addEventListener( 'change', refresh ); } );
	}

	/* Notification tab: live preview of the title and message. */
	var form = $( '#wppn-send-form' );
	if ( ! form ) { return; }

	var preview = $( '#wppn-preview' );
	var title = $( '#wppn_title' );
	var body = $( '#wppn_body' );

	function applyPreview() {
		if ( ! preview || ! title || ! body ) { return; }
		var t = $( '[data-preview="title"]', preview );
		var b = $( '[data-preview="body"]', preview );
		t.textContent = title.value.trim() || 'Notification Title';
		b.textContent = body.value.trim() || 'This is the content of the push notification. You can customize it based on your needs.';
	}

	[ title, body ].forEach( function ( el ) {
		if ( el ) { el.addEventListener( 'input', applyPreview ); }
	} );
	applyPreview();
}() );


/* Dashboard: every design keeps its own words; the size boxes can be cleared in one go. */
( function () {
	var dataEl = document.getElementById( 'wppn-copy-data' );
	var hidden = document.getElementById( 'wppn_design_copy' );
	var f = { t: document.getElementById( 'wppn_modal_title' ), b: document.getElementById( 'wppn_modal_body' ), a: document.getElementById( 'wppn_modal_allow_label' ), l: document.getElementById( 'wppn_modal_later_label' ) };
	if ( dataEl && hidden && f.t && f.b && f.a && f.l ) {
		var data;
		try { data = JSON.parse( dataEl.textContent ); } catch ( e ) { data = null; }
		if ( data ) {
			var keys = [ 't', 'b', 'a', 'l' ];
			var work = {};
			Object.keys( data.saved || {} ).forEach( function ( k ) { work[ k ] = Object.assign( {}, data.saved[ k ] ); } );
			var cur = String( data.current );
			var read = function () { return { t: f.t.value, b: f.b.value, a: f.a.value, l: f.l.value }; };
			var serialize = function () {
				var out = {};
				Object.keys( work ).forEach( function ( k ) {
					var d = data.defaults[ k ] || {};
					var w = work[ k ];
					if ( keys.some( function ( x ) { return ( w[ x ] || '' ) !== ( d[ x ] || '' ); } ) ) { out[ k ] = w; }
				} );
				hidden.value = JSON.stringify( out );
			};
			var store = function () { work[ cur ] = read(); serialize(); };
			var effective = function ( d ) { return Object.assign( {}, data.defaults[ d ] || {}, work[ d ] || {} ); };
			var load = function ( d ) {
				var c = effective( d );
				keys.forEach( function ( k ) { f[ k ].value = c[ k ] || ''; } );
				store();
				keys.forEach( function ( k ) { f[ k ].dispatchEvent( new Event( 'change', { bubbles: true } ) ); } );
			};
			var label = function () {
				var el = document.getElementById( 'wppn-copy-for' );
				if ( el && data.names && data.names[ cur ] ) { el.textContent = data.names[ cur ]; }
			};
			keys.forEach( function ( k ) { f[ k ].addEventListener( 'input', store ); } );
			var sync = function () {
				var r = document.querySelector( 'input[name="popup_design"]:checked' );
				var nd = r ? String( r.value ) : cur;
				if ( nd === cur ) { return; }
				store();
				cur = nd;
				load( cur );
				label();
			};
			var grid = document.getElementById( 'wppn-preview-grid' );
			if ( grid ) {
				grid.addEventListener( 'change', sync );
				grid.addEventListener( 'click', function () { setTimeout( sync, 0 ); } );
			}
			var reset = document.querySelector( '.wppn-reset-copy' );
			if ( reset ) {
				reset.addEventListener( 'click', function () {
					delete work[ cur ];
					load( cur );
				} );
			}
			serialize();
		}
	}
	var clear = document.querySelector( '.wppn-reset-sizes' );
	if ( clear ) {
		clear.addEventListener( 'click', function () {
			[ 'w', 'wm', 'minh', 'pad', 'radius', 'btn_h', 'btn_fs', 'icon', 'edge' ].forEach( function ( k ) {
				var el = document.getElementById( 'wppn_box_' + k );
				if ( el ) { el.value = ''; el.dispatchEvent( new Event( 'input', { bubbles: true } ) ); }
			} );
		} );
	}
}() );

( function () {
	'use strict';
	/* Premium features tab: filter and search. Nothing is saved or sent. */
	var root = document.querySelector( '[data-wppn-pf]' );
	if ( ! root ) { return; }
	var items = Array.prototype.slice.call( root.querySelectorAll( '.wppn-pf-item' ) );
	var chips = Array.prototype.slice.call( root.querySelectorAll( '.wppn-pf-chip' ) );
	var search = root.querySelector( '#wppn-pf-search' );
	var empty = root.querySelector( '.wppn-pf-empty' );
	var cat = 'all';

	function apply() {
		var q = ( search.value || '' ).toLowerCase().trim();
		var shown = 0;
		items.forEach( function ( li ) {
			var ok = ( 'all' === cat || li.getAttribute( 'data-cat' ) === cat ) &&
				( '' === q || li.getAttribute( 'data-text' ).indexOf( q ) !== -1 );
			li.hidden = ! ok;
			if ( ok ) { shown++; }
		} );
		empty.hidden = shown > 0;
	}
	chips.forEach( function ( c ) {
		c.addEventListener( 'click', function () {
			cat = c.getAttribute( 'data-cat' );
			chips.forEach( function ( x ) {
				var on = x === c;
				x.classList.toggle( 'is-on', on );
				x.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
			} );
			apply();
		} );
	} );
	search.addEventListener( 'input', apply );
}() );

( function () {
	var root = document.querySelector( '[data-wppn-pv]' );
	if ( ! root ) { return; }
	var chips = root.querySelectorAll( '[data-pv]' ), pops = root.querySelectorAll( '[data-pv-pop]' );
	chips.forEach( function ( c ) {
		c.addEventListener( 'click', function () {
			var k = c.getAttribute( 'data-pv' );
			chips.forEach( function ( x ) {
				x.classList.toggle( 'is-on', x === c );
				x.setAttribute( 'aria-pressed', x === c ? 'true' : 'false' );
			} );
			pops.forEach( function ( p ) { p.hidden = p.getAttribute( 'data-pv-pop' ) !== k; } );
		} );
	} );
}() );
( function () {
	var mocks = document.querySelectorAll( '.wppn-mock' );
	mocks.forEach( function ( m ) {
		m.addEventListener( 'click', function ( e ) {
			var t = e.target.closest( '.m-chip, .m-tile, .m-dot, .m-toggles label' );
			if ( ! t || ! m.contains( t ) ) { return; }
			e.preventDefault();
			var single = t.parentNode.hasAttribute( 'data-m-single' );
			if ( t.matches( '.m-toggles label' ) ) {
				t.querySelector( '.m-sw' ).classList.toggle( 'is-on' );
				return;
			}
			if ( single ) {
				Array.prototype.forEach.call( t.parentNode.children, function ( x ) { x.classList.remove( 'is-on' ); } );
				t.classList.add( 'is-on' );
				var c = t.style.getPropertyValue( '--c' );
				var pop = m.querySelector( '.m-pop' );
				if ( c && pop ) { pop.style.setProperty( '--m-c', c ); }
			} else {
				t.classList.toggle( 'is-on' );
			}
			var seg = m.querySelector( '[data-m-seg]' ), out = m.querySelector( '[data-m-count]' );
			if ( seg && out && seg.contains( t ) ) {
				var on = seg.querySelectorAll( '.is-on' ), n = 0;
				on.forEach( function ( x ) { n += parseInt( x.getAttribute( 'data-n' ), 10 ) || 0; } );
				out.textContent = on.length ? 'This campaign reaches about ' + Math.min( n, 1200 ).toLocaleString() + ' of 1,200 subscribers' : 'Nothing chosen: all 1,200 subscribers';
			}
		} );
	} );
}() );
