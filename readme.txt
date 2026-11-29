=== Bellora Push Notify ===
Contributors: wppushnotifypro
Tags: push notifications, web push, notifications, subscribers, browser notifications
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.23.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Self-hosted web push notifications for WordPress. No subscriber limits, no sending service, all data stays on your own site.

== Description ==

Bellora Push Notify lets visitors subscribe to browser push notifications (desktop and Android, plus iPhone/iPad when the site is added to the Home Screen) and lets you send them messages directly from your WordPress dashboard.

Everything runs on **your** server. Subscriber data is stored in your own database and notifications go straight from your site to each browser vendor's push gateway. There is no account, no licence key and no monthly fee, and every feature below works as soon as you activate the plugin.

= Features =

* **Unlimited subscribers and sends**: no artificial cap, no account and no licence key.
* **Two popup designs** (Classic and Bottom bar) with live preview and control of colours, wording, box size and position.
* **Floating bell and shortcodes**: `[wppn_subscribe_button]` and `[wppn_subscribe_card]`.
* **Simple notification send**: title, link and message, with a live preview.
* **Basic campaign stats**: sent, failed and click counts, plus a subscriber list with browser, device and country.
* **Privacy friendly**: no IP addresses stored, optional country lookup is off by default.

= Bellora Push Notify Premium =

Premium is a separate plugin, sold on [wppushnotify.com](https://wppushnotify.com), for sites that need more: 37 popup designs, auto-send on publish, audience segments, scheduled and repeating campaigns, action buttons, A/B tests, WooCommerce automations and more. This free plugin works on its own and never asks for a key.

= Requirements =

HTTPS is required (a browser rule). The PHP `openssl` extension with P-256 support is required to create the push keys and encrypt messages; the Compatibility tab checks this.

== Installation ==

1. Upload the `bellora-push-notify` folder to `/wp-content/plugins/`, or install the zip from **Plugins > Add New > Upload Plugin**.
2. Activate the plugin.
3. Open **Push Notifications** in the admin menu. The Dashboard tab has the popup and bell settings.
4. Make sure your site uses **HTTPS**.
5. Visit your site in a normal (non-private) browser window, allow notifications, then send a test from the **Notification** tab.

== Frequently Asked Questions ==

= Is there a subscriber or sending limit? =

No. The plugin sends to all of your subscribers.

= Does it work without HTTPS? =

No. Web Push requires HTTPS in every browser. This is a browser rule, not a plugin setting.

= Does it work on iPhone and iPad? =

Yes, on iOS and iPadOS 16.4 or later, but Apple only allows web push for a site that has been added to the Home Screen. The plugin provides the required web app manifest.

= Is subscriber data shared with anyone? =

No. It stays in your database. See the Privacy section for the one optional exception.

= What happens to my data if I delete the plugin? =

Nothing, unless you tick the "On uninstall" delete option in the Compatibility tab first. This protects your subscriber list and keys from an accidental delete-and-reinstall.

= Nothing shows up for visitors. =

The most common causes are an HTTP (not HTTPS) site, Prompt Style set to "Button", or a caching plugin serving an old copy of the service worker. See the included `TROUBLESHOOTING.md` or https://wppushnotify.com/troubleshooting.html

== External services ==

This plugin contacts the services below. Nothing is contacted when the plugin is activated, and no data is sent to the plugin author.

**1. Browser push services (required to deliver notifications)**

Web Push works by sending each encrypted message to the push service run by the subscriber's browser vendor. The plugin only sends to an address the subscriber's own browser supplied when they allowed notifications, and only to these hosts (anything else is refused):

* Google Firebase Cloud Messaging for Chrome, Edge, Opera, Brave and Samsung Internet (`fcm.googleapis.com`, and the older `android.googleapis.com`). Terms: https://policies.google.com/terms and https://firebase.google.com/terms. Privacy: https://policies.google.com/privacy
* Mozilla push service for Firefox (`updates.push.services.mozilla.com`). Terms: https://www.mozilla.org/about/legal/terms/mozilla/ Privacy: https://www.mozilla.org/privacy/
* Apple Web Push for Safari (`web.push.apple.com`). Terms: https://www.apple.com/legal/internet-services/terms/site.html Privacy: https://www.apple.com/legal/privacy/
* Microsoft Windows Notification Service for older Edge (`notify.windows.com`, `wns.windows.com`). Terms: https://www.microsoft.com/servicesagreement Privacy: https://privacy.microsoft.com/privacystatement

What is sent and when: when you send a notification, or an automatic notification fires, the notification text is encrypted (RFC 8291) and sent to the subscriber's push address together with a signed VAPID token (RFC 8292) that identifies your site. The push service also sees the subscriber's IP address and your server's IP address, as with any web request.

**2. ipwho.is (optional, off by default)**

If you tick the ipwho.is country lookup box on the **Dashboard** tab, then when a new visitor subscribes their IP address is sent once to `https://ipwho.is/` to find the country code. The IP address is not stored by the plugin. Leave the setting off to avoid any contact. The address can be changed or disabled with the `wppn_country_lookup_url` and `wppn_country_lookup_enabled` filters. Terms: https://ipwhois.io/terms Privacy: https://ipwhois.io/privacy

**3. Support message (only when you press Send Message)**

The **Help** tab can email a support message to the plugin author through your own site's mail. It contains the address and message you type plus your site address and plugin, WordPress and PHP versions. Nothing is sent unless you press the button.

== Privacy ==

The plugin stores, for each subscriber: the technical subscription address and keys supplied by the browser, browser and device type, the subscription date, the country, and optionally the page address and chosen interests. It does not store IP addresses.

The plugin adds suggested wording to **Settings > Privacy > Policy Guide**.

== Changelog ==

= 1.23.4 =
* Fixed popups and the Dashboard preview being far too wide when the popup position is not Center. Campaigns tab now explains why a send failed.

= 1.23.3 =
* Premium features tab simplified: Premium features only, with a preview for each; no tick boxes. Plugins page shows Settings and Premium features links.

= 1.23.2 =
* Subscribers list is paginated; push requests now use the WordPress HTTP API; removed the per-send recipient cap; added optional links to Premium and a "Premium features" tab (information only) on the plugin's own screens.

= 1.23.1 =
* Renamed to Bellora Push Notify. Free edition: unlimited subscribers and sends, two popup designs, bell, shortcode, basic stats and a simple send.

= 1.22.1 =
* Fixed: Popup position now moves every design (including 17 to 37) to the corner or side you choose. Center keeps each design's own place.

= 1.22.0 =
* New: every popup design now has its own built-in wording, so designs no longer all say the same thing. Edit the words and each design remembers them.
* New: full control of box size under Dashboard > Box size and spacing: width for desktop and phones, minimum height, inner spacing, corner roundness, button height and text size, logo size and distance from the screen edge. Works for every design.
* Changed: the design picker cards are smaller. The Use sample text button is gone because choosing a design now shows its own words.

= 1.21.1 =
* New: Dashboard > design cards show each design's own sample wording, with a "Use sample text" button that fills your text boxes, and a "View on my site" link that opens that design on your real site (admins only, nobody is subscribed).
* Fixed: the small close mark in designs 25, 36 and 37 now comes after Allow, not before it.
* Fixed: designs 21 to 37 follow Dashboard > Popup width; Hide logo no longer removes the bell tab and panel they need; Full-screen welcome becomes a centred card on tablets and desktops; the Slim bar no longer stretches across wide screens.

= 1.21.0 =
* New: 17 more popup designs (21 to 37), for phones and desktops: Native alert, Notification banner, Benefits sheet, Toggle row, Bell with tip bubble, Slide to allow, Arrow guide, Split panel, Edge tab, Sample stack, Topic list, Personal note, Full-screen welcome, Chat bubble, Stock alert, Slim bar and Top pill.
* New: editable extra text for the new designs in Dashboard > popup text (checklist lines, sample notifications, topic descriptions, sender name, role and picture, slide label, arrow-guide text).
* New: the inline card accepts a badge, for example [wppn_subscribe_card badge="Out of stock" button="Notify me"].

= 1.20.2 =
* Fixed: in the Sticky pill (17) and Social proof bar (19) designs the headline could be squeezed into a one-letter-wide column on narrow screens and in the Dashboard mobile preview. The text now keeps a minimum width and the buttons drop to a second row when there is no room.

= 1.20.1 =
* Fixed: popup text could overlap on phones. Headline, text and the subscriber line now have their own line height and spacing, so a theme's tight line-height or margin rules can no longer stack the lines on top of each other.
* Fixed: Social proof bar (design 19) and Sticky pill (design 17) stack neatly on narrow screens.

= 1.20.0 =
* New: Popup design 18 (Reward), 19 (Social proof bar) and 20 (Interest chips). Interest choices are saved per subscriber and can be used in Notification > Audience.
* New: Inline subscribe card. Use the [wppn_subscribe_card] shortcode in WordPress, or <div data-wppn-inline-card></div> on any website that uses the embed script.
* New: Reward badge text and interest topics settings in the Dashboard.
* Changed: Database gets one new column (interests); it is added automatically on update.

= 1.19.0 =
* New: Three more popup designs: Benefit + preview (shows a sample notification), Slide-in left, and Sticky pill.
* New: Choose when the popup appears: after the delay, after the visitor scrolls a set depth, or on exit intent (desktop mouse; phones use the delay).
* New: Optional trust line under the buttons, and an optional subscriber-count line that uses your real count and only appears once you reach a minimum you choose.

