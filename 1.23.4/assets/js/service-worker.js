// Push Notify service worker v1.16.0 (icon + banner image + action buttons, per-button click tracking).
// This file is intentionally static/generic — no per-site templating —
// so the exact same file works for both this plugin's own site and any
// custom-coded (non-WordPress) site using the integration snippet from
// the admin page. Anything this worker needs to know that varies per
// site (the REST endpoint, the VAPID public key) travels as query
// parameters on the *registration* URL itself (see subscribe.js /
// the generated integration snippet), and is read back out of
// self.location.search below — a common pattern for keeping a service
// worker script static while still being config-aware.

self.addEventListener( 'install', function () {
	// Activate a newly-fetched worker immediately instead of leaving it
	// "waiting" until every tab running the previous version closes.
	// Without this, a future update to this file (bug fixes, new fields)
	// would sit inert for as long as a visitor keeps any tab open on the
	// site — which, for a returning subscriber, can easily be days.
	self.skipWaiting();
} );

self.addEventListener( 'activate', function ( event ) {
	// Take control of any already-open, already-controlled tabs right
	// away rather than only affecting the next navigation.
	event.waitUntil( self.clients.claim() );
} );

self.addEventListener( 'push', function ( event ) {
	let data = {};
	try {
		data = event.data ? event.data.json() : {};
	} catch ( e ) {
		data = { title: 'Notification', body: event.data ? event.data.text() : '' };
	}

	const title = data.title || 'New notification';
	const options = {
		body: data.body || '',
		icon: data.icon || '',
		// Large banner image (Notification tab designs 3 and 4). Chrome, Edge
		// and Android show it; browsers that don't support it simply ignore it.
		image: data.image || undefined,
		data: { url: data.url || '/', id: data.id || 0, clickUrl: data.clickUrl || '', tk: data.tk || '', variant: data.variant || '' },
	};

	// Action buttons under the notification ("Get the deal", ...). Each browser shows only as many as it
	// supports (Notification.maxActions: usually 2 in desktop Chrome/Edge, up to 3 on Android) and Firefox
	// and Safari show none, so the most important button should be first. The click handler below looks the
	// address up by the action id, so a button can never open anything the server did not send.
	const maxActions = ( typeof Notification !== 'undefined' && Notification.maxActions ) ? Notification.maxActions : 0;
	if ( maxActions > 0 && Array.isArray( data.actions ) ) {
		const shown = [];
		const urls  = {};
		data.actions.slice( 0, maxActions ).forEach( function ( a, i ) {
			if ( a && a.title ) {
				shown.push( { action: 'a' + i, title: String( a.title ).slice( 0, 30 ) } );
				urls[ 'a' + i ] = a.url || '';
			}
		} );
		if ( shown.length ) {
			options.actions = shown;
			options.data.actionUrls = urls;
		}
	}

	event.waitUntil( self.registration.showNotification( title, options ) );
} );

// Defence in depth: a notification may only open a normal web address (http or https), never
// something like javascript: or data:, and click reports may only go to the site that owns the
// subscription (the address this worker was registered with, or the site it is served from).
function wppnSafeUrl( raw ) {
	try {
		const u = new URL( raw, self.location.origin );
		return ( 'http:' === u.protocol || 'https:' === u.protocol ) ? u.href : '/';
	} catch ( e ) {
		return '/';
	}
}
const wppnHubOrigin = ( function () {
	try {
		const rest = new URL( self.location.href ).searchParams.get( 'restUrl' );
		return rest ? new URL( rest ).origin : self.location.origin;
	} catch ( e ) {
		return self.location.origin;
	}
}() );
function wppnIsHub( raw ) {
	try {
		return new URL( raw, self.location.origin ).origin === wppnHubOrigin;
	} catch ( e ) {
		return false;
	}
}

self.addEventListener( 'notificationclick', function ( event ) {
	event.notification.close();
	const notifData = event.notification.data || {};
	// event.action is empty when the notification itself was clicked, and "a0", "a1"... for a button.
	const buttonUrl = ( event.action && notifData.actionUrls && notifData.actionUrls[ event.action ] ) ? notifData.actionUrls[ event.action ] : '';
	const url = wppnSafeUrl( buttonUrl || notifData.url || '/' );

	const openOrFocus = clients.matchAll( { type: 'window' } ).then( function ( windowClients ) {
		for ( const client of windowClients ) {
			if ( client.url === url && 'focus' in client ) {
				return client.focus();
			}
		}
		if ( clients.openWindow ) {
			return clients.openWindow( url );
		}
	} );

	// Runs alongside opening the window, not before it — a slow or
	// failed tracking request should never delay the click-through.
	// Which button was pressed (0, 1, 2), or -1 for a click on the notification itself.
	const btnIndex = ( buttonUrl && /^a[0-9]$/.test( event.action ) ) ? parseInt( event.action.slice( 1 ), 10 ) : -1;
	const trackClick = ( notifData.clickUrl && notifData.id && wppnIsHub( notifData.clickUrl ) )
		? fetch( notifData.clickUrl, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify( Object.assign( { id: notifData.id, tk: notifData.tk || '' }, btnIndex >= 0 ? { btn: btnIndex } : {}, notifData.variant ? { variant: notifData.variant } : {} ) ),
			keepalive: true,
		} ).catch( function () {} )
		: Promise.resolve();

	event.waitUntil( Promise.all( [ openOrFocus, trackClick ] ) );
} );

function urlBase64ToUint8Array( base64String ) {
	const padding = '='.repeat( ( 4 - ( base64String.length % 4 ) ) % 4 );
	const base64 = ( base64String + padding ).replace( /-/g, '+' ).replace( /_/g, '/' );
	return Uint8Array.from( [ ...atob( base64 ) ].map( ( c ) => c.charCodeAt( 0 ) ) );
}

// Browsers occasionally invalidate/rotate a push subscription on their
// own (token refresh, vendor policy) and fire this event so the site can
// transparently re-subscribe. Without handling it, an affected visitor
// would simply stop receiving notifications — invisibly, with no error
// anywhere — until the old endpoint eventually starts returning 404/410
// on some future send and gets pruned server-side, at which point
// there's still no automatic way back for them. This closes that gap.
self.addEventListener( 'pushsubscriptionchange', function ( event ) {
	const params  = new URLSearchParams( self.location.search );
	const restUrl = params.get( 'restUrl' );
	const vapid   = params.get( 'vapidKey' );

	// Some browsers hand back the exact key the old subscription was
	// created with on event.oldSubscription.options — that's guaranteed
	// correct (it's literally what was used originally), so prefer it
	// over re-deriving one from the config in the registration URL, which
	// only serves as a fallback for browsers that don't provide it.
	const oldOptions = event.oldSubscription && event.oldSubscription.options;
	let applicationServerKey = oldOptions && oldOptions.applicationServerKey;

	if ( ! applicationServerKey ) {
		if ( ! vapid ) {
			// Nothing usable to resubscribe with (e.g. this worker was
			// registered by an older version of subscribe.js before this
			// was added). Nothing more we can do from inside the worker —
			// the subscriber will get a fresh, config-bearing registration
			// automatically next time they load a page with the current
			// subscribe.js on it.
			return;
		}
		applicationServerKey = urlBase64ToUint8Array( vapid );
	}

	const resubscribe = self.registration.pushManager.subscribe( {
		userVisibleOnly: true,
		applicationServerKey: applicationServerKey,
	} ).then( function ( subscription ) {
		if ( ! restUrl ) {
			return; // resubscribed locally, but this worker instance has nowhere known to report it to
		}
		return fetch( restUrl + '/subscribe', {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify( subscription.toJSON() ),
		} );
	} ).catch( function () {
		// Best-effort. If this fails, the subscriber simply stops
		// receiving pushes and is pruned server-side once their old
		// endpoint starts 404/410-ing on a future send — no worse off
		// than before this handler existed.
	} );

	event.waitUntil( resubscribe );
} );
