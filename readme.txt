=== Malvyn Sell AI Videos ===
Contributors: malvyn
Tags: ai video, sell videos, storefront, stripe, monetize
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Sell AI videos on your WordPress site: visitors pay you through your Stripe, generations run on your prepaid credits, failed jobs refunded in full.

== Description ==

**Open your own business for just $40.**

Malvyn Sell AI Videos turns your WordPress site into a video storefront. Your visitors describe the clip they want, pay YOUR price through YOUR Stripe account, and get a finished AI-generated video on your site — while you keep the difference between your price and your wholesale cost.

Watch the store work — setup, a real purchase, and delivery:

https://www.youtube.com/watch?v=ywK3ndXzZpA

**You are the merchant.** That is the whole design:

* **Your till.** Visitor payments go into your own Stripe account. This plugin creates the checkout with your keys and confirms the payment with Stripe before anything is generated. It never holds, routes, or touches your visitors' money — your customers, your refunds, your storefront.
* **Our fuel.** Generation runs against prepaid credits on your Malvyn account, bought wholesale. Every clip a visitor buys draws credits at the published per-tier rate; you set the retail price on top.
* **Cost transparency, built in.** The pricing screen shows your wholesale credit cost beside every price you set, works out your margin per sale, and warns you in plain language before a price goes live below your cost.

**Two services to sell:**

* **Video Generation** — text-to-video in three quality tiers (Standard, Premium, Ultra), 5 or 10 seconds, in 16:9, 9:16, or 1:1, each tier priced by you.
* **Lip Sync** — the visitor uploads a video and an audio track; the speaker in the video is synced to the audio. One flat price per job, set by you.

**How a sale works**

1. The visitor picks a service, describes or uploads, and sees your price.
2. They pay on Stripe's hosted checkout, under your account.
3. The plugin confirms the payment with Stripe server-side — only then is the generation submitted, spending your credits.
4. The visitor follows progress on a private tracking link (no account needed) and watches or downloads the finished clip right on your page. The clip also lands in your Media Library.
5. If a generation fails, your credits are refunded in full, automatically — and the sale is flagged in your Sales list, because refunding the visitor is yours to do from your Stripe dashboard.

**Guardrails that protect you**

* **Prepaid, always.** The storefront only sells what your credit balance can cover. When the balance reaches zero, selling pauses automatically and visitors see your paused message — never a paid order you cannot fulfil.
* **Payment before generation, always.** No confirmed payment, no generation, no exceptions.
* **A guided setup checklist** walks the whole hookup: connect your Malvyn account and load credits, connect Stripe (test keys first, if you like), set prices, place the storefront with the block or the `[malvyn_sell_ai_videos]` shortcode.

== Installation ==

1. Upload the `malvyn-sell-ai-videos` folder to `/wp-content/plugins/`, or install the plugin through the WordPress plugins screen.
2. Activate the plugin.
3. Follow **Sell AI Videos → Setup**: it checks each prerequisite live and tells you what is missing.
4. In **Settings**, paste your Malvyn API key and test the connection; load prepaid credits on your Malvyn account.
5. Paste your own Stripe publishable and secret keys (test mode first is fine) and test the Stripe connection.
6. Set your retail prices — the margin table shows your cost and what you keep.
7. Add the **Malvyn Sell AI Videos** block to a page, or use the `[malvyn_sell_ai_videos]` shortcode. That page is your shopfront.

== Frequently Asked Questions ==

= What do I need before I can sell? =

Two prerequisites. (1) A Malvyn account with an API key and prepaid credits loaded — credits are the wholesale fuel every generation burns. (2) Your own Stripe account, with its publishable and secret keys pasted into the plugin settings — Stripe is the till your visitors pay into. Opening a Stripe account is free and takes a few minutes. The storefront stays paused, showing your message, until both are in place and your balance is above zero.

= Who receives the visitor's money? =

You do. Payments are created on your own Stripe account with your own keys and settle to you like any other Stripe payment. The Malvyn service never sees or handles visitor payments; it only counts the credits each generation spends.

= What does a generation cost me? =

Credits, at the service's published rates: per 10 seconds of video — Standard 1 credit, Premium 3, Ultra 6; Lip Sync 2 credits per 10 seconds of source material. Your actual rates are read live from your account and shown in the plugin. Credits are prepaid on your Malvyn account — a $40 first load (20 credits), then $10 increments (5 credits each) whenever you need them, with volume packs at 500 credits ($1,000) and 2,000 credits ($3,600) for heavy users; standard loads work out to $2.00 per credit. The pricing screen turns that into a per-sale cost and margin in your own currency.

= How long are credits good for? =

Credits are good for 24 months from purchase. We email you a warning 90 days, and again 30 days, before any balance is due to lapse — an expiring balance never arrives as a surprise.

= What happens if a generation fails? =

Your credits for that job are refunded in full, automatically, by the service — you never need to ask. The visitor's payment is separate: it sits in your Stripe account, so refunding the visitor is yours to do. The plugin flags the sale in your Sales list ("visitor paid — refund due from you") with a link straight to the payment in your Stripe dashboard.

= What if my credit balance runs out mid-day? =

Selling pauses itself. The storefront checks your balance before every checkout; when it cannot cover a job — or reaches zero — visitors see your paused message instead of a checkout, and no payment is taken for a generation you cannot start. Top up your credits and selling resumes on its own.

= How does the visitor get their video? =

On your site. After paying, the visitor lands back on your storefront page, which becomes their private tracking link (an unguessable address — no account or email needed). The finished clip appears there to watch and download, and a copy is also delivered into your Media Library.

= I run WooCommerce. Does this use my WooCommerce checkout? =

Not in this version — and the plugin says so openly: it detects WooCommerce and notes it on the setup checklist. In 1.0.0, storefront payments run through the Stripe account you connect directly in the plugin settings. WooCommerce checkout integration is planned for a later version. Your WooCommerce shop itself is untouched either way.

= Can I test before going live? =

Yes. Stripe keys have a test/live switch in the settings. Use test keys and Stripe's test card (4242 4242 4242 4242) to run the full purchase flow end to end without real money.

= Which currencies can I sell in? =

USD, EUR, GBP, CAD, AUD, NZD, CHF, SEK, NOK, DKK, PLN, SGD, HKD, JPY and KRW — the currency you pick in settings is the currency your prices are in and your Stripe account charges in.

= Where are finished videos stored? =

In your own site's Media Library, as regular attachments. They stay there even if you deactivate or uninstall the plugin. A visitor's uploaded Lip Sync source files are stored only until their job finishes, then deleted.

== External Services ==

This plugin connects to two external services, for two different jobs:

**The Malvyn generation service** (store.malvyn.ai) creates the media. After a visitor's payment is confirmed, their prompt text — or, for Lip Sync, the URLs of the video and audio files they uploaded to your site — is sent to the service over HTTPS, authenticated with your account's API key. The service processes the job, reports its status, charges and refunds your prepaid credits, and provides the finished file, which the plugin downloads into your Media Library.

Malvyn generation service Terms of Service: https://store.malvyn.ai/terms
Malvyn generation service Privacy Policy: https://store.malvyn.ai/privacy

**Stripe** (stripe.com) takes the visitor's payment for YOU. The plugin uses your own Stripe account's keys to create a Checkout session and to read that session back and confirm payment before generating. Card details are entered on Stripe's hosted checkout and never touch your site or this plugin.

Stripe Terms of Service: https://stripe.com/legal
Stripe Privacy Policy: https://stripe.com/privacy

== Screenshots ==

1. The storefront on a page, as your visitors see it: pick a service, tier and duration, see your price, describe the video, and check out through your own Stripe.
2. The Setup checklist: the two prerequisites (credits loaded, Stripe connected), prices, and storefront placement — each checked live, with the storefront's open/paused state up top.
3. The Sales list: every visitor purchase with what they paid, the credits it burned and got back, its status, and a refund-due flag with a link to the payment in Stripe when a generation failed.
4. The visitor's tracking view: after paying, the visitor follows progress on a private link — no account needed — and watches or downloads the finished clip right on your page.

== Changelog ==

= 1.0.0 =
* Initial release: sell Video Generation and Lip Sync from your own WordPress site.
* You are the merchant: visitors pay your own Stripe account through Stripe Checkout; payment is confirmed server-side with Stripe before any generation is submitted.
* Prepaid wholesale credits with a per-job balance guardrail — selling auto-pauses at zero balance, showing your own paused message.
* Owner pricing with cost transparency: wholesale cost panel, live margin calculator, and below-cost warnings.
* Guided setup checklist covering both prerequisites (Malvyn credits + your Stripe), pricing, and storefront placement.
* Private per-purchase tracking links: visitors watch progress and download finished clips on your page; clips also land in your Media Library.
* Failed generations refund your credits in full, automatically; the sale is flagged in the Sales list as a refund due from you to the visitor.
* Gutenberg block and `[malvyn_sell_ai_videos]` shortcode sharing one storefront, with owner design controls (accent colour, layout, button label, visible selectors).
