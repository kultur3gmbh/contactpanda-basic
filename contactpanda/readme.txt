=== ContactPanda Basic ===
Contributors: kultur3gmbh
Tags: crm, contacts, companies, newsletter, woocommerce
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.9.143
License: GPLv3
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Manage people, companies, consent, newsletters and customer history directly in WordPress.

== Description ==

ContactPanda Basic provides an independent contact and company database for WordPress. It provides a migration assistant with read-only previews of Groundhogg records, presents WooCommerce customer and order summaries without changing source orders, and reads supported event and ticket systems without modifying their records.

Optional integrations are detected at runtime and remain hidden when their source plugin is unavailable. ContactPanda Basic remains fully usable without a paid ContactPanda extension.

== Project ownership ==

ContactPanda Basic is developed by Kultur3 GmbH as part of the PandaCosmo product family. Third-party product names describe optional integrations and do not imply affiliation or endorsement.

== External services ==

ContactPanda Basic works without an external ContactPanda account. The following narrowly scoped services are used only for the described features:

* ContactPanda news: disabled by default. An administrator can explicitly allow the news service in General settings and withdraw permission there at any time. Only after this opt-in, opening the ContactPanda dashboard requests the public RSS feed from `https://pandacosmo.com/feed/`. The request sends the normal technical connection data, such as the site server's IP address, but no contacts, email lists, orders, or customer records. The service is operated by Kultur3 GmbH; privacy information is available at `https://pandacosmo.com/privacy-policy/`.
* EU VIES VAT validation: when an administrator or registrant explicitly validates a VAT ID, the country code and VAT number are sent to the European Commission VIES service at `https://ec.europa.eu/taxation_customs/vies/services/checkVatService`. No other ContactPanda profile data is sent. The European Commission privacy policy is available at `https://commission.europa.eu/privacy-policy-websites-managed-european-commission_en`.
* Optional salutation library: when an administrator explicitly imports the central salutation library, ContactPanda downloads a public JSON file from `https://raw.githubusercontent.com/kultur3gmbh/contactpanda-salutations/main/salutations.json`. No site or customer data is included in that request beyond normal technical connection data. GitHub's privacy statement is available at `https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement`.
* YouTube preview images: when an email template contains a YouTube video URL, its public preview image may be loaded from `https://i.ytimg.com/` while previewing or displaying that content. The visitor's browser sends normal technical connection data to Google. Google's privacy policy is available at `https://policies.google.com/privacy`.
* Optional Akismet spam protection: only after an administrator selects and saves Akismet as the central protection method, form submissions are checked at `https://<api-key>.rest.akismet.com/1.1/comment-check`. The request includes the site URL, IP address, browser user agent, referrer, form context, submitted name, email address and message (when present). The key can be provided by the active Akismet plugin or explicitly entered in ContactPanda. See `https://akismet.com/privacy/` and `https://akismet.com/tos/`.
* Optional Cloudflare Turnstile: only after an administrator selects and configures Turnstile, supported public forms load `https://challenges.cloudflare.com/turnstile/v0/api.js`. Cloudflare processes challenge/browser data; the server verifies the response token and IP address at `https://challenges.cloudflare.com/turnstile/v0/siteverify`. No ContactPanda contact database or mailing list is sent. See `https://www.cloudflare.com/privacypolicy/` and `https://www.cloudflare.com/terms/`.
* Optional Google reCAPTCHA v3: only after an administrator selects and configures reCAPTCHA, supported public forms load `https://www.google.com/recaptcha/api.js`. Google processes browser/challenge data; the server sends the response token, IP address and secret key to `https://www.google.com/recaptcha/api/siteverify` when a form is submitted. No contact database or mailing list is sent. See `https://policies.google.com/privacy` and `https://policies.google.com/terms`. Local honeypot, timing and rate-limit protection requires no external spam service.
* WhatsApp links: a deliberately configured WhatsApp button opens `https://wa.me/` with the destination number and, when configured, the prepared message. Data is sent only after a user follows that link. WhatsApp's privacy information is available at `https://www.whatsapp.com/legal/privacy-policy`.

== Source code and translations ==

The plugin source is included in this package. PHP, JavaScript and CSS are maintained directly; no compilation or minification step is required to run the plugin. The sources/ directory provides expanded readable copies of compact JavaScript helpers, including the shared Panda controls. sources/manifest.json maps each copy to its runtime file and records the runtime SHA-256. These copies are formatting-only equivalents, verified by comparing JavaScript syntax trees.

To reproduce an expanded copy, use Prettier 3.6.2 with parser babel, singleQuote true, useTabs true and printWidth 100 on the corresponding assets/ file. No external source download is required to inspect or modify the included plugin. Shared controls retain the same runtime implementation across Panda products.

The WordPress.org distribution is prepared for community translations through translate.wordpress.org. Existing PO/MO catalogs remain maintained for separate distributions and are omitted only from the WordPress.org package. Before a WordPress language pack is available, untranslated strings fall back to English.

== Changelog ==

= 0.9.143 =
* 2026-12-30 – PandaConnect MCP now shows its panda with the yellow plug and socket in the product catalog, WordPress updates and plugin details.

= 0.9.142 – 2026-12-20 =
* WordPress zeigt bei Aktualisierungen und in den Plugin-Details das passende Produktsymbol. Das gilt auch für bereits zwischengespeicherte Angebote.

= 0.9.141 – 2026-12-19 =
* Der Radiergummi bereinigt markierten Text oder den ganzen Textblock. Produktblöcke zeigen das gewählte Zusatzfeld auch in der Vorschau. Die Produktsuche zeigt lesbare Namen und Sonderzeichen.

= 0.9.140 – 2026-12-17 =
* Newsletter-Galerien behalten Bildproportionen und die Position der Beschriftungen auf Desktop, Tablet und Smartphone bei.

= 0.9.139 – 2026-12-17 =
* Einzelbilder im Newsletter behalten das gewählte Seitenverhältnis, die Position und den Zoom auf allen Bildschirmgrößen.

= 0.9.138 – 2026-12-17 =
* Newsletter und Textfelder erhalten die gemeinsame Werkzeugleiste, HTML-Ansicht und geschützte Platzhalter mit Suche.

= 0.9.137 – 2026-12-16 =
* Newsletter headings and text support selection formatting, font sizes, colors and protected placeholders.

= 0.9.136 =
* Administrators can block newsletter delivery from the people list and person details.
* Confirm the block and its reason in a keyboard-accessible dialog.
* Send email and copy the address using adjacent buttons.

= 0.9.135 =
* Save drafts once, show the selected audience before dispatch, and edit or trash scheduled mailings.
* Resume interrupted mailings using the remaining recipients.
* Search products without losing selections and display an additional product field in the email composer.

= 0.9.134 =
* Switch the public newsletter archive on or off without reloading, including while sending and after cancellation.
* Show confirmed unsubscribes and clicked links in the recipient report with ContactPanda Plus click tracking.
* Use the full editor width in code view and a compact cancel icon in the mailing list.

= 0.9.133 =
* Use Panda names for the newsletter signup and customer portal in page builders.
* Search mailings and dropdown options using several words in any order.
* Add a per-mailing switch for the public newsletter archive with ContactPanda Plus.

= 0.9.132 =
* Add the general newsletter signup to Avada pages with the ContactPanda Newsletter Signup element.
* Choose which screen sizes display each element and arrange the fields side by side or stacked.
* The element uses the existing signup form, consent settings, and confirmation email.

= 0.9.131 =
* The people list loads full contact data only for the current page and uses IDs for navigation.
* The company overview shows 50 entries per page and loads linked people for that page in one query.
* Company selectors load company names and IDs without fetching related records.

= 0.9.130 =

* Registration records company access requests without assigning rights or changing existing company records.
* Manage multiple company relationships, invitations, and delegated permissions in My Account.
* Create or link dedicated company accounts with a chosen username and clear conflict checks.
* Copy email addresses in person views and edit contact addresses in a responsive grid.
* Provide a shared insertion gap for supported editor lists.

= 0.9.129 =
- Coordinated contact-field creation from the Plus form editor. Fields linked to forms are protected from incompatible changes or deletion.

= 0.9.128 =
* Keep all WordPress account dialogs visible above the person details.
* Show the current version notes and a direct link to the product changelog.

= 0.9.127 =
* Choose a WordPress username during WooCommerce checkout and validate it before creating the account.
* Administrators can check credentials, set a password or send a password setup invitation, change an account email, and disconnect or relink a person’s account.

= 0.9.126 =
* Edit headings and rich text directly in the email canvas, including blocks inside columns.
* Keep text selection and focus while product previews load.
* Use an existing German catalog when the selected German locale has no dedicated catalog.

= 0.9.125 =
* Close the image toolbar when switching blocks and add optional image links to emails.
* Enable publishing after the first successful draft save.
* Distinguish emails from saved templates, show the saved state with a star, and keep the current list after saving a template.
* Match the people-list Trash action to the Edit and View actions.
* Add a page picker to shared list navigation and distinguish search-only inputs from form fields.

= 0.9.124 =
* Translate the admin notice settings into German and improve the field and help text layout.

= 0.9.123 =
* Show progress and errors separately for subscriber and email-template imports.
* Coordinate the WooCommerce account registration block with PandaWoo Pro and translate it into French.

= 0.9.122 =
* Simplify the standard newsletter signup with optional name fields, a privacy link, and one consent checkbox.
* Keep existing profile names when newsletter subscribers confirm without supplying names.

= 0.9.121 =
* Enable confirmation buttons after salutation review and company contact selection.
* Offer separate previews and imports for newsletter subscribers and email templates.
* Add three shared action sizes and a standard on/off switch.

= 0.9.120 =
* Preview and assign missing salutations for selected people, and keep the first-name reconciliation above the list.
* Keep selected people visible across searches and return to the filtered list after merging.
* Improve company contact linking, address editing, search, and inline save and trash actions.
* Learn confirmed salutations only from Herr and Frau equivalents.

= 0.9.119 =
* Use clickable placeholders and compact inline actions in people, companies and the salutation library.
* Press Tab to save and edit the next visible field, including across table rows.
* Rename the person detail tab to Info.

= 0.9.118 =
* Add an editable salutation column and allow adding all search results to an existing selection.
* Keep WooCommerce order fields out of People when WooCommerce is unavailable.
* Manage structured company addresses, billing defaults, related people and roles.
* Align list actions, template headers, navigation and labels with the Panda design system.

= 0.9.117 =
* Enable the responsive desktop grid in the floating newsletter bar.

= 0.9.116 =
* Align registration settings and newsletter display, preserve saved settings, and select the confirmation language.

= 0.9.115 =
* Reorganized dashboard: statistics and available menu areas first; product recommendations last and only for products not installed.
* Aligned radio/checkbox indicators, regular and compact action buttons, readable theme button previews, primary contact details first, right-aligned record actions, and cancellable contact-address editing.


= 0.9.114 =
* Compact customer forms, independent address editing, company tabs and person popup, searchable company selection, ambiguous-name category and shared choice controls.


= 0.9.113 =
* Shared action alignment preserves readable labels and consistent icons in lists and dialogs.

= 0.9.112 =
* Unified PandaCosmo product presentation and shared controls.
* Shared account and family integration improvements.


= 0.9.111 =
* Prepare source documentation, internationalization and WordPress.org review compatibility.


= 0.9.110 =
* Add central paid-license grace periods, reminders and data-preserving archive operation rights.


= 0.9.109 =
* Consolidate shared components and remove obsolete compatibility entry points without changing stored data.

= 0.9.108 =
* Central configurable multiword search, Basic person profiles and optional independent detail scrolling.

= 0.9.107 =
* Fix automatic loading of selection zero after WordPress localization. Edit the company name and person role in one assignment dialog; retain relationships and roll back failed saves.

= 0.9.106 =
* Search-add icon, robust saved-selection requests, merged-tag preview and in-place print preparation. Scoped PandaWoo extension metadata updates.

= 0.9.105 =
* Fixed person selections: save, load and manage lists; additive search and remove-from-selection. Newsletter selection loading preserves drafts. Record merging is restricted to licensed Plus.

= 0.9.104 =
* Veranstaltungssuche berücksichtigt Entwürfe und Sonderzeichen; Kompatibilität mit ACF Better Search verbessert.

= 0.9.103 =
* AJAX-Speicherung von Feldgruppen und gemeinsame Kontakt-Historie für Quick.

= 0.9.102 =
* Full-contact duplicate review with bounded processing and clear empty/error states; read-only Groundhogg source; aligned newsletter fields and update icon.

= 0.9.101 =
* Newsletter layouts, dismissible popup and footer; bounded contact API for ContactPanda Quick; PandaCosmo service links.

= 1.0.0 =
* First 1.0 release of the free ContactPanda CRM edition.

= 0.9.32 =
* Hardened request entry points with explicit nonce checks and verified capability boundaries.
* Bound database identifiers, dynamic list filters, dates and sort columns with wpdb placeholders.
* Cached schema metadata per request, avoiding repeated schema discovery and unnecessary newsletter DDL.
* Validated editor JSON and import payloads; retained rich text sanitation and safe public confirmation tokens.
* Added regression checks for unauthorized requests, SQL argument ordering, malformed payloads and schema-cache invalidation.
* Audited remaining custom-table, integration and token-link checker exceptions individually.

= 0.9.31 =
* Require explicit consent for optional remote news and document external spam services.
* Verify reCAPTCHA tokens once and generate fresh tokens on form submission.
* Improve translation safety, import upload validation and import review styles.

= 0.9.30 =
* Fixed import tags and stable shared drag-and-drop controls.

= 0.9.28 =
* Added protected new-only repeat migrations from Groundhogg and extension contracts for Plus Excel transfers.
* Import safeguards retain trashed records and remember future permanent deletions using salted identifiers.
* Adds a direct evaluation link and color-coded recipient interactions for every mailing.
* Improves recipient status localization and report clarity.


Earlier release notes are included in the project changelog archive.
