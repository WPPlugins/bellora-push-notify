( function () {
	// A JS combine/defer/delay optimization plugin can occasionally load
	// this file before (or without) the wp_localize_script() data it
	// depends on — e.g. if a buyer's caching plugin bundles scripts in an
	// order our exclude filters didn't catch. Fail loudly-but-safely
	// instead of throwing a hard "WPPN is not defined" error that could
	// break other scripts queued after this one on the page.
	if ( typeof WPPN === 'undefined' ) {
		if ( window.console && console.warn ) {
			console.warn( 'WPPN: subscribe.js loaded without its config data (WPPN is undefined) — likely a JS combine/defer/delay setting in a caching or optimization plugin. Exclude assets/js/subscribe.js from that setting.' );
		}
		return;
	}

	const swSupported   = 'serviceWorker' in navigator;
	const pushSupported = 'PushManager' in window;

	if ( ! swSupported || ! pushSupported ) {
		// Fails silently on purpose for visitors, but logs *why* so this is
		// debuggable from a browser's own devtools console instead of being
		// a total black box. The most common cause by far: the page isn't
		// on HTTPS — service workers/Push are only exposed in a secure
		// context, and browsers differ in exactly when they hide the API,
		// so this can show up on some browsers/pages and not others even on
		// the same site.
		if ( window.console && console.warn ) {
			const reasons = [];
			if ( ! window.isSecureContext ) {
				reasons.push( 'page is not a secure context (must be served over HTTPS)' );
			}
			if ( ! swSupported ) {
				reasons.push( 'navigator.serviceWorker is unavailable' );
			}
			if ( ! pushSupported ) {
				reasons.push( 'window.PushManager is unavailable' );
			}
			console.warn(
				'WPPN: no popup/button/bell will appear in this browser — ' + reasons.join( '; ' ) + '.'
			);
		}
		return;
	}

	const STORAGE_KEY = 'wppn_popup_state'; // { count: number, lastDismissedAt: epoch ms }
	const COOKIE_NAME = 'wppn_popup_state';
	const COOKIE_DAYS = 365;

	// Cookie fallback exists specifically because some privacy-hardened
	// browser configurations (Firefox Enhanced Tracking Protection Strict,
	// some hardened/kiosk profiles) partition or restrict localStorage
	// more aggressively than cookies — without this, a visitor on one of
	// those setups would see the "Later" popup re-appear on every single
	// visit, since the dismissal count/timestamp would never actually
	// persist for them. This is purely a functional/preference cookie
	// (remembers a UI choice, carries no personal data) — worth a mention
	// in your privacy policy the same way you'd disclose any "remembers
	// your preference" cookie, but it's not a tracking or marketing cookie.
	function getCookie( name ) {
		const match = document.cookie.match( new RegExp( '(?:^|; )' + name + '=([^;]*)' ) );
		return match ? decodeURIComponent( match[ 1 ] ) : null;
	}

	function setCookie( name, value, days ) {
		try {
			const expires = new Date( Date.now() + days * 24 * 60 * 60 * 1000 ).toUTCString();
			// SameSite=Lax (not Strict) deliberately: the popup can legitimately
			// be shown to a visitor arriving via an external link, and Strict
			// would drop the cookie on that top-level cross-site navigation.
			document.cookie = name + '=' + encodeURIComponent( value ) + '; expires=' + expires + '; path=/; SameSite=Lax' + ( location.protocol === 'https:' ? '; Secure' : '' );
		} catch ( err ) {
			// Some contexts (rare) throw on document.cookie writes — safe to ignore, localStorage still covers it.
		}
	}

	// Reads from both storages and reconciles them: whichever has the
	// higher dismissal count (or, tied, the more recent timestamp) wins,
	// and is written back to whichever storage was missing or behind —
	// the same self-healing idea already used elsewhere in this file for
	// subscription state, applied here to the dismissal counter instead.
	function readState() {
		let fromLocal = null;
		let fromCookie = null;
		try {
			fromLocal = JSON.parse( localStorage.getItem( STORAGE_KEY ) ) || null;
		} catch ( err ) { /* private-browsing modes sometimes block localStorage */ }
		try {
			const raw = getCookie( COOKIE_NAME );
			fromCookie = raw ? JSON.parse( raw ) : null;
		} catch ( err ) { /* malformed/blocked cookie — ignore */ }

		if ( ! fromLocal && ! fromCookie ) {
			return null;
		}
		if ( fromLocal && ! fromCookie ) {
			setCookie( COOKIE_NAME, JSON.stringify( fromLocal ), COOKIE_DAYS );
			return fromLocal;
		}
		if ( fromCookie && ! fromLocal ) {
			try {
				localStorage.setItem( STORAGE_KEY, JSON.stringify( fromCookie ) );
			} catch ( err ) { /* still fine — cookie alone is enough to function */ }
			return fromCookie;
		}
		// Both present but disagree (e.g. one storage got cleared and then
		// re-created independently at different times) — take whichever
		// reflects more dismissals, and sync the loser back up to match.
		const winner = ( fromLocal.count || 0 ) >= ( fromCookie.count || 0 ) ? fromLocal : fromCookie;
		try { localStorage.setItem( STORAGE_KEY, JSON.stringify( winner ) ); } catch ( err ) {}
		setCookie( COOKIE_NAME, JSON.stringify( winner ), COOKIE_DAYS );
		return winner;
	}

	function recordDismissal() {
		const state = readState() || { count: 0, lastDismissedAt: 0 };
		state.count++;
		state.lastDismissedAt = Date.now();
		try {
			localStorage.setItem( STORAGE_KEY, JSON.stringify( state ) );
		} catch ( err ) {
			// Private-browsing modes sometimes block localStorage — the
			// cookie write just below still covers it either way.
		}
		setCookie( COOKIE_NAME, JSON.stringify( state ), COOKIE_DAYS );
		return state;
	}

	function decided() {
		return 'Notification' in window && Notification.permission !== 'default';
	}

	function canReprompt( state ) {
		if ( ! WPPN.repromptEnabled ) return false;
		if ( state && state.count > WPPN.repromptMax ) return false; // hit the cap
		return true;
	}

	// --- Accessibility: focus trap + inert-background lock for the modal
	// and thank-you overlays ----------------------------------------------
	// `inert` (not the older overflow:hidden scroll-lock trick) removes
	// everything behind the overlay from both tab order and screen-reader
	// navigation while it's open — the correct modern way to lock a page
	// behind a dialog, not just a scroll-position hack.
	const wppnSupportsInert = 'inert' in HTMLElement.prototype;
	let wppnInertedEls = [];
	let wppnLastFocusedEl = null;

	function wppnLockBehind( overlay ) {
		wppnLastFocusedEl = document.activeElement;
		if ( wppnSupportsInert ) {
			wppnInertedEls = Array.prototype.filter.call(
				document.body.children,
				( el ) => el !== overlay && ! el.inert
			);
			wppnInertedEls.forEach( ( el ) => { el.inert = true; } );
		}
	}

	function wppnUnlockBehind() {
		wppnInertedEls.forEach( ( el ) => { el.inert = false; } );
		wppnInertedEls = [];
		if ( wppnLastFocusedEl && typeof wppnLastFocusedEl.focus === 'function' ) {
			wppnLastFocusedEl.focus();
		}
		wppnLastFocusedEl = null;
	}

	function wppnFocusables( container ) {
		return Array.prototype.filter.call(
			container.querySelectorAll( 'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])' ),
			( el ) => ! el.disabled && null !== el.offsetParent
		);
	}

	/**
	 * Keeps Tab cycling within dialogEl and routes Escape to onEscape (the
	 * same action as clicking outside / the dismiss button — Escape should
	 * never behave differently from the visible ways to close this).
	 * Returns a cleanup function to remove the listener.
	 */
	function wppnTrapFocus( dialogEl, onEscape ) {
		function handleKeydown( e ) {
			if ( 'Escape' === e.key ) {
				e.preventDefault();
				onEscape();
				return;
			}
			if ( 'Tab' !== e.key ) {
				return;
			}
			const focusables = wppnFocusables( dialogEl );
			if ( ! focusables.length ) {
				return;
			}
			const first = focusables[ 0 ];
			const last = focusables[ focusables.length - 1 ];
			if ( e.shiftKey && document.activeElement === first ) {
				e.preventDefault();
				last.focus();
			} else if ( ! e.shiftKey && document.activeElement === last ) {
				e.preventDefault();
				first.focus();
			}
		}
		document.addEventListener( 'keydown', handleKeydown );
		return function untrap() {
			document.removeEventListener( 'keydown', handleKeydown );
		};
	}

	// --- Cookie-consent-banner awareness ---------------------------------
	// Asking for push permission while an unaccepted cookie-consent banner
	// is still on screen is poor sequencing on any GDPR-relevant site (and
	// the two overlays can visually collide — both commonly use very high
	// z-index values). This can't be solved by picking a "correct" z-index,
	// since either overlay might reasonably need to win depending on the
	// site; instead, the auto-popup simply waits for a detected banner to
	// go away first. Covers the consent plugins actually common on
	// WordPress; the wait is capped so an unrecognized or never-dismissed
	// banner can't block the popup forever.
	const WPPN_COOKIE_BANNER_SELECTORS = [
		'#cmplz-cookiebanner-container [aria-hidden="false"]', // Complianz
		'.cky-consent-container',                              // CookieYes
		'#cookie-notice:not(.hidden)',                          // Cookie Notice
		'#moove_gdpr_cookie_info_bar',                          // GDPR Cookie Consent
		'#onetrust-banner-sdk',                                 // OneTrust
		'.cc-window:not(.cc-invisible)',                        // cookieconsent.js-based banners
	].join( ',' );

	function wppnCookieBannerVisible() {
		try {
			const el = document.querySelector( WPPN_COOKIE_BANNER_SELECTORS );
			return !! ( el && null !== el.offsetParent );
		} catch ( err ) {
			return false;
		}
	}

	function wppnShowAutoPopupWhenReady( attemptsLeft ) {
		if ( decided() ) {
			return;
		}
		if ( wppnCookieBannerVisible() && attemptsLeft > 0 ) {
			setTimeout( () => wppnShowAutoPopupWhenReady( attemptsLeft - 1 ), 2000 );
			return;
		}
		openModal();
	}

	// Only used for the "Allow was clicked but it didn't actually work"
	// case and the "connecting…" progress message — a real, silent
	// failure mode explained where it's used below, not decorative.
	// Module-scoped (not rebuilt each time) since there's only ever one
	// toast on screen regardless of how many times the modal is rebuilt.
	let toastTimer = null;
	function showToast( message ) {
		let toast = document.querySelector( '.wppn-toast' );
		if ( ! toast ) {
			toast = document.createElement( 'div' );
			toast.className = 'wppn-toast';
			toast.setAttribute( 'role', 'status' );
			toast.setAttribute( 'aria-live', 'polite' );
			document.body.appendChild( toast );
		}
		toast.textContent = message;
		void toast.offsetWidth;
		toast.classList.add( 'wppn-open' );

		clearTimeout( toastTimer );
		toastTimer = setTimeout( () => toast.classList.remove( 'wppn-open' ), 6000 );
	}

	function hideToast() {
		const toast = document.querySelector( '.wppn-toast' );
		if ( toast ) {
			toast.classList.remove( 'wppn-open' );
		}
		clearTimeout( toastTimer );
	}

	function urlBase64ToUint8Array( base64String ) {
		const padding = '='.repeat( ( 4 - ( base64String.length % 4 ) ) % 4 );
		const base64 = ( base64String + padding ).replace( /-/g, '+' ).replace( /_/g, '/' );
		const rawData = atob( base64 );
		return Uint8Array.from( [ ...rawData ].map( ( c ) => c.charCodeAt( 0 ) ) );
	}

	// Always re-POSTs the subscription to the server, even if the browser
	// already had one cached — this is what lets a subscriber recover
	// automatically after an admin "reset"/"delete all subscribers" wipes
	// the server's copy but the browser's own subscription is still alive.
	// (Previously this bailed out early on an existing subscription and
	// never re-synced it — that's exactly what left resets stuck.)
	// Topics the visitor ticked in design 20; empty for every other popup.
	let wppnPickedInterests = [];

	async function doSubscribe() {
		// Ask for permission FIRST, before any other `await`. Firefox (and
		// some other browsers) only treat the click that led here as a
		// valid "user gesture" for a short window — once something else is
		// awaited first (like the service worker registration below), that
		// window can lapse and the native permission prompt gets silently
		// skipped instead of shown. Doing this first keeps the prompt tied
		// directly to the click. When permission is already decided
		// (granted/denied from a previous visit) this resolves immediately
		// with no prompt shown, so it's safe to call every time.
		if ( 'Notification' in window ) {
			if ( 'default' === Notification.permission ) {
				const permission = await Notification.requestPermission();
				if ( permission !== 'granted' ) {
					return false;
				}
			} else if ( 'denied' === Notification.permission ) {
				return false;
			}
		}

		let registration;
		try {
			// Config travels as query params on the registration URL itself
			// (see service-worker.js) so that otherwise-static file can
			// still re-subscribe correctly from inside a pushsubscriptionchange
			// handler, without needing WordPress's wp_localize_script data
			// (which isn't available inside a service worker's own scope).
			const swUrlWithConfig = WPPN.swUrl
				+ ( WPPN.swUrl.indexOf( '?' ) === -1 ? '?' : '&' )
				+ 'restUrl=' + encodeURIComponent( WPPN.restUrl )
				+ '&vapidKey=' + encodeURIComponent( WPPN.vapidKey );
			registration = await navigator.serviceWorker.register( swUrlWithConfig, { scope: '/' } );
		} catch ( err ) {
			// The most common cause here is a caching plugin serving a stale
			// cached response (often a 404) for the service worker URL.
			console.error( 'WPPN: service worker registration failed for ' + WPPN.swUrl + ' — if a caching/optimization plugin is active, try clearing its cache. Original error:', err );
			throw err;
		}

		let subscription = await registration.pushManager.getSubscription();

		// A subscription made with different push keys (for example after the site's
		// keys were replaced) can never receive from this site: drop it and start fresh.
		if ( subscription && subscription.options && subscription.options.applicationServerKey ) {
			const wanted = urlBase64ToUint8Array( WPPN.vapidKey );
			const have   = new Uint8Array( subscription.options.applicationServerKey );
			let same     = have.length === wanted.length;
			for ( let i = 0; same && i < have.length; i++ ) {
				if ( have[ i ] !== wanted[ i ] ) {
					same = false;
				}
			}
			if ( ! same ) {
				try {
					await subscription.unsubscribe();
				} catch ( e ) { /* ignore: subscribing again below replaces it anyway */ }
				subscription = null;
			}
		}

		if ( ! subscription ) {
			subscription = await registration.pushManager.subscribe( {
				userVisibleOnly: true,
				applicationServerKey: urlBase64ToUint8Array( WPPN.vapidKey ),
			} );
		}

		const response = await fetch( WPPN.restUrl + '/subscribe', {
			method: 'POST',
			headers: WPPN.nonce
				? { 'Content-Type': 'application/json', 'X-WP-Nonce': WPPN.nonce }
				: { 'Content-Type': 'application/json' }, // no nonce on a non-WordPress site (embed script)
			// URL capturing (Dashboard): in "js" mode, tell the server which page
			// the visitor subscribed from. Off by default.
			body: JSON.stringify( Object.assign(
				{},
				subscription.toJSON(),
				{ tzOffset: -( new Date().getTimezoneOffset() ) },
				'js' === WPPN.captureUrl ? { pageUrl: window.location.href } : {},
				wppnPickedInterests.length ? { interests: wppnPickedInterests.slice( 0, 8 ) } : {}
			) ),
		} );

		// fetch() only rejects on a network failure, not on an HTTP error
		// status — without this check, a cached/blocked/error response from
		// the REST endpoint would silently look like a success and still
		// trigger the thank-you popup even though nothing was saved.
		if ( ! response.ok ) {
			const errText = await response.text().catch( () => '' );
			console.error( 'WPPN: /subscribe request failed (status ' + response.status + '). If a caching plugin or CDN sits in front of this site, make sure /wp-json/wppn/ is excluded from caching. Response: ' + errText );
			throw new Error( 'WPPN subscribe REST call failed with status ' + response.status );
		}

		return true;
	}

	// Runs once per tab session for anyone who already granted permission
	// (on a previous visit, possibly before the site's subscriber list was
	// ever reset). Permission is already decided, so no popup/prompt is
	// shown or needed — this just makes sure the server's subscriber table
	// actually has them, silently, in the background.
	async function silentResyncIfGranted() {
		if ( ! ( 'Notification' in window ) || Notification.permission !== 'granted' ) {
			return;
		}
		try {
			if ( sessionStorage.getItem( 'wppn_resynced' ) ) {
				return;
			}
			sessionStorage.setItem( 'wppn_resynced', '1' );
		} catch ( err ) {
			// Private-browsing modes sometimes block sessionStorage — fine,
			// it just means this can run again next page load. Harmless,
			// since doSubscribe()'s POST is a safe upsert either way.
		}
		try {
			await doSubscribe();
		} catch ( err ) {
			console.error( 'WPPN silent resync failed:', err );
		}
	}

	// --- Soft-ask modal -----------------------------------------------
	// Browsers won't let us customize the real permission dialog (no logo,
	// no custom copy). So we show our own popup first; only a click on
	// "Allow" in *our* popup triggers the real browser prompt.

	let overlayEl = null;
	let modalUntrap = null;
	let reshowTimer = null;

	// The popup always opens where the Dashboard > Popup position says, including
	// when it is opened by clicking the bell. (It used to flip to the opposite side
	// for bell clicks, which made "Top center" appear at the top right.)
	function wppnBellAnchoredPositionClass() {
		return WPPN.popupPosition || 'center';
	}

	// Dashboard > Customize: colours and sizes. Each value is passed to the stylesheet as a
	// CSS variable plus a switch class, so a value that is not set leaves the design alone.
	const WPPN_CU = [
		[ 'boxBg', 'bg', '--wppn-cu-bg', '' ],
		[ 'titleColor', 'title', '--wppn-cu-title', '' ],
		[ 'bodyColor', 'body', '--wppn-cu-body', '' ],
		[ 'titleSize', 'tsize', '--wppn-cu-tsize', 'px' ],
		[ 'bodySize', 'bsize', '--wppn-cu-bsize', 'px' ],
		[ 'bellColor', 'bell', '--wppn-cu-bell', '' ],
		[ 'bellBg', 'bellbg', '--wppn-cu-bellbg', '' ],
		[ 'bellSize', 'bellsize', '--wppn-cu-bellsize', 'px' ],
	];

	function wppnApplyCustomStyle( el ) {
		const st = ( WPPN.popupStyle && 'object' === typeof WPPN.popupStyle ) ? WPPN.popupStyle : {};
		WPPN_CU.forEach( ( f ) => {
			const v = st[ f[ 0 ] ];
			const ok = 'px' === f[ 3 ] ? ( parseInt( v, 10 ) > 0 ) : /^#[0-9a-f]{3,8}$/i.test( v || '' );
			if ( ok ) {
				el.classList.add( 'wppn-cu-' + f[ 1 ] );
				el.style.setProperty( f[ 2 ], ( 'px' === f[ 3 ] ? parseInt( v, 10 ) : v ) + f[ 3 ] );
			}
		} );
	}

	// Design 26: a slide-to-allow track. Drag the knob to the end (or press Enter/Space on it).
	function wppnBuildSlide( labelText, onDone ) {
		const track = document.createElement( 'div' );
		track.className = 'wppn-slide';
		const label = document.createElement( 'span' );
		label.className = 'wppn-slide-label';
		label.textContent = labelText || 'Slide to allow';
		const knob = document.createElement( 'button' );
		knob.type = 'button';
		knob.className = 'wppn-slide-knob';
		knob.setAttribute( 'aria-label', labelText || 'Slide to allow' );
		track.appendChild( label );
		track.appendChild( knob );
		let startX = 0;
		let dx = 0;
		let max = 0;
		let dragging = false;
		const measure = () => {
			max = Math.max( 0, track.clientWidth - knob.offsetWidth - 6 );
		};
		const reset = () => {
			knob.style.transition = 'transform 0.2s';
			knob.style.transform = '';
			label.style.opacity = '';
		};
		const finish = () => {
			knob.style.transition = 'transform 0.12s';
			knob.style.transform = 'translateX(' + max + 'px)';
			setTimeout( () => {
				onDone();
				setTimeout( reset, 400 );
			}, 130 );
		};
		knob.addEventListener( 'pointerdown', ( e ) => {
			dragging = true;
			startX = e.clientX;
			dx = 0;
			measure();
			knob.style.transition = 'none';
			try {
				knob.setPointerCapture( e.pointerId );
			} catch ( err ) {
				// Older browsers: dragging still works while the pointer stays on the knob.
			}
		} );
		knob.addEventListener( 'pointermove', ( e ) => {
			if ( ! dragging ) {
				return;
			}
			dx = Math.min( max, Math.max( 0, e.clientX - startX ) );
			knob.style.transform = 'translateX(' + dx + 'px)';
			label.style.opacity = String( 1 - dx / Math.max( 1, max ) );
		} );
		const end = () => {
			if ( ! dragging ) {
				return;
			}
			dragging = false;
			if ( max > 0 && dx >= max * 0.85 ) {
				finish();
			} else {
				reset();
			}
		};
		knob.addEventListener( 'pointerup', end );
		knob.addEventListener( 'pointercancel', end );
		knob.addEventListener( 'keydown', ( e ) => {
			if ( 'Enter' === e.key || ' ' === e.key || 'ArrowRight' === e.key ) {
				e.preventDefault();
				measure();
				finish();
			}
		} );
		return track;
	}

	function buildModal() {
		if ( overlayEl ) {
			return overlayEl;
		}

		const overlay = document.createElement( 'div' );
		const design = Math.max( 1, Math.min( 2, parseInt( WPPN.popupDesign, 10 ) || 1 ) );
		overlay.className = 'wppn-modal-overlay wppn-design-' + design;
		const logoMode = WPPN.popupLogoMode || 'show'; // show | transparent | hide
		if ( 'transparent' === logoMode ) {
			overlay.classList.add( 'wppn-logo-transparent' );
		} else if ( 'hide' === logoMode ) {
			overlay.classList.add( 'wppn-logo-none' );
		}
		wppnApplyCustomStyle( overlay );
		// Dashboard > popup card width (pixels) and accent colour.
		overlay.style.setProperty( '--wppn-modal-w', ( parseInt( WPPN.popupSize, 10 ) || 360 ) + 'px' );
		overlay.style.setProperty( '--wppn-accent', /^#[0-9a-f]{3,8}$/i.test( WPPN.popupAccent || '' ) ? WPPN.popupAccent : '#2563eb' );
		// Popup position: bars and edge panels stay flush to the screen edge, sheets turn into cards when moved.
		if ( [ 2, 10, 29, 33 ].indexOf( design ) !== -1 ) {
			overlay.classList.add( 'wppn-flush' );
		}
		if ( [ 8, 23, 26, 36 ].indexOf( design ) !== -1 ) {
			overlay.classList.add( 'wppn-sheet' );
		}
		// Dashboard > Box size and spacing: each value is optional and only applies when it is set.
		const boxCfg = WPPN.box || {};
		const edgeGap = parseInt( boxCfg.edge, 10 );
		if ( ! isNaN( edgeGap ) && edgeGap >= 0 ) {
			overlay.style.setProperty( '--wppn-pos-gap', edgeGap + 'px' );
		}
		[ [ 'w', 'w' ], [ 'wm', 'wm' ], [ 'minh', 'minh' ], [ 'pad', 'pad' ], [ 'radius', 'radius' ], [ 'btnH', 'btn-h' ], [ 'btnFs', 'btn-fs' ], [ 'icon', 'icon' ], [ 'edge', 'edge' ] ].forEach( ( pair ) => {
			const n = parseInt( boxCfg[ pair[ 0 ] ], 10 );
			if ( ! isNaN( n ) && n >= 0 ) {
				overlay.style.setProperty( '--wppn-box-' + pair[ 1 ], n + 'px' );
				overlay.classList.add( 'wppn-has-' + pair[ 1 ] );
			}
		} );

		// Built with createElement/textContent rather than innerHTML, even
		// though the server already strips HTML tags from these admin-set
		// values before they reach WPPN.* (sanitize_text_field/
		// sanitize_textarea_field): this is defense in depth so a future
		// filter hook, a relaxed sanitizer, or an admin-facing "allow basic
		// HTML" feature can't turn this into a stored-XSS vector just by
		// changing the PHP side, with nothing here needing to change too.
		const modal = document.createElement( 'div' );
		modal.className = 'wppn-modal' + ( WPPN.socialProof ? ' wppn-has-proof' : '' );
		modal.setAttribute( 'role', 'dialog' );
		modal.setAttribute( 'aria-modal', 'true' );
		modal.setAttribute( 'aria-labelledby', 'wppn-modal-title' );

		if ( WPPN.siteLogo && 'hide' !== logoMode ) {
			const logo = document.createElement( 'img' );
			logo.className = 'wppn-modal-logo';
			logo.alt = '';
			// If the logo picture is missing or fails to load, drop it and let the
			// layout close up instead of leaving a broken-image box.
			logo.addEventListener( 'error', () => {
				logo.remove();
				modal.classList.add( 'wppn-no-logo' );
			} );
			logo.src = WPPN.siteLogo;
			modal.appendChild( logo );
		} else {
			modal.classList.add( 'wppn-no-logo' );
		}

		// Bell picture used by the designs that show an icon instead of the logo
		// (designs 11, 12, 14, 16 and 17). Hidden by the stylesheet in all other designs.
		const bellIcon = document.createElement( 'span' );
		bellIcon.className = 'wppn-modal-bell';
		bellIcon.appendChild( wppnBellSvg( false ) );
		modal.appendChild( bellIcon );

		// Three decorative dots, shown only by design 19 (Social proof bar).
		const avatarsEl = document.createElement( 'span' );
		avatarsEl.className = 'wppn-modal-avatars';
		avatarsEl.setAttribute( 'aria-hidden', 'true' );
		for ( let a = 0; a < 3; a++ ) {
			avatarsEl.appendChild( document.createElement( 'span' ) );
		}
		modal.appendChild( avatarsEl );

		// Title and text sit in one wrapper so the layouts that put the text
		// beside the logo (bars, side-accent card) can treat them as one block.
		const textWrap = document.createElement( 'div' );
		textWrap.className = 'wppn-modal-text';

		// Small label above the headline, shown only by design 18 (Reward).
		if ( WPPN.rewardBadge ) {
			const badgeEl = document.createElement( 'span' );
			badgeEl.className = 'wppn-modal-badge';
			badgeEl.textContent = WPPN.rewardBadge;
			textWrap.appendChild( badgeEl );
		}

		const titleEl = document.createElement( 'p' );
		titleEl.className = 'wppn-modal-title';
		titleEl.id = 'wppn-modal-title';
		titleEl.textContent = WPPN.modalTitle;
		textWrap.appendChild( titleEl );

		const bodyEl = document.createElement( 'p' );
		bodyEl.className = 'wppn-modal-body';
		bodyEl.textContent = WPPN.modalBody;
		textWrap.appendChild( bodyEl );

		// Optional real subscriber count (set in Dashboard > popup text).
		if ( WPPN.socialProof ) {
			const proofEl = document.createElement( 'p' );
			proofEl.className = 'wppn-modal-proof';
			proofEl.textContent = WPPN.socialProof;
			textWrap.appendChild( proofEl );
		}
		modal.appendChild( textWrap );

		// Topic chips, design 20 only. Choices are sent with the subscription (see doSubscribe).
		wppnPickedInterests = [];
		const interestOpts = Array.isArray( WPPN.interestOptions ) ? WPPN.interestOptions : [];
		if ( 20 === design && interestOpts.length ) {
			const chipsEl = document.createElement( 'div' );
			chipsEl.className = 'wppn-modal-chips';
			chipsEl.setAttribute( 'role', 'group' );
			chipsEl.setAttribute( 'aria-label', 'Topics' );
			interestOpts.forEach( ( opt ) => {
				if ( ! opt || ! opt.value || ! opt.label ) {
					return;
				}
				const chip = document.createElement( 'button' );
				chip.type = 'button';
				chip.className = 'wppn-chip';
				chip.setAttribute( 'aria-pressed', 'false' );
				chip.textContent = opt.label;
				chip.addEventListener( 'click', () => {
					const idx = wppnPickedInterests.indexOf( opt.value );
					if ( -1 === idx ) {
						wppnPickedInterests.push( opt.value );
					} else {
						wppnPickedInterests.splice( idx, 1 );
					}
					chip.setAttribute( 'aria-pressed', -1 === idx ? 'true' : 'false' );
				} );
				chipsEl.appendChild( chip );
			} );
			modal.appendChild( chipsEl );
		}

		// Sample notification, shown only by design 15 (hidden by the stylesheet elsewhere).
		const previewEl = document.createElement( 'div' );
		previewEl.className = 'wppn-modal-preview';
		const previewIcon = document.createElement( 'span' );
		previewIcon.className = 'wppn-modal-preview-icon';
		previewIcon.appendChild( wppnBellSvg( false ) );
		const previewTxt = document.createElement( 'span' );
		previewTxt.className = 'wppn-modal-preview-txt';
		const previewSite = document.createElement( 'span' );
		previewSite.className = 'wppn-modal-preview-site';
		previewSite.textContent = window.location.hostname;
		const previewMsg = document.createElement( 'span' );
		previewMsg.className = 'wppn-modal-preview-msg';
		previewMsg.textContent = WPPN.previewText || '';
		previewTxt.appendChild( previewSite );
		previewTxt.appendChild( previewMsg );
		previewEl.appendChild( previewIcon );
		previewEl.appendChild( previewTxt );
		modal.appendChild( previewEl );

		const actions = document.createElement( 'div' );
		actions.className = 'wppn-modal-actions';

		const laterBtn = document.createElement( 'button' );
		laterBtn.type = 'button';
		laterBtn.className = 'wppn-modal-later';
		laterBtn.textContent = WPPN.modalLaterLabel;

		const allowBtn = document.createElement( 'button' );
		allowBtn.type = 'button';
		allowBtn.className = 'wppn-modal-allow';
		allowBtn.textContent = WPPN.modalAllowLabel;

		actions.appendChild( laterBtn );
		actions.appendChild( allowBtn );
		modal.appendChild( actions );

		// Accessible names for the two buttons.
		laterBtn.setAttribute( 'aria-label', WPPN.modalLaterLabel || 'Later' );
		allowBtn.setAttribute( 'aria-label', WPPN.modalAllowLabel || 'Allow' );

		// Optional small reassurance line under the buttons.
		if ( WPPN.trustLine ) {
			const trustEl = document.createElement( 'p' );
			trustEl.className = 'wppn-modal-trust';
			trustEl.textContent = WPPN.trustLine;
			modal.appendChild( trustEl );
		}
		overlay.appendChild( modal );

		document.body.appendChild( overlay );

		overlay.addEventListener( 'click', ( e ) => {
			if ( e.target === overlay && ! modal.classList.contains( 'wppn-guiding' ) ) {
				dismiss();
			}
		} );
		laterBtn.addEventListener( 'click', () => {
			dismiss();
			// Dashboard > Decline button link: send the visitor to the chosen page.
			const target = WPPN.declineUrl || '';
			if ( /^https?:\/\//i.test( target ) ) {
				if ( WPPN.declineNewTab ) {
					window.open( target, '_blank', 'noopener' );
				} else {
					window.location.href = target;
				}
			}
		} );
		allowBtn.addEventListener( 'click', async () => {
			if ( WPPN.previewForced ) {
				closeModal();
				showToast( 'Preview only. Nobody was subscribed.' );
				setTimeout( hideToast, 2600 );
				return;
			}
			// Design 27 keeps the card open and points at the browser's own box (desktop only).
			const guiding = 27 === design && ! ( window.matchMedia && window.matchMedia( '(max-width: 600px)' ).matches );
			if ( guiding ) {
				modal.classList.add( 'wppn-guiding' );
			} else {
				closeModal();
			}
			// Registering the service worker + the REST subscribe call can
			// take a visible moment on a slow connection or host — without
			// this, the visitor sees nothing happen after clicking Allow
			// and then the thank-you card pops up out of nowhere. Cleared
			// as soon as either outcome below is known.
			if ( ! guiding ) {
				showToast( WPPN.connectingMessage || 'Turning on notifications\u2026' );
			}
			try {
				const subscribed = await doSubscribe();
				if ( guiding ) {
					closeModal();
					modal.classList.remove( 'wppn-guiding' );
				}
				hideToast();
				if ( subscribed ) {
					wppnSyncBellAfterSubscribe();
					openThankYou();
				} else {
					// doSubscribe() returns false (rather than throwing) when
					// Notification.permission didn't end up 'granted'. The
					// most common real-world cause isn't the visitor clicking
					// "Block" — it's the browser itself silently denying the
					// permission request without ever showing its native
					// prompt, which several Chromium browsers do by policy
					// inside Incognito/private windows. We can't tell those
					// two cases apart from here (both just leave
					// Notification.permission === 'denied'), so the message
					// only says what's actually true either way — no
					// guessing at which one happened, no false promise about
					// what to click next.
					showToast( WPPN.permissionDeniedMessage || 'Notifications weren\u2019t enabled. If your browser didn\u2019t show a permission prompt, private/incognito browsing may be blocking it \u2014 try a regular window, or check your browser\u2019s site settings.' );
				}
			} catch ( err ) {
				if ( guiding ) {
					closeModal();
					modal.classList.remove( 'wppn-guiding' );
				}
				console.error( 'WPPN subscribe failed:', err );
				showToast( WPPN.subscribeErrorMessage || 'Something went wrong turning on notifications. Please try again in a moment.' );
			}
		} );

		overlayEl = overlay;
		return overlay;
	}

	// positionKey optionally overrides the configured wppn_popup_position
	// for this one open (used for bell-anchored opens, see
	// wppnBellAnchoredPositionClass() above). The overlay is built once and
	// reused across opens, so any previous wppn-pos-* class is stripped
	// before the current one is applied — otherwise a bell-anchored open
	// followed later by the timed auto-popup (or vice versa) would keep
	// whichever position class was set first.
	function openModal( positionKey ) {
		const overlay = buildModal();
		overlay.className = overlay.className.replace( /\bwppn-pos-\S+/g, '' ).trim();
		overlay.classList.add( 'wppn-pos-' + ( positionKey || WPPN.popupPosition || 'center' ) );
		void overlay.offsetWidth; // force reflow so the transition runs
		overlay.classList.add( 'wppn-open' );

		wppnLockBehind( overlay );
		modalUntrap = wppnTrapFocus( overlay.querySelector( '.wppn-modal' ), dismiss );
		// Land focus inside the dialog immediately — otherwise a keyboard/
		// screen-reader user's focus stays wherever it was on the page
		// behind an overlay that's now `inert`, i.e. nowhere reachable.
		const firstFocusable = wppnFocusables( overlay.querySelector( '.wppn-modal' ) )[ 0 ];
		if ( firstFocusable ) {
			firstFocusable.focus();
		}
	}

	function closeModal() {
		if ( overlayEl ) {
			overlayEl.classList.remove( 'wppn-open' );
		}
		if ( modalUntrap ) {
			modalUntrap();
			modalUntrap = null;
		}
		wppnUnlockBehind();
	}

	// Called when the visitor actively dismisses (Later / click outside),
	// as opposed to Allow. Schedules a same-page re-show after a delay,
	// so it works even if they never navigate to another page — on top of
	// the localStorage cooldown check on future page loads.
	function dismiss() {
		closeModal();
		const state = recordDismissal();

		if ( reshowTimer ) {
			clearTimeout( reshowTimer );
			reshowTimer = null;
		}

		if ( decided() || ! canReprompt( state ) ) {
			return;
		}

		const delayMs = ( WPPN.repromptDelaySeconds || 60 ) * 1000;
		reshowTimer = setTimeout( () => {
			if ( ! decided() ) {
				openModal();
			}
		}, delayMs );
	}

	// --- Thank-you prompt -----------------------------------------------
	// Shown once, right after a successful subscribe — a confirmation,
	// not another decision. Separate from the soft-ask modal above:
	// different size (2/3 of the viewport), a close X instead of
	// Allow/Later, and only ever triggered by an actual fresh subscribe,
	// never by the silent background resync.

	// The bell was previously only ever drawn once, at page-load time.
	// That meant a visitor who subscribed via the popup modal (not by
	// clicking the bell itself) never saw the bell update to reflect it —
	// it stayed showing "not subscribed yet" until their next page load.
	// Keeping a reference here lets any successful subscribe refresh it
	// immediately.
	let wppnBellEl = null;

	// The bell is drawn as a small SVG picture instead of an emoji character, so it looks the same on every
	// device. (Emoji need a font the visitor's device may not have, and then show as an empty circle.)
	function wppnBellSvg( slashed ) {
		const NS  = 'http://www.w3.org/2000/svg';
		const svg = document.createElementNS( NS, 'svg' );
		svg.setAttribute( 'viewBox', '0 0 24 24' );
		svg.setAttribute( 'class', 'wppn-bell-svg' );
		svg.setAttribute( 'aria-hidden', 'true' );
		svg.setAttribute( 'focusable', 'false' );
		const body = document.createElementNS( NS, 'path' );
		body.setAttribute( 'd', 'M12 2.5a6.2 6.2 0 0 0-6.2 6.2v3.5l-1.7 2.9a1 1 0 0 0 .86 1.5h14.08a1 1 0 0 0 .86-1.5l-1.7-2.9V8.7A6.2 6.2 0 0 0 12 2.5zM9.6 19a2.4 2.4 0 0 0 4.8 0z' );
		body.setAttribute( 'fill', 'currentColor' );
		svg.appendChild( body );
		if ( slashed ) {
			const line = document.createElementNS( NS, 'path' );
			line.setAttribute( 'd', 'M4 4l16 16' );
			line.setAttribute( 'stroke', 'currentColor' );
			line.setAttribute( 'stroke-width', '2.4' );
			line.setAttribute( 'stroke-linecap', 'round' );
			svg.appendChild( line );
		}
		return svg;
	}

	function wppnUpdateBellVisual( bell ) {
		const tip = bell.querySelector( '.wppn-bell-tip' );
		const state = ( 'Notification' in window ) ? Notification.permission : 'default';
		bell.dataset.state = state;
		bell.textContent = '';
		if ( tip ) {
			bell.appendChild( tip );
		}
		if ( 'granted' === state ) {
			bell.setAttribute( 'aria-label', "You're subscribed to notifications" );
			bell.appendChild( wppnBellSvg( false ) );
			const badge = document.createElement( 'span' );
			badge.className = 'wppn-bell-badge';
			badge.textContent = '✓';
			bell.appendChild( badge );
		} else if ( 'denied' === state ) {
			bell.setAttribute( 'aria-label', 'Notifications blocked in your browser' );
			bell.appendChild( wppnBellSvg( true ) );
		} else {
			bell.setAttribute( 'aria-label', 'Enable notifications' );
			bell.appendChild( wppnBellSvg( false ) );
		}
	}

	function wppnSyncBellAfterSubscribe() {
		if ( wppnBellEl ) {
			wppnUpdateBellVisual( wppnBellEl );
		}
		document.querySelectorAll( '[data-wppn-inline-card]' ).forEach( ( card ) => {
			card.style.display = 'none';
		} );
	}

	// Inline "turn on alerts" cards: [wppn_subscribe_card] in WordPress, or
	// <div data-wppn-inline-card data-title="" data-text="" data-button=""></div> on any other site.
	// The card's button carries data-wppn-subscribe, so the normal popup (and then the browser's
	// own permission prompt) opens from it. Hidden where push cannot work or is already decided.
	function wppnRenderInlineCards() {
		const hosts = document.querySelectorAll( '[data-wppn-inline-card]:not([data-wppn-ready])' );
		if ( ! hosts.length ) {
			return;
		}
		const canPush = ( 'Notification' in window ) && ( 'serviceWorker' in navigator ) && ( 'PushManager' in window );
		const state = ( 'Notification' in window ) ? Notification.permission : 'denied';
		hosts.forEach( ( host ) => {
			host.setAttribute( 'data-wppn-ready', '1' );
			if ( ! canPush || 'default' !== state ) {
				host.style.display = 'none';
				return;
			}
			host.classList.add( 'wppn-inline-card' );
			host.style.setProperty( '--wppn-accent', /^#[0-9a-f]{3,8}$/i.test( WPPN.popupAccent || '' ) ? WPPN.popupAccent : '#2563eb' );
			const icon = document.createElement( 'span' );
			icon.className = 'wppn-ic-icon';
			icon.appendChild( wppnBellSvg( false ) );
			const text = document.createElement( 'span' );
			text.className = 'wppn-ic-text';
			const title = document.createElement( 'span' );
			title.className = 'wppn-ic-title';
			title.textContent = host.getAttribute( 'data-title' ) || 'Never miss a post';
			const sub = document.createElement( 'span' );
			sub.className = 'wppn-ic-sub';
			sub.textContent = host.getAttribute( 'data-text' ) || 'Get one alert when we publish something new.';
			const badgeTxt = host.getAttribute( 'data-badge' ) || '';
			if ( badgeTxt ) {
				const badge = document.createElement( 'span' );
				badge.className = 'wppn-ic-badge';
				badge.textContent = badgeTxt;
				text.appendChild( badge );
			}
			text.appendChild( title );
			text.appendChild( sub );
			const btn = document.createElement( 'button' );
			btn.type = 'button';
			btn.className = 'wppn-ic-btn';
			btn.setAttribute( 'data-wppn-subscribe', '' );
			btn.textContent = host.getAttribute( 'data-button' ) || 'Turn on';
			host.appendChild( icon );
			host.appendChild( text );
			host.appendChild( btn );
		} );
	}

	function wppnWatchInlineCards() {
		wppnRenderInlineCards();
		if ( ! ( 'MutationObserver' in window ) || ! document.body ) {
			return;
		}
		let timer = null;
		new MutationObserver( () => {
			clearTimeout( timer );
			timer = setTimeout( wppnRenderInlineCards, 250 );
		} ).observe( document.body, { childList: true, subtree: true } );
	}

	let thankYouEl = null;

	function buildThankYou() {
		if ( thankYouEl ) {
			return thankYouEl;
		}
		const overlay = document.createElement( 'div' );
		overlay.className = 'wppn-thankyou-overlay';

		const card = document.createElement( 'div' );
		card.className = 'wppn-thankyou-card';
		card.setAttribute( 'role', 'dialog' );
		card.setAttribute( 'aria-modal', 'true' );
		card.setAttribute( 'aria-labelledby', 'wppn-thankyou-title' );

		const closeBtn = document.createElement( 'button' );
		closeBtn.type = 'button';
		closeBtn.className = 'wppn-thankyou-close';
		closeBtn.setAttribute( 'aria-label', 'Close' );
		closeBtn.textContent = '\u00d7';
		card.appendChild( closeBtn );

		if ( WPPN.siteLogo && 'hide' !== ( WPPN.popupLogoMode || 'show' ) ) {
			const logo = document.createElement( 'img' );
			logo.className = 'wppn-thankyou-logo';
			logo.src = WPPN.siteLogo;
			logo.alt = '';
			card.appendChild( logo );
		}

		const titleEl = document.createElement( 'p' );
		titleEl.className = 'wppn-thankyou-title';
		titleEl.id = 'wppn-thankyou-title';
		titleEl.textContent = WPPN.thankyouTitle;
		card.appendChild( titleEl );

		const bodyEl = document.createElement( 'p' );
		bodyEl.className = 'wppn-thankyou-body';
		bodyEl.textContent = WPPN.thankyouBody;
		card.appendChild( bodyEl );

		overlay.appendChild( card );
		document.body.appendChild( overlay );

		overlay.addEventListener( 'click', ( e ) => {
			if ( e.target === overlay ) closeThankYou();
		} );
		closeBtn.addEventListener( 'click', closeThankYou );

		thankYouEl = overlay;
		return overlay;
	}

	let thankYouUntrap = null;

	function openThankYou() {
		if ( ! WPPN.thankyouEnabled ) return;
		const overlay = buildThankYou();
		void overlay.offsetWidth;
		overlay.classList.add( 'wppn-open' );

		wppnLockBehind( overlay );
		thankYouUntrap = wppnTrapFocus( overlay.querySelector( '.wppn-thankyou-card' ), closeThankYou );
		overlay.querySelector( '.wppn-thankyou-close' ).focus();
	}

	function closeThankYou() {
		if ( thankYouEl ) {
			thankYouEl.classList.remove( 'wppn-open' );
		}
		if ( thankYouUntrap ) {
			thankYouUntrap();
			thankYouUntrap = null;
		}
		wppnUnlockBehind();
	}

	function attachButtonHandler() {
		// Event delegation on document, not a one-time querySelector +
		// direct bind: a shortcode button injected later — AJAX-loaded
		// content, page-builder popups (Elementor/Divi), lazy-loaded
		// sections — would otherwise render with the right markup but
		// never respond to a click, with nothing in the console to
		// explain why. Delegation means it works no matter when the
		// button enters the DOM.
		if ( attachButtonHandler.bound ) {
			return;
		}
		attachButtonHandler.bound = true;

		document.addEventListener( 'click', async ( e ) => {
			const trigger = e.target.closest( '[data-wppn-subscribe]' );
			if ( ! trigger ) {
				return;
			}
			if ( decided() ) {
				if ( 'Notification' in window && 'denied' === Notification.permission ) {
					showToast( 'Notifications are blocked for this site in your browser \u2014 check your browser\u2019s site settings to change that.' );
					return;
				}
				try {
					await doSubscribe();
				} catch ( err ) {
					console.error( 'WPPN subscribe failed:', err );
				}
				return;
			}
			openModal();
		} );
	}

	// Shown for every visitor regardless of browser permission state —
	// including people who already said "Allow" on a previous visit, so
	// there's always something visible confirming notifications exist on
	// this site. Only what clicking it *does* changes with that state,
	// since a website can never re-show the browser's native permission
	// dialog once the visitor has already answered it (granted or denied).
	function injectFloatingBell() {
		if ( document.querySelector( '.wppn-bell-btn' ) ) {
			return;
		}

		const bell = document.createElement( 'button' );
		bell.type = 'button';
		bell.className = 'wppn-bell-btn wppn-bell-pos-' + ( WPPN.bellPosition || 'bottom-right' );
		// Dashboard > bell size, in pixels. The bell picture scales with it.
		const bellPx = Math.max( 24, Math.min( 128, parseInt( WPPN.bellSize, 10 ) || 52 ) );
		bell.style.width = bellPx + 'px';
		bell.style.height = bellPx + 'px';
		bell.style.lineHeight = bellPx + 'px';
		bell.style.fontSize = Math.round( bellPx * 0.42 ) + 'px';

		const tip = document.createElement( 'span' );
		tip.className = 'wppn-bell-tip';
		bell.appendChild( tip );

		function showTip( text ) {
			tip.textContent = text;
			bell.classList.add( 'wppn-tip-open' );
			setTimeout( () => bell.classList.remove( 'wppn-tip-open' ), 3000 );
		}

		bell.addEventListener( 'click', async () => {
			const state = ( 'Notification' in window ) ? Notification.permission : 'default';
			if ( 'granted' === state ) {
				showTip( "You're subscribed" );
				try {
					await doSubscribe(); // cheap safety re-sync, no prompt shown
				} catch ( err ) {
					console.error( 'WPPN subscribe failed:', err );
				}
			} else if ( 'denied' === state ) {
				showTip( 'Blocked — enable in browser site settings' );
			} else {
				openModal( wppnBellAnchoredPositionClass() );
			}
		} );

		// Dashboard > Customize: button and icon colours for the floating bell.
		const cuStyle = ( WPPN.popupStyle && 'object' === typeof WPPN.popupStyle ) ? WPPN.popupStyle : {};
		if ( /^#[0-9a-f]{3,8}$/i.test( cuStyle.floatBg || '' ) ) {
			bell.style.setProperty( 'background', cuStyle.floatBg, 'important' );
		}
		if ( /^#[0-9a-f]{3,8}$/i.test( cuStyle.floatIcon || '' ) ) {
			bell.style.setProperty( 'color', cuStyle.floatIcon, 'important' );
		}

		wppnBellEl = bell;
		wppnUpdateBellVisual( bell );
		document.body.appendChild( bell );
	}

	// Auto-show the popup to first-time visitors ("Automatic" and
	// "Automatic + bell" styles).
	// Re-prompt behavior (bounded, not nagging): if the visitor dismissed
	// the popup before, it can be shown again after a delay, up to a
	// capped number of extra times — then it stops for good on this
	// session. Never re-asks anyone who actively blocked notifications.
	function maybeAutoPopup() {
		if ( ( 'auto' !== WPPN.promptStyle && 'both' !== WPPN.promptStyle ) || decided() ) {
			return;
		}

		// Dashboard > "Popup show after n pages view": stay quiet until the
		// visitor has loaded this many pages (counted across visits).
		if ( wppnPageViews < Math.max( 1, WPPN.showAfterPageViews || 1 ) ) {
			return;
		}

		const state = readState();
		// Dashboard > "Popup show again": once a visitor who said "Later" has
		// been away for this many days, ask once more even if the faster
		// re-ask below is switched off.
		const showAgainMs = ( WPPN.showAgainDays || 0 ) * 86400000;
		const showAgainDue = !! ( state && showAgainMs > 0 && Date.now() - state.lastDismissedAt >= showAgainMs );

		if ( state && ! showAgainDue ) {
			if ( ! canReprompt( state ) ) {
				return; // hit the cap or reprompting disabled — stay silent.
			}
			const delayMs = ( WPPN.repromptDelaySeconds || 60 ) * 1000;
			if ( Date.now() - state.lastDismissedAt < delayMs ) {
				return; // still within the post-dismissal delay window
			}
		}

		// Dashboard > Timing > "Show the popup": after a delay (default), after the
		// visitor has scrolled a set depth, or when the mouse leaves through the top of
		// the page (exit intent). Whichever way it starts, it only fires once per page.
		let fired = false;
		const fire = () => {
			if ( fired ) {
				return;
			}
			fired = true;
			// Waits for a detected cookie-consent banner to clear first
			// (capped retries) rather than opening straight away — see
			// wppnShowAutoPopupWhenReady() above for why.
			wppnShowAutoPopupWhenReady( 15 );
		};
		const startedAt = Date.now();
		const byDelay = () => setTimeout( fire, WPPN.autoPopupDelay || 5000 );
		const mode = WPPN.triggerMode || 'delay';
		// Exit intent needs a real mouse. Phones, tablets and touch-only devices use the delay instead.
		const hasMouse = window.matchMedia ? window.matchMedia( '(hover: hover) and (pointer: fine)' ).matches : ! ( 'ontouchstart' in window );
		const touchOnly = ! hasMouse;

		if ( 'scroll' === mode ) {
			const target = Math.max( 10, Math.min( 90, WPPN.triggerScroll || 50 ) );
			const depth = () => {
				const doc = document.documentElement;
				const total = Math.max( doc.scrollHeight, document.body ? document.body.scrollHeight : 0 );
				return total > 0 ? ( ( window.pageYOffset || doc.scrollTop || 0 ) + window.innerHeight ) / total * 100 : 0;
			};
			const doc0 = document.documentElement;
			if ( Math.max( doc0.scrollHeight, 0 ) <= window.innerHeight * 1.1 ) {
				byDelay(); // a page that does not scroll would never trigger, so use the delay
			} else {
				const onScroll = () => {
					if ( depth() >= target ) {
						window.removeEventListener( 'scroll', onScroll );
						fire();
					}
				};
				window.addEventListener( 'scroll', onScroll, { passive: true } );
			}
		} else if ( 'exit' === mode && ! touchOnly ) {
			const onLeave = ( e ) => {
				// Mouse left through the top edge, after the visitor has had a few seconds on the page.
				if ( ! e.relatedTarget && e.clientY <= 0 && Date.now() - startedAt >= 3000 ) {
					document.removeEventListener( 'mouseout', onLeave );
					fire();
				}
			};
			document.addEventListener( 'mouseout', onLeave );
		} else {
			byDelay();
		}
	}

	// Page-view counter for "Popup show after n pages view". Stored in
	// localStorage; if storage is blocked the requirement is simply skipped.
	let wppnPageViews = 999;
	function wppnCountPageView() {
		try {
			const n = ( parseInt( localStorage.getItem( 'wppn_pageviews' ), 10 ) || 0 ) + 1;
			localStorage.setItem( 'wppn_pageviews', String( Math.min( n, 100000 ) ) );
			wppnPageViews = n;
		} catch ( err ) { /* storage blocked — leave the requirement off */ }
	}

	// Visibility tab: this page (or this kind of device) is excluded from the
	// automatic popup and the floating bell.
	function wppnPromptHiddenHere() {
		if ( WPPN.hidePrompt ) return true;
		const hide = WPPN.hideDevices || [];
		if ( ! hide.length ) return false;
		const ua = navigator.userAgent || '';
		const isMobile = /Mobi|Android|iPhone|iPad|iPod/i.test( ua ) || ( /Macintosh/.test( ua ) && navigator.maxTouchPoints > 1 );
		return ( isMobile && hide.indexOf( 'mobile' ) !== -1 ) || ( ! isMobile && hide.indexOf( 'desktop' ) !== -1 );
	}

	function capturePushAttribution() {
		try {
			const params = new URLSearchParams( window.location.search );
			const cid = parseInt( params.get( 'wppn_cid' ), 10 ) || 0;
			const at  = params.get( 'wppn_at' ) || ( cid ? 'campaign' : '' );
			if ( cid > 0 || at ) {
				setCookie( 'wppn_attr', JSON.stringify( { cid: cid, at: at, ts: Date.now() } ), 7 );
			}
		} catch ( err ) {}
	}

	function init() {
		capturePushAttribution();
		attachButtonHandler(); // shortcode button always works, regardless of style
		wppnWatchInlineCards(); // inline cards work regardless of popup style too
		silentResyncIfGranted(); // recovers already-granted visitors after a subscriber reset
		wppnCountPageView();
		if ( WPPN.previewForced ) {
			// Admin preview (?wppn_design=N): open the popup right away, whatever the visitor rules say.
			setTimeout( function () {
				openModal();
			}, 350 );
			return;
		}
		if ( wppnPromptHiddenHere() ) {
			return; // popup + bell stay hidden here; the shortcode button above still works.
		}
		if ( 'bell' === WPPN.promptStyle ) {
			injectFloatingBell();
		} else if ( 'auto' === WPPN.promptStyle ) {
			maybeAutoPopup();
		} else if ( 'both' === WPPN.promptStyle ) {
			// Popup does its normal thing; the bell stays as a permanent
			// fallback for anyone who dismissed or simply missed it.
			maybeAutoPopup();
			injectFloatingBell();
		}
		// 'button' style: nothing to do here — attachButtonHandler already covers it.
	}

	// Works no matter when this script actually runs relative to the page
	// finishing loading — important because caching/speed plugins often
	// delay script execution until after DOMContentLoaded has already fired.
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
