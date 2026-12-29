=== ReactWoo AI Insights ===
Contributors: reactwoo
Tags: ai, analytics, crawlers, robots-txt, privacy
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See which pages AI crawlers read and how many visits arrive from AI assistants. Daily totals only: no IP addresses, no cookies, no external service.

== Description ==

ReactWoo AI Insights answers two plain questions about your site:

1. **Which pages do AI crawlers read?** Requests from known AI crawlers (training bots, search bots and user-triggered fetchers) are counted per page per day.
2. **How many people arrive from an AI assistant?** Visits that carry an AI assistant referrer or a matching `utm_source` are counted per page per day. By default, WordPress counts these visits in PHP when the request reaches WordPress. The optional page script is off until you turn it on. When it is on, the script counts these visits instead, including on pages served from a cache, and PHP stops counting them so no visit is counted twice.

Everything stays in your own WordPress database as **daily totals**. The plugin stores no IP addresses, no full user-agent strings, no raw URLs or query strings, and no personal data. It sets no cookies. It contacts no external service.

**What you get**

* A dashboard under **AI Insights** with "AI reads", "Human visits from AI", a breakdown by assistant, and the top pages for each, for the past 7, 30 or 90 days.
* A robots.txt Policy tab: a read-only view of the robots.txt that WordPress serves, showing which AI crawler tokens your policy allows or blocks. The plugin never edits robots.txt and never blocks anyone.
* CSV export of the daily totals, from the dashboard or Settings.
* A confirmed "delete all collected data" button in Settings.
* Retention you choose, from 30 to 90 days. 90 days is the longest period kept, so the local table stays bounded. Older rows are purged daily.
* The catalogue of crawlers and assistants is built into the plugin and was last checked on 4 December 2026. Product and company names belong to their owners; this plugin is independent and is not affiliated with or endorsed by them.

**How complete are the numbers? Please read this.**

* **PHP-visible hits only.** A crawler is counted when its request reaches WordPress. Pages served by a page cache, a CDN or a static host never reach WordPress, so real crawler activity is higher than shown, and a heavily cached site shows the largest gap. Treat the number as a lower bound.
* **Cache layers can hide `utm_source` from WordPress.** Some caches and CDNs remove `utm_*` from the address before WordPress runs (for example LiteSpeed Cache "Drop Query String", `CacheKeyModify -qs:utm*`). With the page script off, the PHP count then never sees `utm_source`; a referrer from an AI assistant still counts. The page script reads `utm_source` in the browser, so it is not affected. With the script on, the server does not also count the visit, so one visit is never counted twice.
* **With the page script off (the default), PHP counts AI-referred visits** that reach WordPress, so visits to pages served from a cache are missed. **With the page script on, a small script in the visitor's browser counts them instead**, which also works on cached pages; a visitor who blocks JavaScript is then not counted. Either way, a visitor who sends Global Privacy Control while that option is on (the default) is not counted. Many assistants and in-app browsers send no referrer at all, so those visits cannot be told apart from direct visits.
* **Everything is unverified.** A user-agent or referrer can be faked, and the plugin does not check crawler IP ranges. General search crawlers that also feed AI products (for example Googlebot, Bingbot and Applebot) are not counted as AI reads; the dashboard shows their total separately.
* Search engines are not "AI assistants": a visit from a search results page is not counted as an AI visit. Plain x.com is not Grok either: only grok.com and the Grok path on X (`x.com/i/grok`) count. DeepSeek is recognised from chat.deepseek.com, not from the company site deepseek.com.
* The numbers describe traffic. They do not tell you whether an assistant quoted, cited or recommended your site.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`, or install it from the Plugins screen.
2. Activate **ReactWoo AI Insights**. Crawler counting and AI referral counting start straight away.
3. Open **AI Insights** in the admin menu.
4. Optional: open **AI Insights > Settings** and enable the page script, so visits from AI assistants are also counted on cached pages.

== Frequently Asked Questions ==

= Does this plugin send data anywhere? =

No. By default it makes no requests to any outside service and loads nothing from a third party. See the "External services" section.

= Does it set cookies or store IP addresses? =

No cookie is set or read. IP addresses are not stored. The optional page script uses the browser's per-tab `sessionStorage` so it reports at most once per tab, and that value is never sent anywhere.

= Do I need a cookie banner for it? =

Not for this plugin on its own, because it stores no personal data and sets no cookie. Your own legal position depends on your site, your country and the other tools you run. If you are unsure, ask your adviser.

= Why are my AI crawler numbers lower than my server logs? =

Because only requests that reach WordPress are counted. Cached and CDN-served responses do not run any PHP. Server logs also include requests from fake crawlers, which this plugin does not try to verify.

= Why is "Human visits from AI" zero? =

With the page script off (the default), WordPress still counts AI-referred visits in PHP, but only when the visit reaches WordPress and carries a known AI assistant referrer or `utm_source`. The number stays zero if no such visit has reached WordPress yet, if your pages are served from a cache, or if the assistants and in-app browsers your visitors use send neither a referrer nor `utm_source`. Visitors who send Global Privacy Control are skipped while "respect Global Privacy Control" is on. If your site uses a page cache, enable the page script under **AI Insights > Settings**: it counts these visits in the browser, including on cached pages, and reads `utm_source` in the browser, so it also works when a cache strips `utm_*` before WordPress runs.

= Why are visits from links with utm_source missing on my cached site? =

Some caches and CDNs remove `utm_*` from the address before WordPress runs (for example LiteSpeed Cache "Drop Query String"). Without the page script, the PHP count cannot see `utm_source`, so a visit from a link tagged only with `utm_source=chatgpt.com` (and no referrer) is not counted. Turn on the page script under **AI Insights > Settings**: it reads `utm_source` in the visitor's browser and sends it to your own site, and the server then does not count the same visit a second time. Assistants and in-app browsers that send neither a referrer nor `utm_source` cannot be detected at all.

= Does it block AI crawlers or change my robots.txt? =

No. It only reads the robots.txt WordPress generates and shows what that policy says. If another plugin, a physical robots.txt file or your CDN changes what crawlers receive, the plugin cannot see that.

= Does it count Googlebot, Bingbot or other search crawlers? =

Their hits are logged, but they are not counted as AI reads. The dashboard shows their total on a separate line. Search engines are never counted as an AI assistant referral.

= Will it slow my site down? =

Counts are buffered and written as daily totals, not one row per request. The optional page script is under 2 KB and only loads when you enable it.

= What happens when I delete the plugin? =

By default the data table, settings and scheduled task are removed. Turn on "Keep the collected data" in Settings first if you want to keep them. On multisite every site is cleaned.

= Can I export the data? =

Yes. Use **Download CSV** on the dashboard or in the Export card in Settings. Only users who can manage options can export or delete data.

== Screenshots ==

1. The dashboard: AI reads, human visits from AI, a breakdown by assistant, and the top pages for each.
2. The robots.txt Policy tab: what your robots.txt says about each AI crawler, read-only.
3. Settings: opt-in page script, privacy signals, retention and uninstall behaviour. CSV export and delete all data are further down the page.

== External services ==

None by default. ReactWoo AI Insights does not connect to any external service, API or server, does not load remote scripts, fonts or images, and does not send any data off your site. All data is stored in your own WordPress database.

== Privacy ==

* Stored: a date, whether the hit was a crawler or an AI referral, the matched crawler or assistant name, the post ID (or a short label such as "/" or "(404)" for pages that are not posts), and a count. Nothing is stored per visitor.
* Not stored: IP addresses, user-agent strings, cookies, raw URLs, query strings, user IDs or any personal data.
* The optional page script sends the referrer (shortened) and `utm_source` of the current visit, plus the page's ID, to your own site's REST endpoint, once per tab session. The server keeps only the matched assistant and the page.
* Suggested privacy-policy text is added in the WordPress privacy policy guide (**Settings > Privacy > Policy Guide**).

== Changelog ==

= 0.1.1 =
* Retention is now a fixed technical ceiling of 90 days for every site: the retention filter that could extend it was removed.
* Clarified in the readme how AI-referred visits are counted with the page script off and on.

= 0.1.0 =
* First public version: AI crawler counts, opt-in AI referral counts, dashboard, robots.txt policy view, CSV export, retention and delete-all.

== Upgrade Notice ==

= 0.1.1 =
Retention is capped at 90 days for every site, and the readme explains AI referral counting more clearly.

= 0.1.0 =
First version.
