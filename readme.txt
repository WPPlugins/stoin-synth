=== Stoin Synth – Live Chat & Voice Assistant ===
Contributors: fortisanima
Tags: live chat, voice, assistant, leads, customer service
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.3.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A synth on your site: it answers visitors by voice or chat from your own pages and sends you their details.

== Description ==

Stoin Synth puts a synth (Lucy, Lyra, Nexus or Anton) on every page of your site. Visitors press Talk and ask out loud or type. The synth answers from your public pages and the documents and pictures they link to (a PDF menu, a price list, a flyer), takes visitors to the right page or opens the right document beside the conversation, and when someone wants to be contacted it sends you their name and how to reach them.

Pay as you go: $0.25 a chat (by voice or typing), $1 a computer video chat with the live face, or 50 cents a mobile video chat on a phone. The live face is on unless you switch it off in your Stoin account; with it off, every conversation is a $0.25 chat with the synth's picture.

You start with $10 of free credit and set your own monthly limit. Stoin saves a card when you connect; nothing is charged unless you buy credit or a plan, or switch on automatic top-up.

== Installation ==

Your site needs a secure (https) address that Stoin can reach from the internet, so a test site on your own computer can't be connected.

1. Install and activate the plugin.
2. Go to Settings > Stoin Synth and press Connect to Stoin.
3. Sign in or make a free Stoin account, pick a synth, and you're sent back here. The synth is on your site.

Or start from your Stoin account: on Your synth, press Connect WordPress and approve Stoin on your WordPress's own screen. WordPress gives Stoin an application password, which Stoin uses to install this plugin and set it up, then deletes. You can see and remove application passwords yourself under Users > Profile.

== External services ==

This plugin connects your site to Stoin (https://stoin.ai), the service that runs the synth. It needs a Stoin account. Nothing is sent to Stoin until you press Connect to Stoin (or approve Stoin from your Stoin account).

= When you connect =

* Your browser goes to https://app.stoin.ai with your site's address and name, the address of this settings page (to bring you back) and a one-time code, so Stoin can confirm the site is yours.
* Until you're connected (two hours at most), your site shows a fingerprint of that code (a SHA-256) at a public address for Stoin to check. The code itself is never shown, and the fingerprint is no use without it.
* Stoin then reads your public pages, and the documents and pictures they link to, so the synth can answer from them.

= When someone visits your site =

* Every public page loads Stoin's talk script from https://app.stoin.ai/embed/talk.js, and the synth's picture and a short looping video from https://app.stoin.ai. The script also asks Stoin, with your site key, which synth to show and whether it's taking conversations. As with any web request, Stoin's server receives the visitor's IP address and browser details.
* In a browser with its own built-in assistant, the script also asks Stoin which questions about your site that assistant may look up.

= When a visitor presses Talk =

* What they say or type goes to Stoin to be answered, with the page's address, title and language, and the page they came from.
* While the conversation is open, the script keeps two small entries in that browser tab's session storage, so the conversation carries on from page to page and its box stays where it was put. It sets no cookies on your site.
* When the visitor opens one of your linked Office documents, Stoin's copy of it is shown.

= When a chat assistant looks at your site =

* On Stoin plans that include your site's app for chat assistants (Growth and up), assistants such as ChatGPT and Claude can look things up at your site's own address, /mcp. It's public and read-only, like your pages: it can list and search your site, read a page and, on Business and up, ask your connected system.
* For each lookup your site sends Stoin the kind of lookup and one line of text (the search, the page's name or the question), and gives back Stoin's answer. When an assistant first connects, your site also asks Stoin which lookups there are. It doesn't send who is asking, their IP address or anything else that came with the request.
* Your site's /llms.txt gives your site's name and tagline, links to your site and its sitemap, and that address. A person who opens /mcp in a browser is sent there.
* To know whether your plan includes this, the plugin asks Stoin when someone uses one of those two addresses or you open its settings page, and keeps the answer for up to an hour. Otherwise WordPress answers both addresses as usual.

Stoin's terms: https://stoin.ai/synths/terms/ and privacy policy: https://stoin.ai/privacy.html

== Frequently Asked Questions ==

= What happens to what visitors say? =

Conversations run on Stoin's servers. Stoin sends you a short summary and the visitor's details as a lead, and keeps conversation records as its privacy policy describes. The words in pictures on your pages are read by an image-reading service Stoin uses.

= My address for chat assistants doesn't answer =

Some security plugins close the WordPress REST API to visitors, which closes this address too: allow stoin-synth/v1/mcp there. With plain permalinks (Settings > Permalinks), use the longer address shown under Settings > Stoin Synth.

= I already have an llms.txt or a page called mcp =

On most servers a real llms.txt file is used instead of the plugin's. On a Stoin plan that includes your site's app for chat assistants, the plugin answers /mcp and /llms.txt before WordPress does, so a page with the address /mcp, or an llms.txt made by another plugin, isn't shown.

= Can it run up a big bill? =

No. You set a monthly limit in your Stoin account. When it's reached, or your credit runs out, the synth stops taking conversations, its Talk button leaves your site, and your Stoin account's admins get an email. Very busy periods and automated visitors get a cheaper synth (no live face) or none.

== Screenshots ==

1. The synth on a page of your site. Visitors press Talk, or type.
2. Settings > Stoin Synth: press Connect to Stoin.
3. Connected: your leads, credit and monthly limit are one click away.

== Changelog ==

= 1.3.3 =
* A clearer name in the plugin directory.
* Connecting again under another address no longer leaves the old address's kept answer behind.

= 1.3.2 =
* Rebuilt for chat assistants: your site's /mcp now uses the WordPress REST API. The plugin passes nothing on as it came. It takes one line of text for a known lookup, cleans it and writes its own request. /llms.txt is written by the plugin.
* Coming back from Stoin is also checked with a WordPress nonce, and the one-time code never works past two hours.
* A site without https is told so, instead of being sent to a page that can't help.
* Removing the synth or deleting the plugin leaves nothing behind, on networks of sites too.
* The settings page can be translated, and site names with an & reach Stoin correctly.
* This readme says more about what is sent to Stoin and when, and links to the terms for synths.

Earlier versions were not published on WordPress.org.
