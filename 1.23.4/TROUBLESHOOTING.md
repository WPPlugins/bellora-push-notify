> The latest version of this guide, with search, is at https://wppushnotify.com/troubleshooting.html

# Bellora Push Notify — Troubleshooting Guide

## "Nothing shows up" (no popup, no bell, no button working)

### Step 1 — Check your Prompt Style setting
WordPress Admin → **Push Notifications → Settings**. If "Prompt Style" is
set to **Button only**, nothing appears automatically — you need to place
the `[wppn_subscribe_button]` shortcode somewhere for visitors to click.
Set it to **Bell**, **Automatic**, or **Automatic + bell** if you want
something to appear on its own.

### Step 2 — Confirm the site is on HTTPS, on every hostname you test
Push notifications require a secure context — no exceptions, in any
browser. If you test via both a `www` and non-`www` version of your
domain, a staging subdomain, or an IP address, double-check the SSL
certificate actually covers that exact hostname. A mismatched or missing
cert on just one variant explains it working on one URL and not another.

### Step 3 — Don't test in Incognito/Private Browsing and draw conclusions from it
Incognito always starts from a completely clean slate: no cached JS/CSS,
no previously-registered service worker, no prior Notification permission
decision, no old cookies/localStorage. If something works in Incognito but
not in your normal browser profile on the same device, that's a strong
signal your normal profile has **stale state** left over from earlier
testing — not that Incognito mode "works better." See Step 5 below.

Also, if you're testing two different sites' subscribe flows back-to-back
in the *same* browser app, be aware Chrome tracks your aggregate
prompt-dismissal behavior across **all** sites in that profile — dismiss
or deny enough prompts anywhere, and Chrome can quietly downgrade future
prompts (for any site, including ones you haven't touched yet) from a
real popup to a small, easy-to-miss icon in the address bar. Check
`chrome://settings/content/notifications` on the test device — if it says
"Use quieter messaging" instead of "Ask before sending," that's Chrome
throttling, not a bug in this plugin.

### Step 4 — Open your browser console
On the live page, press F12 (or right-click → Inspect) and open the
Console tab. Reload the page. Any line starting with `WPPN:` tells you
exactly what's wrong — most commonly a caching/optimization plugin
stripped or reordered the small inline script this plugin depends on, or
the browser itself doesn't support the Push API (see Step 6).

On mobile, Chrome supports remote debugging: connect the phone via USB,
open `chrome://inspect` on a desktop Chrome, and inspect the mobile tab's
console live — much faster than guessing.

### Step 5 — Clear stale state on your actual test devices
This is the single most important step if you've been repeatedly testing
on the same real phone/desktop while making changes to the site.

- **Check the permission itself first.** Open the site, tap the
  padlock/info icon next to the address bar, and look at the Notifications
  permission specifically. If it already says **Blocked**, no popup will
  ever show again automatically — browsers never re-ask once denied, by
  design, and no code (this plugin's or anyone else's) can override that.
  The visitor has to reset it themselves.
- **Unregister the old service worker.** Desktop: DevTools → Application →
  Service Workers → Unregister. Mobile Chrome: Site settings → Clear &
  reset. This also clears the stale registration and old
  localStorage/cookie decision state, and resets the permission to
  "default" so the popup is eligible to appear again.

### Step 6 — Confirm the browser actually supports Web Push
A regular Safari tab on iOS **cannot** receive push notifications, on any
site, from any plugin — this is an Apple platform restriction, not
something fixable in code. iOS Safari only supports it once the site has
been added to the Home Screen (iOS 16.4+) and opened from there.

## "It works sometimes but not other times" (flaky/inconsistent)

This pattern almost always means a caching layer is serving different
visitors different snapshots of the page:

1. **Purge every layer of server-side caching** — not just the WordPress
   cache plugin (WP Rocket, LiteSpeed Cache, WP Super Cache, W3 Total
   Cache, SG Optimizer), but any CDN/reverse proxy in front of the site
   too (Cloudflare, etc.). This plugin tries to auto-purge known cache
   plugins on activation/settings changes, but a full manual purge is
   still the right first step after any update.
2. **Check for a half-configured "cache by device type" setting** in your
   caching plugin or CDN. If it's partially enabled, mobile visitors can
   intermittently receive a cached desktop-generated page (or vice versa)
   that behaves differently than expected.
3. **A JS "combine/defer/delay" optimization setting** can reorder when
   `subscribe.js` runs relative to the small inline script that provides
   its configuration data, causing it to silently do nothing on some page
   loads and not others depending on load timing. If you see
   `WPPN: subscribe.js loaded without its config data (WPPN is undefined)`
   in the console, this is the cause — exclude `subscribe.js` (and the
   inline script right before it) from that optimization feature.

## "The service worker / manifest / bell icon doesn't load"

- The service worker is served by WordPress itself at `/?wppn_sw=1` (and at your service worker path when pretty permalinks work), so no extra PHP file is involved. If a caching plugin serves an old copy, exclude that URL from the cache and clear it.
- If push notifications appear to send but the notification (or the "Add
  to Home Screen" install prompt on iOS/Android) shows no icon, set a Site
  Icon under **Settings → General** — sites without one fall back to this
  plugin's bundled default icon, but a custom one is used automatically
  once set.
- If notifications aren't reaching subscribers on a **large list** (past
  the first batch), and your host disables `DISABLE_WP_CRON` by default
  (common on some managed hosts), check **Push Notifications → Advanced**
  for a warning about it — background sends depend on WP-Cron actually
  running. This plugin automatically retries a stalled send whenever
  anyone visits wp-admin, but a real system cron job hitting
  `wp-cron.php` periodically is faster and more reliable.

## "A subscriber on another domain/subdomain can't subscribe" (CORS)

If you're using the custom-site integration (a separate, non-WordPress
site subscribing to this WordPress site's push feed), that origin must be
added under **Advanced → Allowed external domains**, entered exactly as
the browser sends it (scheme + host, no trailing slash — e.g.
`https://example.com`, not `https://example.com/` or `example.com`).

**Easier setup:** under **Push Notifications → Custom Sites** you can add one script tag to
the custom site instead of writing the subscribe code yourself, and the same page lists
every address and example for the send and event API.

## "The send or event API says 401, 'Invalid API key'"

* Make a key under **Push Notifications → Custom Sites**. It is shown only once; if you
  lost it, make a new one (the old one stops working).
* Some hosts remove the `Authorization` header before it reaches WordPress. Send the same
  key as `X-WPPN-Key: your-key` instead.
* After 20 wrong attempts from one network the API answers 429 for about ten minutes.
* Call the API from your server, not from a visitor's browser, so the key stays secret.

## "Cart reminders never arrive from my custom site"

* The visitor must be subscribed in that same browser, and the page must call
  `WPPNEmbed.linkCart(cartId)` after the cart changes. `cartId` must be a random string of
  16 to 64 letters or numbers.
* Your server must also send `cart_update` with the item names, and `cart_clear` when the
  order is paid. The reminder goes out after the delay set on the Custom Sites page, and
  WP-Cron must be running.

## Still stuck?

Turn on **Debug mode** under Advanced settings, reproduce the issue, and
check your server's PHP error log for lines prefixed
`[Bellora Push Notify]` — every failed send is logged there with the
actual HTTP status/error the push service returned, which is usually more
specific than anything visible from the browser side.
