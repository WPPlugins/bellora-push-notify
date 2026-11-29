# Changelog

## 1.23.4
- Fixed popups and the Dashboard preview being far too wide when the popup position is not Center (the card now keeps its width, 360px by default).
- Campaigns tab shows the reason when a send fails (for example push keys that do not match old subscribers).

## 1.23.3
- Premium features tab simplified: Premium features only, each with a preview; removed the tick boxes, the "Premium only" switch and the free-feature cards. Plugins page now shows Settings and Premium features links.

## 1.23.2
- Subscribers tab is paginated. Push requests are sent through the WordPress HTTP API (Requests::request_multiple) instead of raw cURL. Removed the one-million per-send cap.
- Optional "Go Premium" link on the Plugins page and a text-only Premium card on the Dashboard and Notification tabs (plugin screens only, no locked controls).
- New last tab, "Premium features": a card grid you can filter and search, with a personal tick list and a picture preview for each of the 18 Premium features. Information only, nothing is locked and nothing is saved or sent.

## 1.23.1
- Renamed to Bellora Push Notify (`bellora-push-notify`). WordPress.org free edition: unlimited subscribers and sends, popup designs 1-2, bell, shortcodes, basic campaign stats, simple notification send. Licensing, trials and locked features removed.
- `ABSPATH` guard in every PHP file; external services documented in the readme.

## 1.22.1
- Popup position applies to every design (forced alignment per position, flush/sheet helper classes, edge tab mirrors on the left).

## 1.22.0
- Per-design built-in wording (`wppn_design_default_copy`), per-design saved edits (`wppn_design_copy` option). Existing custom wording is moved to the active design once.
- Box size and spacing settings (`wppn_box_*` options, `WPPN.box`) with CSS overrides that only apply when set.
- Compact design picker; removed the Use sample text button.

## 1.21.1
- Design cards show per-design sample copy; `Use sample text` fills the text fields; `View on my site` opens a design on the live site via `?wppn_design=N` (admins only, preview only).
- Close mark after Allow in 25/36/37; widths follow Popup width; logo-hide keeps the bell UI of 24/28/29/34/36/37; design 33 is a card from 768px; Slim bar capped in width.

## 1.21.0
- 17 new popup designs (21-37). Dashboard > popup text has new fields for their extra text. Topic list and Interest chips both feed the Audience > Interests filter.
- Design 27 keeps the card open after Allow and points at the browser box (desktop only; phones skip the guide).
- Inline card: optional `badge` attribute.

## 1.20.2
- Fix: designs 17 and 19 no longer squeeze the headline into a one-letter-wide column on narrow screens or in the Dashboard mobile preview. Text keeps a minimum width, buttons wrap under it.

## 1.20.1
- Mobile text overlap fix: explicit line-height, wrapping and spacing for the popup headline, text, subscriber line and trust line. The subscriber line no longer uses a negative margin.
- Designs 19 and 17 stack text and buttons on narrow phones.

## 1.20.0
- Popup designs 18 Reward, 19 Social proof bar, 20 Interest chips.
- Inline subscribe card: `[wppn_subscribe_card]` shortcode and `<div data-wppn-inline-card>` placeholder for any site using the embed script.
- Subscribers table: new `interests` column (schema rev 7, added by dbDelta on update). Interests are saved from design 20 and usable as an Audience filter.
- Settings: Reward badge text, Interest chips list.

## 1.19.0
- **3 new popup designs:** 15 Benefit + preview (mock notification inside the popup), 16 Slide-in left, 17 Sticky pill. Design count is now 17.
- **Popup trigger options** (Dashboard > Timing > Show the popup): after the delay (default, unchanged), after scrolling a chosen depth (10-90%), or exit intent. Exit intent needs a mouse; touch devices use the delay. Short pages that cannot scroll fall back to the delay. Exit intent ignores the first 3 seconds on a page.
- **Trust line** (optional): small line under the buttons, such as "No spam. Unsubscribe any time." Empty by default, so existing sites look the same after updating.
- **Subscriber count line** (optional): "Join {count} subscribers" using the real count from the subscribers table, cached for one hour, shown only once the count reaches your minimum (default 100).
- **Sample notification text** setting for design 15.
- No database changes. All new settings are options with safe defaults.

## 1.18.5
- **WooCommerce HPOS compatibility declared** (`custom_order_tables`). Orders are only accessed through `wc_get_order()`, so no code change was needed beyond the declaration.
- Added `WC requires at least: 8.0` and `WC tested up to: 11.3` headers.
- Tested up to WordPress 7.1. PHP files pass `php -l` on PHP 8.3 with all deprecations enabled and use no syntax newer than PHP 7.4.
- No database changes.

## 1.18.4 (standalone edition)
- Removed the Freemius SDK (`vendor/freemius`). No licence checks, no account/opt-in screens, no requests to any licensing server.
- All former Premium features are unlocked. A small local class (`includes/class-wppn-edition.php`) replaces the SDK so `wppn_fs()` keeps working.
- Uninstall cleanup now uses WordPress's own `register_uninstall_hook`.
- No database changes. Installs over the existing `push-notify` folder and keeps subscribers and settings.

## 1.18.0
- **New Pro Feature — Revenue Tracking Dashboard.** Shows *"Push notifications recovered $X this month"* on the Dashboard with automatic WooCommerce order attribution (abandoned carts, campaigns, welcome series) and per-campaign revenue in the Campaigns tab.
- **New Pro Feature — Automated Welcome Series.** Configure up to 3 automatic drip notifications after a visitor subscribes (e.g., after 5 minutes, 1 day, and 3 days).
- **New Pro Feature — Send in Subscriber's Local Timezone.** Captures each subscriber's UTC offset on subscribe and delivers campaigns at your chosen local hour (e.g., 10:00 AM in each subscriber's timezone).
- **New Pro Feature — A/B Testing Campaigns.** Split-test Variant A vs. Variant B (title, message, banner image) on a 10%–50% sample and automatically send the winning variant by CTR to the rest of your audience.
- **WordPress.org compliant Free version (no subscriber cap).** Removed the 200-subscriber per-send cap from the Free tier so Free sends to all subscribers without artificial limits.
- **Freemius Free / Pro split.**
  - **Free:** Popup & floating bell with 3 designs (Classic, Bottom bar, Gradient), manual send to all subscribers (no cap), basic auto-send when a post is published, basic campaign stats (sent, delivered, clicked), and basic subscriber list.
  - **Pro:** WooCommerce automations (abandoned cart, back-in-stock, price drop, new order), audience segments & saved segments, campaign scheduling & repeating campaigns, action buttons & per-button click stats, all 14 popup designs with interactive Desktop/Mobile preview, subscriber backup/restore/import/export (CSV, XLSX, VAPID push keys), non-WordPress custom site embed script & send API, high-speed hosting presets for large lists, and auto-send combined with segments & buttons.
- **Tasteful on-click upgrade prompts.** Removed the permanent upgrade banner from the Dashboard; clicking a locked Pro item in Free opens a clean modal explaining that feature.
- No database changes.

## 1.17.1
- **Popup design previews.** Top bar, Bottom bar and Bottom sheet are now normal tiles like the other designs. Every design has a Preview button that opens a window showing it on a desktop browser or a phone, with your own text, logo, colours and width.
- Fixed: full-width popup buttons (such as the Bottom sheet's Allow button) could run past the card edge on themes that do not set border-box sizing.
- The Preview button no longer depends on the icon font, so the eye icon stays level with the word Preview whatever the theme or other plugins do to buttons.
- The Preview window opens above the whole admin screen, and its Desktop, Mobile and Close buttons keep working whatever other plugins load. The preview code lives in its own file (`assets/js/admin-preview.js`).
- No database changes.

## 1.17.0
- **Push keys backup and import.** Subscribers tab > Push keys: download this site's push keys (a small private JSON file) and import an existing key pair (keys file, two pasted keys, or a PEM private key). The pair is checked before anything is saved: the public key must belong to the private key and be a P-256 key. If the site already has subscribers, a confirmation is required, because replacing the keys makes earlier subscribers unreachable.
- **Honest import.** The subscriber CSV backup now has a `vapid_key_id` column (a short, non-secret fingerprint of the push key). Importing a CSV warns when its subscribers were created with different keys than this site uses, or when the file has no key information (for example from another plugin). Older backups without the column still import.
- **Key ID** shown under Subscribers > Push keys and in the Connect tab, so two sites can be compared.
- Visitors whose browser holds a subscription made with different push keys are re-subscribed automatically on their next visit (also in the custom-site snippet).
- Import card and backup card wording corrected: a list only receives notifications when the push keys match and the website address is the one visitors subscribed on.
- No database changes.

## 1.16.0
- **Edit scheduled campaigns.** Campaigns tab > Edit opens the form filled in; change anything, re-time it, or send it now.
- **Repeating campaigns.** Daily / weekly / monthly (monthly keeps the original day of the month), optional end date. Each run creates the next as a new scheduled campaign; cancelling the waiting one ends the series. Missed runs are skipped. Repeat runs are not counted against the notification limit.
- **Buttons and segments for automatic notifications.** One action button plus a saved-segment audience for auto-send on publish and for WooCommerce new order / back in stock / price drop. A deleted saved segment pauses those sends instead of widening the audience.
- Database: `wppn_sends` gains `repeat_rule`, `repeat_until`.

## 1.15.0
- **Per-button click stats.** Each action button press is counted and listed under the campaign's Clicks in the Campaigns tab (still included in the total). New table `wppn_button_clicks`; rows are deleted with the campaign. Counting needs the browser to have loaded the updated service worker.
- **Saved segments.** Name and save the current audience filters, then load or delete them from the Notification tab (up to 50).

## 1.14.0
- **Scheduling.** A campaign can be sent now or scheduled for a date and time (site timezone, up to one year ahead). Scheduled campaigns show in Campaigns with a "Scheduled" status, and can be sent early ("Send now") or cancelled. An exact-time cron event plus a 5-minute safety net start them; the audience is counted again at send time.
- **Segmentation.** Send to everyone or only a segment: country, device (mobile / tablet / desktop), browser, when the person subscribed (in the last N days / more than N days ago), and the page they subscribed from. A live "reaches N subscribers" count updates as filters change. Existing subscribers get device/browser filled in automatically in the background.
- **Action buttons.** Up to 3 editable buttons ("Get the deal", ...) under the notification, each with its own link (blank = the campaign link), shown in the live preview. Shown by Chrome, Edge and Android browsers (desktop Chrome/Edge usually show 2); Firefox and Safari ignore them.
- Database: `wppn_sends` gains `buttons`, `segment`, `scheduled_at`; `wppn_subscribers` gains `device`, `browser`. Created/updated automatically on update.
- Campaigns "Reuse" now also copies buttons and segment.
