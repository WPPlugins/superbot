=== SuperBot AI Chatbot & Live Chat ===
Contributors: superbotai
Tags: chatbot, ai chatbot, woocommerce, live chat, customer support
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
WC requires at least: 8.0
WC tested up to: 11.1
Stable tag: 1.3.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI chatbot and live chat for WordPress and WooCommerce. Answers visitors from your own content, checks order status, and hands off to your team.

== Description ==

SuperBot adds an AI chatbot and live chat to your WordPress site. It answers visitors from your own pages, policies and approved answers, links to the source it used, and passes the conversation to your team when a person is needed.

**What your visitors get**

* Answers from your own content at any hour, with a link to the page the answer came from.
* On WooCommerce stores, answers about your products from your catalog, and order status with an order number and the matching billing email.
* A person when they ask for one. The chat carries on with your team, with the earlier messages attached.
* A widget in their language, from 35 selectable widget languages.

**What you get**

* One shared inbox for AI and live conversations, for an unlimited team on every plan.
* Training you control: add pages, policies, FAQs and documents, approve exact answers, and test a question before visitors ask it.
* A widget that matches your site: colour, label, greeting and position.
* A free plan with 200 conversations a month. Starter is $25 a month for 2,000 conversations and Pro is $60 a month for unlimited conversations. Every plan includes every feature.

AI answers can be incomplete or wrong. Review your content and test the questions your customers ask before you launch; your team can take over any conversation.

**Set up in three steps**

1. Install and activate the plugin.
2. Create a free SuperBot account and copy your Site ID from Dashboard -> Setup Guide.
3. Paste the Site ID on the SuperBot AI screen, enable the widget and save. The chat appears on your public site.

The widget, inbox, training and billing are managed in your SuperBot workspace at [superbotapp.ai](https://superbotapp.ai/ai-chatbot-for/wordpress). You can also test SuperBot on your own WordPress site with zero sign-up at [superbotapp.ai/try](https://superbotapp.ai/try).

**For WooCommerce**

The plugin exposes secure, read-only feeds that SuperBot uses for product and order answers once you add them to your SuperBot workspace. The catalog supports pagination and optional variation details; order lookup requires both the order number and the exact billing email.

**Plugin features**

* One-field widget setup: paste your SuperBot Site ID and the chat widget appears on your public site.
* Enable/disable switch and per-page hiding by slug or ID.
* Secure store metadata, catalog, and order-status feeds with a site-specific token.
* Catalog paging, categories, prices, stock state, images, URLs, SKUs, and optional variants.
* Order lookup by the order number your customer actually has, including stores that use sequential order numbers.
* WooCommerce High-Performance Order Storage (HPOS) compatibility.
* Feed token rotation from WordPress admin if a URL is ever shared accidentally.
* Works without WooCommerce too: the catalog feed then exposes posts and pages, while order lookup stays disabled.

**What the plugin does not do**

It stores no customer conversations in your database, creates no tables, and does not track your visitors. It stores three options: your settings, one read-only feed token and the version that last reported its connection. Uninstalling removes all three.

== External services ==

This plugin connects to SuperBot at `superbotapp.ai` to provide the chat widget.

* What it does: after you enter a Site ID and enable the widget, public pages load the SuperBot widget script. Messages typed by visitors are sent to and processed by SuperBot.
* What data is sent and when: no data is sent until you add a Site ID. After that, public pages load the widget when it is enabled, and the plugin sends a short connection notice to `superbotapp.ai/api/plugin/status` when you save or change the Site ID, once after each plugin update, and when you deactivate or delete the plugin. The notice contains only the event, your Site ID, your site address, and the plugin, WordPress and WooCommerce versions, so your SuperBot dashboard knows which sites are connected. Store feeds are only read when you explicitly copy their private URLs into your SuperBot configuration.
* Service provider: SuperBot - [terms of service](https://superbotapp.ai/legal/terms), [privacy policy](https://superbotapp.ai/legal/privacy).

== Installation ==

1. Install and activate the plugin through the WordPress Plugins screen, or upload the `superbot` folder to `/wp-content/plugins/`.
2. Create a free account at [superbotapp.ai](https://superbotapp.ai/ai-chatbot-for/wordpress) (or test your site live first at [superbotapp.ai/try](https://superbotapp.ai/try)) and open Dashboard -> Setup Guide to copy your Site ID. The plugin's SuperBot AI screen links straight there.
3. In WordPress, go to SuperBot AI, paste the Site ID (or the whole install snippet), enable the widget, and save. Then open your site and ask the chat a question.
4. Optional: copy the Store metadata, Products, and Orders API URLs into SuperBot Dashboard -> Settings -> AI Connect.
5. Keep those URLs private. If one is ever shared, rotate the feed token from the SuperBot AI settings page and update the dashboard connection.

== Frequently Asked Questions ==

= Do I need a SuperBot account? =

Yes. The widget and all SuperBot product features are configured in your SuperBot workspace at superbotapp.ai.

= Does this work without WooCommerce? =

Yes. The chat widget works on any WordPress site. Without WooCommerce, the catalog feed shares published posts and pages, and order lookup is unavailable.

= Is customer order data protected? =

The feed requires a site-specific private token. It returns order details only when the caller supplies both an order number and the exact billing email. It never returns addresses, payment details, or the billing email itself. Order lookups are also rate limited per IP address, so a leaked token cannot be used to guess which email belongs to which order.

= Can I send the token as a header instead of in the URL? =

Yes, and it is the better option. Every endpoint accepts `X-Superbot-Token`. The `?token=` form still works because existing connections were set up that way, but a token in a query string ends up in server and proxy access logs.

= Does the plugin call external services? =

Only after you add a Site ID: public pages then load the widget from superbotapp.ai and visitor chat messages are processed by SuperBot, and the plugin sends a short connection notice (event, Site ID, site address, versions) when you connect, update, deactivate or delete it. See External services.

= Can I hide the chat on certain pages? =

Yes. Enter comma-separated page slugs or IDs in "Hide on specific pages".

= Can I control where the widget appears in code? =

Yes. Return false from the `superbot_ai_show_widget` filter to suppress it for a request, and use `superbot_ai_product_feed_item` to adjust a product before it is sent.

== Screenshots ==

1. The chat widget answering a visitor's question from the site's own products, pages and policies.
2. Human handoff: a teammate joins the same chat when a visitor asks for a person.
3. The shared SuperBot inbox, where your team replies, assigns an owner and sets priority.
4. Order status in the chat: a shopper looks up an order with its number and matching email.
5. Widget design: match the chat to your brand's colour, label and greeting.
6. Multilingual chat: the widget speaks your visitors' language.

== Changelog ==

= 1.3.5 =
* Translation-ready: the plugin now ships a translation template (languages/superbot.pot) so the admin screens can be translated into your site language.

= 1.3.4 =
* Easier setup: a one-time notice after activation points to the setup screen, "Get your Site ID" now leads to sign-up for new users, and the Site ID is checked when you save (pasting the whole install snippet also works).
* Save and error messages now show on the settings screen, plus a plan summary and quick links to your inbox and a test chat.

= 1.3.3 =
* Security hardening: status updates to SuperBot use WordPress's safe remote request (no internal addresses), and password-protected posts are no longer included in the content feed.

= 1.3.2 =
* The settings screen now opens with a three-step checklist (connect your SuperBot account, widget showing on your site, train your AI), each with its status and one button, so it is always clear what to do next.

= 1.3.1 =
* After a site has been connected for a week, the SuperBot AI settings screen shows a one-time note asking for a WordPress.org review. It appears only on the plugin's own screen, never elsewhere in wp-admin, and either button hides it for good. Nothing is unlocked or withheld either way, and no data is sent.

= 1.3.0 =
* Your SuperBot dashboard now knows which sites are connected: after you add a Site ID, the plugin sends a short connection notice when you connect, update, deactivate or delete it. Nothing is sent before a Site ID is set. Details under External services.

= 1.2.2 =
* Declares compatibility with the WooCommerce block-based Cart and Checkout, so WooCommerce no longer flags SuperBot as incompatible with the default checkout. The plugin does not modify cart or checkout.
* Adds WooCommerce version headers (tested up to WooCommerce 11.1).
* Order lookup by a customer-facing order number (from sequential-numbering plugins) now works on stores using the legacy order storage. WooCommerce ignored the previous query there and logged a "called incorrectly" notice; HPOS stores were unaffected.

= 1.2.1 =
* Text domain is now `superbot`, matching the plugin slug, so the directory can translate the plugin.
* The failed-order-lookup counter is incremented with a single atomic database statement instead of a read-then-write, so concurrent misses cannot slip past the limit.

= 1.2.0 =
* The widget script is now enqueued through WordPress instead of printed into the footer, so caching and optimisation plugins can recognise it.
* Admin CSS and JavaScript moved into enqueued asset files; no inline style, script, or event-handler attributes remain.
* Order lookup now resolves the customer-facing order number, not only the post ID, so stores using sequential order numbers work.
* Order lookups are rate limited per IP address.
* The catalog feed now honours page and per_page without WooCommerce; previously it always returned the 100 most recent items.
* The REST permission check no longer creates a feed token, so an unauthenticated request can no longer cause a database write.
* Token rotation confirmation no longer travels in a URL parameter.
* Tested against WordPress 7.1.

= 1.1.0 =
* Added store metadata endpoint, catalog pagination, public catalog fields, optional variant details, and HPOS-safe store data handling.
* Added feed token rotation and a shared-dashboard connection status card.

= 1.0.0 =
* Initial release: widget injection, settings page, secure products and order-status feeds for AI Connect.

== Upgrade Notice ==

= 1.3.5 =
Translation-ready admin screens (ships a .pot template).

= 1.3.4 =
Easier first-time setup: activation notice, Site ID checked on save, and clearer status messages.

= 1.3.3 =
Security hardening: safer outbound requests, and password-protected posts are left out of the content feed. Recommended for all sites.

= 1.3.2 =
A clearer settings screen: a three-step checklist shows exactly what is left to go live. No new data is sent.

= 1.3.1 =
Adds a one-time, dismissible review note on the SuperBot AI settings screen after a week of use. No new data is sent.

= 1.3.0 =
Connected sites now report connect, deactivate and uninstall to your SuperBot dashboard (event, Site ID, site address, versions only).

= 1.2.0 =
Fixes catalog paging on sites without WooCommerce and order lookup on stores with sequential order numbers. Adds rate limiting to order lookups. Existing Site IDs and feed URLs keep working.

= 1.1.0 =
Adds expanded WooCommerce catalog support and secure token rotation. Existing Site IDs and feed URLs keep working until you rotate the token.
