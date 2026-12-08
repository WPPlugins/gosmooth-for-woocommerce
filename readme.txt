=== GoSmooth for WooCommerce ===
Contributors: salahaz
Tags: ai, whatsapp, instagram, messenger, woocommerce
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
WC requires at least: 9.0
WC tested up to: 11.2

GoSmooth is an AI sales agent that answers your buyers on WhatsApp, Instagram and Messenger and takes their orders, from your WooCommerce catalog.

== Description ==

GoSmooth gives your shop an AI sales agent. It answers your buyers on WhatsApp, Instagram and Facebook Messenger, day and night, shows them your products at your prices, takes their orders in the chat, and hands you the chats that need a person.

This plugin connects your WooCommerce store to GoSmooth, so your agent sells from your real catalog.

= What your agent does in a chat =

* Replies at any hour, in the language the buyer writes in: Darija, Arabic, French or English. It understands voice notes too.
* Sends the product photo and your price, from your catalog. It never invents a price, a discount or a delivery time.
* Gives the delivery fee and days for the buyer's city, from the zones you set.
* Takes the order: the product and its size or colour, the buyer's name, phone and address, and the amount to pay on delivery.
* Hands the chat to you when it needs a person: a complaint, a refund, or a buyer who asks for you. You can take over any chat at any time.

= What connecting your store does =

* Your products, variations, prices, crossed-out prices, stock, images and categories come into GoSmooth and stay in sync.
* A sale made in the chat comes off your WooCommerce stock.
* Orders placed on your store can be confirmed with the buyer on WhatsApp, in their language, and the answer goes back to the order in your store.
* There are no API keys to copy. You approve GoSmooth on WooCommerce's own screen, and the plugin itself never holds the keys. GoSmooth writes back only stock and what the buyer decided; it never edits your products.

= Also included: an Order on WhatsApp button =

A button next to add to cart on your product pages. A buyer taps it and WhatsApp opens with a message that names the product and links to it. Once your store is connected, it opens the number your GoSmooth agent answers on. It also works on its own, without an account: type your WhatsApp number and save.

= Price =

The plugin is free. GoSmooth starts with 15 days free, with no card, on your own catalog. After that it is a paid plan; prices are on https://gosmooth.ai/#pricing.

= In wp-admin =

* A GoSmooth page under WooCommerce, with one button to connect and one to disconnect.
* The connection status: workspace, store and WhatsApp number.
* Button settings: on or off, product pages, cart page, number, label and position.

The plugin is small. It adds no tracking, loads no remote scripts or fonts, and shows no banners in your dashboard.

For developers, two filters change what the button opens: `gosmooth_whatsapp_number` and `gosmooth_whatsapp_message`.

== Installation ==

1. Install and activate WooCommerce.
2. In wp-admin, go to Plugins, Add Plugin, and search for "GoSmooth for WooCommerce". Install and activate it.
3. Go to WooCommerce, GoSmooth, and press Connect to GoSmooth. Sign in or create your GoSmooth account, choose your workspace and approve. You come back to the same page when it is done.
4. To use the WhatsApp button alone, type your WhatsApp number with the country code and save.

== Frequently Asked Questions ==

= Do I need a GoSmooth account? =

No. The Order on WhatsApp button works with any WhatsApp number you type. You need an account only to connect your store to GoSmooth.

= Is GoSmooth free? =

The plugin is free. GoSmooth starts with 15 days free, with no card. After that it is a paid plan; prices are on https://gosmooth.ai/#pricing.

= How should I write my WhatsApp number? =

Digits only, starting with the country code. No plus sign, no spaces and no leading zero. For example 212600000000.

= Why is the button not showing? =

The button shows only when it has a usable number: 8 to 15 digits. Check the number on the GoSmooth page. If you chose "Use my GoSmooth number", check that a WhatsApp number is connected in GoSmooth, or type a number as a fallback.

= Where does the cart button show? =

Under the checkout button of the classic cart page (the `[woocommerce_cart]` shortcode). The Cart block does not print it.

= Why can I not connect? =

GoSmooth connects only to stores that use HTTPS. The button works without HTTPS.

= What happens when I disconnect? =

GoSmooth removes the store connection and the products it imported from this store. Your WooCommerce store is not changed. Your button settings stay.

= What happens when I delete the plugin? =

The plugin tells GoSmooth it was removed, then deletes its settings from your site.

= Does the plugin work with High-Performance Order Storage? =

Yes. The plugin does not read or write orders.

== Screenshots ==

1. The settings page before the store is connected.
2. The connection status once the store is connected.
3. The Order on WhatsApp button on a product page.

== External services ==

This plugin uses two external services.

= GoSmooth (app.gosmooth.ai) =

GoSmooth is the service this plugin connects your store to. Nothing is sent to GoSmooth before you press Connect to GoSmooth. No visitor data is ever sent to GoSmooth by this plugin.

What is sent, and when:

* When you press Connect: your browser goes to app.gosmooth.ai with your store address, the address of the plugin page to come back to, a random one-time value, and the plugin version. When you come back, the plugin sends GoSmooth the one-time code it received, your store address, and the plugin, WordPress and WooCommerce versions.
* When you open the plugin's settings page while connected: a signed status request with the plugin version. This happens at most once every 10 minutes.
* When you press Disconnect, or delete the plugin while connected: a signed disconnect request.

GoSmooth reads your products through WooCommerce's own REST API keys. You approve those keys on WooCommerce's key screen during Connect. The plugin itself never holds them.

GoSmooth terms of service: https://gosmooth.ai/terms-of-service
GoSmooth privacy policy: https://gosmooth.ai/privacy-policy

= WhatsApp (wa.me) =

The Order on WhatsApp button is a link to wa.me, a service of WhatsApp, which is owned by Meta. The plugin does not contact WhatsApp. When a visitor taps the button, their own browser opens wa.me with your WhatsApp number and a message that holds the product name and its address, or the cart items and the cart address. Nothing is sent until the visitor taps the button.

WhatsApp terms of service: https://www.whatsapp.com/legal/terms-of-service
WhatsApp privacy policy: https://www.whatsapp.com/legal/privacy-policy

== Changelog ==

= 1.0.0 =
* First release.
* Order on WhatsApp button for product pages and the cart page.
* Connect, status and disconnect for GoSmooth.

== Upgrade Notice ==

= 1.0.0 =
First release.
