# Changelog

The two most recent releases are also in `readme.txt`; everything older lives here.

## Unreleased

* Added: Shop helper, an AI that finds products, shipping and shop rules for your shoppers. It is off until an administrator opens it, and you can try it in wp-admin first. The AI only picks what to show: its own words are never shown, and prices, stock, shop rules and quotes come from your store. It has four read-only tools, and none for orders, customers or changes. You set how many messages and tokens it may use in a day.
* Added: products in categories you mark as hazardous or as biocides carry the official safety sentence in the Shop helper and are never quoted. Without your hazard note they show only their name and a link.
* Fixed: sites in Austrian, Swiss or formal German show the German texts instead of English.
* Changed: with a Claude model, conversations now share the cached tools and instructions, so repeated questions cost less.

## 2.2.2

* Changed: what puts a product on sale or takes it off now asks the person first. `update_product`, `update_product_variation` and their batch tools ask for any status change, so an app can no longer publish a draft it created, nor take a catalogue offline. `create_product` asks when it publishes or schedules, and a new draft, pending or private product still asks nothing. `create_product_variation` asks when it sets a price, tax or Germanized's price fields, as updating a variation already did, because WooCommerce publishes a new variation by default and a price makes it buyable at once. Renames, texts and stock still ask nothing.
* Fixed: some tool descriptions an app is sent read badly: list tools named their resource by its key ("List product_categories"), "a" stood before a vowel ("Create a attribute term", "Set one custom field on a order"), and update_product and update_post said "Only the fields you pass are changed." twice. Tool names, arguments and results are unchanged.

## 2.2.1

* Fixed: the Connect apps steps for Claude and ChatGPT matched neither app any more. ChatGPT no longer needs Developer mode: a custom MCP server is added under Plugins, on Business, Enterprise and Edu plans, on the web. Claude adds one under Connectors with "+ Add" and "Add custom connector", and keeps Claude's own OAuth client, because the store does not offer dynamic client registration.

## 2.2.0

* Fixed: with debugging on, the first request after activation logged "Translation loading for the woocommerce domain was triggered too early". The daily clean-up events were scheduled while the plugin booted, which makes WooCommerce translate its schedule labels before `init`; they are now scheduled on `init`.
* Fixed: with WPML 6 and WooCommerce Multilingual 5.9, the category, tag and attribute term translation tools named the wrong term under `translations`, and refused to change a translation as if it were the original. Outside `/wp-json/` WPML swaps a term for its translation in the current language, and Multilingual builds `translations` that way. The ids now come from the links WPML stores, and a translation is recognised by its own id.
* Fixed: connecting Claude showed every write as "Not requested", even with the area's Can change switched on (#38). The 401 challenge named only the default read scopes, and MCP clients must ask for exactly what the challenge names, so no reconnect could fix it. The challenge now names what the store offers, as discovery does. An app connected before must connect again to be offered the writes.
* Changed: on the consent screen a write is never ticked in advance, only the reads. Now that every write the store switched on is offered, ticking them all would let one click grant every change.
* Changed: Yoast SEO 29.1 adds four read-only abilities: which Yoast features are on, whether its SEO data optimization has finished, the site representation (organization or person, name, logo and social profiles) and a user's author schema (pronouns and social profiles). The last two read what the writes added in 28.8 set, and the author schema answers only for a user the person can edit. The read wording on the consent screen names them. Connections approved before keep what they were approved with until they connect again.

* Added: `batch_update_products`, `batch_update_product_variations` and `batch_update_order_statuses` change up to 25 records in one call. Each item runs as its own call of the single-item tool, through the same checks, policies, preview, undo history and Activity as alone; WooCommerce's own batch routes would skip them. Every item is checked before anything is saved, one confirmation covers the whole list, and a form-capable client shows the person each item on its own line. An item the store refuses does not stop the others, and the result says which were saved. The records are read in one query before the first item, and WooCommerce clears its product caches once at the end instead of twice per product, as its own variations batch does: 25 product prices take about 800 queries rather than 1700.
* Added: a Webhooks area under Advanced, off by default and always recorded in Activity: `get_webhooks`, `get_webhook`, `update_webhook` (rename, pause or disable) and `delete_webhook` (asks first). An app can stop the store's data going somewhere, never start it: creating a webhook, resuming one and changing its topic or address stay in WooCommerce. Only the receiving service's domain is shown (`https://*.zapier.com`), because a hook address, and with some services its subdomain, can itself be a credential, and the signing secret never is.

## 2.1.4

* Changed: tested with WordPress 7.2, and the readme says so. WordPress.org leaves a plugin whose "Tested up to" is older than the current release out of its search.
* Fixed: on WordPress 7.2 the old Other plugins address (`counterhand-mcp-integrations`) answered "The requested page does not exist." instead of leading to Access › Other plugins. WordPress 7.2 refuses an unregistered admin page as not found (`wp_admin_page_not_found`) before the access check the redirect listened on, so it now listens on both.
* Changed: Yoast SEO 29.0 adds `get-author-seo-data` and `update-author-seo-data`: the SEO title, description and noindex of an author archive, for users the person can edit. The Yoast policy already holds every string argument of every Yoast write, so the new write cannot store a template that reads custom fields. The read wording on the consent screen names author archives.
* Changed: WPForms 2.0.5 switches its own write access on unless someone saved it off, so a fresh store offers its form-editing abilities. They reach a form's title, description, submit text and field properties, never notifications or confirmations; the consent text now says so, and that the toggle is on by default.
* Changed: Overview's review invitation also appears for someone who uses only the chat in wp-admin, once an AI model is set, not only once an app is connected.
* Changed: the readme title, tags and first lines name the WooCommerce MCP server, and the title keeps "WooCommerce" to "for WooCommerce", as the trademark rule asks.

* Changed: Yoast SEO 28.9 adds SEO data for categories and archives and the author schema of users. The consent text for Yoast now names them, including that a write can publish a user's pronouns and social profiles. The checks already made on its post writes (no snippet variables that read custom fields or terms, no canonical on another site) hold for the new writes too, and a test proves it.
* Fixed: on a new store, switching AI access on could leave `/mcp` and `/mcp-authorize` at 404. A store starts with access off, so the first flush of the rewrite rules after activation (WooCommerce makes one on its first request) dropped them, and switching access on did not bring them back. Switching it on or off now rebuilds the rules once on the next request, after every plugin has added its own, as WooCommerce queues its own flush.

## 2.1.3

* Added: `update_order` corrects an order that is still waiting for payment: its products, shipping, fees, coupons, addresses or payment method, and WooCommerce recalculates the totals. Before, a forgotten shipping line meant a second order. It asks the person first, like every write that changes what a customer is charged, and refuses an order that no longer needs payment (WooCommerce's `needs_payment()`), because a paid order would then disagree with what the gateway captured. Lines are matched by their id, so the description tells the model to read the order first and how to remove a line. It keeps no undo history, like the other order writes.
* Fixed: an app with several processes sharing one connection, such as Claude Code with several sessions open, kept losing it ("Needs authentication"). They refresh the same token at the same moment, and the one that lost the race got `invalid_grant`. Inside the 60-second grace window it now gets the pair the winning request got, as Okta's and Auth0's grace periods do. That pair is kept sealed with a key derived from the retired refresh token, so only its holder can open it, and the store holds no secret in the clear; the first call after the window deletes it. A token replayed after the window still revokes the connection.
* Fixed: on a store where another plugin hosts the official MCP adapter (Elementor bundles one), every MCP request that read the abilities before the REST API had started left the adapter logging "ability 'mcp-adapter/discover-abilities' does not exist" for its three own tools. The REST API now starts first, so each plugin registers its abilities as a REST client would see them.
* Fixed: a rotation cut off the access token at once, so requests other processes had already sent with it failed with 401 and started the next refresh. The retired access token now answers for the same 60 seconds.

## 2.1.2

* Fixed: a field a write accepts but does not publish (the ones `describe_woocommerce_fields` reveals, such as a product's `tags`, `dimensions`, `brands`, `meta_data` or Germanized's `unit_price`) was refused by WooCommerce when the client sent it as JSON text, as Claude Code does for an argument the tool's schema does not declare. The pipeline now decodes it from the route's full schema, as it already did for published fields, and only where that schema says list or object. It happens before any check, so `meta_data` sent as text meets the meta key rules too.
* Fixed: `create_product`, `update_product` and their variation tools accept Germanized's `unit`, `delivery_time`, `manufacturer` and price labels as unpublished fields, and Germanized answers success to a term it cannot find, clearing it or creating one named after the id. They now hold those fields to the check `update_product_legal_details` already made: `{"id": n}` with an id from its list tool, or null to clear.

## 2.1.1

* Added: Overview invites each person, once an app is connected, to review the plugin on wordpress.org, where ratings decide search rank. "Write a review" opens the review form in a new tab, and either button retires the card for that person (user meta, removed on uninstall). Nothing is offered in return.
* Changed: the readme's tags swap `ai-agent` for `chatgpt`, the term the leading MCP plugins share.
* Fixed: Activity masked a calendar date as if it were a phone number, so a weekly report's date range showed as "***02". A real date between 1900 and 2199 is now kept; a number shaped like a date that is no real date, such as 0664-12-34, is still masked.
* Fixed: the store name went out HTML-escaped ("Linden &amp; Co.") to apps and models: in `get_store_overview`, the store profile resource, the MCP instructions, and the chat, Rewrites and weekly summary prompts. One helper, `StoreName::plain()`, decodes it; markup keeps WordPress's own escaping.
* Changed: the listing title, short description and opening, the plugin description and the banner name what the plugin works with today: Claude, ChatGPT, Copilot and other MCP apps, and the chat's models (Claude, GPT, Gemini, Grok, Mistral, DeepSeek, local).

## 2.1.0

* Added: the chat's model chooser offers Grok (xAI), Mistral, DeepSeek and OpenRouter, with each address filled in and a link to get a key. They use the same OpenAI-compatible adapter as Gemini and the custom endpoint, so the tool limit for that format applies. xAI lists this format as legacy next to its Responses API but still serves it.
* Changed: the readme names every model the chat can use, with an FAQ entry, and its external services section lists the four new providers with their terms and privacy policies.

## 2.0.0

* Changed: tested with WooCommerce 11.3.
* Fixed: the weekly report email pointed to the Dashboard to stop it; it now names Overview.
* Security: choosing the chat's AI model, removing its key and choosing the chat's areas are for administrators only, as Access is. A shop manager could point the model at another address, and the stored key went with it. The stored key is now kept only for the provider and address it was saved for.
* Security: for an app that can show a form, a confirm argument the model sets is always ignored. A price sent as false skipped the form and still ran on the model's own confirm. The form lists short values such as prices first and says when it cuts text, and an approval cannot be spent twice by two retries at once.
* Security: an ACF field given by its key is judged by the name it is stored under, so a field named _price cannot be written through its key. Tax, sale dates and Germanized's deposit, photovoltaic and differential taxation now need confirmation on product and variation writes. Abilities registered under the name of one of our own integrations are not bridged. WPML string tools reach only the texts customers read in WooCommerce emails, not a recipient address.
* Fixed: clearing Activity is for administrators only, because it holds refunds and integration calls kept whatever the setting says. Searches are masked in Activity like names.
* Fixed: approving with nothing ticked counts as declining, rather than creating a connection that can reach nothing. A chat approval clicked twice runs once.
* Fixed: a Rewrites item whose background run timed out or crashed is marked failed instead of waiting forever, and rewrite jobs are included in WordPress's personal data export and erasure.
* Security: a URL coupon link is refused when it would capture a category or other archive served at the site root, or any public post type, and a longer link is no longer refused just because a slug starts with its first letters. Protected meta is refused on each order line, as on the order itself.
* Fixed: a Rewrites text whose apply or undo was cut short by a crash or timeout is marked failed with a hint to check the product, instead of staying "Being applied" for good.
* Fixed: deactivating the plugin across a network clears every site's scheduled jobs. Instructions to apps, the chat and the screens after approving name Access and Connected apps instead of Settings and connections.
* Changed: the plugin's description and the wordpress.org listing say what it does for a store first, with new screenshots of the 2.0 screens.
* Changed: the privacy policy text WordPress suggests now names Rewrites and the weekly report's AI summary, and the readme's external services section describes what each sends.
* Changed: the consent screen asks "Let Claude work with your store?" and puts who approves, the app and where access goes in one card, with only the app's address marked as verified, because its name is its own claim. Each section (Catalog, Sales, …) slides open and closed: one holding something to grant starts open, one switched off for the store starts closed and says so, and Advanced and Other plugins stay closed and unticked. Write permissions read "Change products" rather than "Manage products".
* Changed: the chat's first screen is "Choose an AI model" and says what else uses the model: Rewrites and the weekly summary.
* Changed: the menu follows what you do, in this order: Overview, Chat, Rewrites, Connect apps, Access and Activity. Overview opens first and lists what is still to set up. Settings and Other plugins are now one screen, Access, with two forms that each save only their own part; the old Other plugins address leads there. Other plugins also names the supported plugins that are not active yet, and the store areas table is striped, with each area's description on its own line. The Dashboard is called Overview and the action log Activity. Bookmarks and links in weekly report emails keep working.
* Changed: one name for each thing across every screen: an area (was tool group), Can read and Can change (was Read and Write), an app (was connection or client), AI access (was the connector). Pointers to tabs that no longer exist now name the screen.
* Changed: every Counterhand screen opens with one slim header: the mark, the screen's title and what it is for, whether AI access is on, and links to every Counterhand screen. Everything below it keeps WordPress's own look and your admin colour scheme.
* Fixed: on Bulk rewrites, applying a text while Write for Products was off failed it for good, so only a new job could bring it back. Apply now refuses before touching any text, says why, and is greyed out until writes are on again.
* Fixed: a rewrite for a product deleted since showed an "Edit product" link that went nowhere, and applying it failed with WooCommerce's raw error. The row now says the product no longer exists.
* Fixed: saving Settings or Other plugins now says "Settings saved.". Both screens post to WordPress's options handler, whose notice WordPress prints only on pages under Settings. Notices from WordPress and other plugins now sit below each screen's header instead of squeezed in beside its title.
* Added: BackWPup is named and described on its own. Its backup logs are not offered, because they name the database server, folder paths and where backups are stored. BackWPup marks none of its abilities as read-only, so each asks first.
* Fixed: a browser could fill a saved site login into the chat's model and API key fields, and connecting would then send that password to the AI provider as a key. Both fields now tell browsers they are not a login.
* Fixed: active plugins on Other plugins, the Dashboard and the consent screen are named as their own header names them, such as "WP Mail SMTP" rather than "Wp Mail Smtp".
* Changed: the server name suggested to Cursor and VS Code comes from the store's address, such as `hygienemitsystem-at`, rather than its title cut to 32 characters. A store added before keeps its old entry: adding it again creates a second one, so remove the old entry in the client and revoke its connection under Connected apps.
* Fixed: Connected apps listed a connection past its refresh window as active, with a Revoke button, until it was next used. It now reads as expired, matching the Dashboard's count.
* Fixed: on a store with WPML and Solid Security, creating a translation reported a failure although it was saved. The tool now answers with the translation.
* Changed: changing a category, tag or attribute term translation now takes its language as `lang`. Without it, WPML compared the name against the original and refused the change.
* Fixed: a report or background job that acts for several people in one run no longer reuses the first person's view of what they may reach.
* Fixed: undo history read before anyone opened the admin after an update no longer logs a database error.
* New: the chat offers the same playbooks MCP clients get as prompts, in place of four fixed questions, and each person can save their own questions.
* New: store notes, written by an administrator, that every chat on the store is told.
* New: a conversation survives reloading the page in the same tab, with a running count of its tokens.
* New: approving a price change in the chat shows the price now and after, from the tool's own preview.
* Fixed: changing the chat's model no longer resets the areas chosen for it.
* New: a weekly report by email, which each person asks for on the Dashboard. It has last week's sales against the week before, the best sellers and the orders waiting, all as WooCommerce's reports state them. With a model connected, a short summary written by AI comes first, labelled as such. It is sent only while Reports are switched on.
* New: Bulk rewrites. The model connected to the chat drafts new descriptions or short descriptions for up to 25 products in a category, in the background. Nothing changes until you approve a text, a text edited since the model read it is not overwritten, and with undo history on, applied texts can be undone.
* New: hosts that support MCP Apps, such as Claude, can show the sales report, an order and a product change preview as a view in the conversation. Views only display: changes still go through the usual confirmation. Other clients get the same text as before.
* New: a Dashboard says whether the connector is on, how many apps are connected, which areas can be changed, and what happened today. With the action log off it says calls are not recorded rather than showing a zero.
* New: tools from other plugins have their own screen, with one card per plugin. Existing choices carry over, and saving either screen leaves the other's alone.
* Fixed: screens now follow the admin colour scheme. Almost none of the WordPress design token names we read existed, so accents stayed one blue on every scheme.
* Changed: shop managers now see Settings and Other plugins as read-only, with a note saying why. Saving was already limited to administrators and used to end on an error page.
* Changed: the Connect screen's two views use a plain link navigation in place of WordPress's older tab bar.
* Fixed: on a store with WPML, tool calls missed WooCommerce Multilingual's REST hooks. A product changed through any tool now updates its translations, and a translation sent with a language is saved in that language and linked.
* Changed: tools can no longer write protected custom fields through `meta_data`. A client setting underscore keys that way, such as Yoast fields through `update_product`, now gets an error.
* Added: integrations for WPML, WooCommerce Shipment Tracking, Germanized Pro invoices, WooCommerce Cost of Goods, WooCommerce URL Coupons, Germanized, Advanced Custom Fields, Contact Form 7 and Flamingo, and the abilities other plugins offer to AI clients. All ship off, each with its own grant.
* Added: `preview` on catalog, content, shipping and tax writes, and `undo_change` and `get_recent_changes` behind a new "Undo history" grant.
* Added: support for the MCP 2026-07-28 protocol revision alongside the earlier one.
* Added: an Agent Skill, `counterhand-woocommerce`, under `skills/`, separate from the plugin.
* Changed: WordPress 6.6 is now required. The filter that loads the bundled translations arrived in that version.
* Changed: text a model reads stays in English whatever the site's language, and the chat is told to answer in the language the person writes in.
* Added: JSON-RPC batches for clients on the 2025-03-26 revision, up to 20 requests, each counted against the rate limit.
* Changed: an authorization request that cannot go ahead now returns its error to the client when the redirect address checks out, instead of stopping on a page.
* Changed: a client's metadata document is cached as its `Cache-Control` says, between one minute and one hour.
* Added: chat with Claude uses prompt caching and keeps the most common tools loaded, resumes a paused turn, and says when the model declines.
* Added: MCP prompts for common store routines, a `counterhand://store/profile` resource, and envelope output schemas on read tools.

## 1.3.2
* Added: `create_order` — creates an unpaid order and returns its payment link, so an agent can take an order over email or chat and send the customer somewhere to pay. Always pending; WooCommerce sends no email of its own for it.

## 1.3.1
* Fixed: the OAuth discovery documents are now served from the request path, so another plugin registering the same `/.well-known/` rewrite can no longer answer for this one and break the connection.

## 1.3.0
* Changes that need approval are now approved by you, not the model: the Chat tab pauses before a risky change, shows exactly what the assistant wants to run, and only your Approve button lets it happen. Nothing in that turn runs until you decide.
* AI apps that declare refresh support (Claude Code, for example) receive one-hour access tokens and a rotating refresh token, so a leaked token is useful for an hour rather than a month. A refresh token replayed after it was retired revokes the connection. Apps without refresh support keep the 30-day token they had, so nothing changes for them.
* An app's identity document URL must now carry a path, as the Client ID Metadata Document specification requires.
* The OAuth consent pages refuse to be shown inside another site's frame, so a store administrator cannot be tricked into approving a connection they did not open.
* Authorization responses now carry the issuer (RFC 9207) and the discovery document says so, which lets AI apps detect a mix-up between authorization servers.
* The connecting app's identity document is read with a size limit.
* Deleting the plugin also removes the Chat tab's saved provider key.
* Speaks MCP protocol revision 2025-11-25 alongside the earlier ones.
* Tested with WooCommerce 11.1.

## 1.2.2
* The connecting app's identity document is fetched through WordPress's safe HTTP function, which refuses private-network and loopback addresses.
* Uninstall no longer runs a raw query against the options table; the plugin's short-lived transients expire on their own and WordPress's daily cleanup removes them.
* The readme discloses that the Chat tab can install the official AI Provider plugins from WordPress.org on request.
* On WordPress 7.0 and later the Chat tab no longer offers its own field for a WordPress connector key. It now reports which providers WordPress has and whether their key works, asked of the WordPress AI Client, and links to Settings → Connectors for entering the key — so the plugin never reads or writes a connector's stored API key.

## 1.2.1
* The OAuth consent pages load their stylesheets through WordPress's own style queue instead of writing `<link>` tags, and print only this plugin's own two sheets so nothing else can inject assets into a consent screen.
* The readme now documents every external service the plugin can contact, what is sent to each and when.

## 1.2.0
* First release in the wordpress.org plugin directory. Updates and language packs now come from WordPress itself.
* Deleting the plugin removes its tables, options and transients through a standard `uninstall.php`.

## 1.1.1
* German translation (de_DE) for the whole plugin, and the bundled language files now load.

## 1.1.0
* The action log is paginated: 25 calls per page with WordPress's own pagination, instead of stopping silently at the newest 100. The tab also shows the total number of recorded calls.
* The plugin's admin screens carry the product's mark, and the admin menu icon is the brand glyph in the standard monochrome form WordPress recolours to your admin scheme.
* The log table is easier to read: monospace timestamps and tool names, clearer success and failure states, and an empty state that says how to start recording.

## 1.0.0
* 127 tools across 16 switchable groups, covering the catalog, sales, content, store setup and — behind an Advanced heading — configuration and maintenance. Every new group ships disabled: upgrading exposes exactly what it exposed before.
* Tool input schemas are now read from WooCommerce's own REST controllers at runtime instead of being restated in this plugin, so they track WooCommerce across updates and cannot advertise a field that no longer exists. Each tool publishes a curated subset; `describe_woocommerce_fields` reveals the rest on demand.
* Tool visibility now runs WooCommerce's own permission check for each endpoint, so a shop manager and an administrator see different tools without this plugin keeping a capability list.
* Store settings, payment gateway and system maintenance writes require an explicit confirmation; settings named like credentials, payment gateway credentials, and maintenance routines that cannot be undone are refused outright. Calls to those groups are always recorded in the action log.
* Custom field tools for products, orders, coupons and customers, with WordPress's private fields hidden and the keys holding roles, capabilities and login sessions blocked in both directions. Customer custom fields are read-only.
* Consent screen and settings tab are grouped under plain headings, with Advanced collapsed and never pre-ticked. A client that requests no scopes is now offered a conservative read-only default rather than everything.

## 0.1.0
* Initial release: OAuth 2.1 + CIMD browser-consent authorization, MCP server endpoint, 14 WooCommerce tools, per-connection scoped access with audience binding, Connections management with revoke, opt-in action log with PII masking.
* In-admin chat with support for the WordPress 7.0 AI Client, so model credentials are managed by WordPress rather than this plugin.
* One-click install links for Cursor and VS Code, and an automatic readiness check that reports whether cloud assistants can reach the store.

