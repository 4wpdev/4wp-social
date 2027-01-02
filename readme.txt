=== 4WP Social ===
Contributors: 4wpdev, anatolikkk
Tags: youtube, tiktok, cross-posting, social, video
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 0.22.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Cross-post videos from WordPress to YouTube and TikTok by API — from a 4WP Drive package, a button in the editor, or an AI agent.

== Description ==

**4WP Social** connects your site with social platforms. Three modules:

* **Posting** (active) — the site publishes to platforms: YouTube (video, cover, SRT captions) and TikTok (Direct Post).
* **Share** (contour) — visitors share your pages.
* **Feed** (contour) — show social feeds on the site.

A plugin by [4wp.dev](https://4wp.dev/).

= Three ways to publish =

1. **Button** — the 4WP Social box in the post editor: pick the video, captions and cover from the Media Library, choose platforms, press *Publish to selected*.
2. **4WP Drive package** — `meta.json` declares `platforms` with `"mode": "api"`. During the Drive import the plugin copies the video, captions, cover and the platform copy file into WordPress; when the post is published the platforms are queued.
3. **AI agent** — abilities `forwp-social/publish`, `forwp-social/status`, `forwp-social/platforms` (WordPress Abilities API, exposed through 4WP MCP Connector).

= meta.json platform entry =

`"youtube.com": { "mode": "api", "video": "clip.mp4", "captions": "clip.en.srt", "cover": "poster.jpg", "file": "clip-youtube.md", "privacy": "public" }`

The copy file uses `## Title`, `## Description`, `## Tags` (or `## Caption`) sections with fenced blocks.

= External services =

This plugin sends your video, captions, cover, title and description to the platforms you connect, only when you publish:

* **YouTube Data API v3** (Google) — upload, thumbnail, captions. [Terms](https://developers.google.com/youtube/terms/api-services-terms-of-service), [Privacy](https://policies.google.com/privacy).
* **TikTok Content Posting API** — upload and status. [Terms](https://www.tiktok.com/legal/page/global/tik-tok-developer-terms-of-service/en), [Privacy](https://www.tiktok.com/legal/page/row/privacy-policy/en).
* **Pinterest API v5** — OAuth, boards, image pins, video upload (media) and video pins; api-sandbox.pinterest.com for apps with Trial access. [Terms](https://policy.pinterest.com/en/developer-guidelines), [Privacy](https://policy.pinterest.com/en/privacy-policy).
* **Bluesky (AT Protocol, bsky.social)** — login with an app password, the post text with the uploaded video, or with a link card and the cover image. [Terms](https://bsky.social/about/support/tos), [Privacy](https://bsky.social/about/support/privacy-policy).
* **Threads API** (Meta, graph.threads.net) — OAuth, the post text and the public URL of the cover image. [Terms](https://developers.facebook.com/terms/), [Privacy](https://privacycenter.instagram.com/policy).
* **Tumblr API v2** (api.tumblr.com) — OAuth2, the post text, link to the post, tags and the uploaded cover image. [Terms](https://www.tumblr.com/docs/api_agreement), [Privacy](https://www.tumblr.com/privacy).
* **Mastodon REST API** (the server you enter, mastodon.social by default) — your account name, the post text with link and hashtags, the uploaded video or cover image, sent with your access token. [Terms](https://mastodon.social/terms-of-service), [Privacy](https://mastodon.social/privacy-policy).
* **Dailymotion API v2** (api.dailymotion.com, oauth2.dailymotion.com and the upload server it returns) — your channel names, the uploaded video, its title, description with the link, tags and language, sent with your private API key. [Terms](https://legal.dailymotion.com/en/terms-of-use/), [Privacy](https://legal.dailymotion.com/en/privacy-policy/).
* **DEV.to (Forem API)** — the article text, title, tags, cover URL, canonical URL, series name and organization, sent with your API key. [Terms](https://dev.to/terms), [Privacy](https://dev.to/privacy).
* **Hashnode (GraphQL API, gql-beta.hashnode.com)** — the article text, title, description, tags, cover URL and canonical URL, sent with your Personal Access Token. [Terms](https://hashnode.com/terms), [Privacy](https://hashnode.com/privacy-policy).
* **GitHub REST API** (api.github.com) — the article text, title, description, tags, series, canonical URL and the cover image are committed to the repository of your GitHub Pages site, sent with your access token. [Terms](https://docs.github.com/en/site-policy/github-terms/github-terms-of-service), [Privacy](https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement).
* **daily.dev Public API** (api.daily.dev) — your profile and squads; the article text, title and cover URL, or a link to the post with a short comment, sent with your API token. [Terms](https://daily.dev/tos/), [Privacy](https://daily.dev/privacy/).
* **World Programming Society API** (www.worldprogramming.org) — the article text as HTML, title, description, cover URL and the URL of the original, sent with your API token.

OAuth tokens and app secrets are stored encrypted in your database.

== Frequently Asked Questions ==

= Why are my TikTok posts private? =

TikTok restricts apps that have not passed its audit to private (SELF_ONLY) posts. Submit the audit in the TikTok developer portal.

= Does it need 4WP Drive? =

No. The editor button works on its own. 4WP Drive adds automatic publishing from `meta.json` packages.

== Changelog ==

= 0.22.0 =
* World Programming Society: new connector with an API token. The Markdown article is sent as HTML with the cover on top and a link to the original; "Update the article" changes the same post.
* A date is enough: API platforms with `scheduled_for` in meta.json, or with a date set by hand, go out on their own. A date that has passed never starts anything.
* A platform added to meta.json after the import is queued too; texts and files are taken from the hub when the post goes out.
* TikTok by date uses the default visibility from Settings.
* Platforms: "Always" and "Sometimes" groups.

= 0.21.0 =
* GitHub Pages: new connector. The article and its cover go to the repository of a Jekyll site as one commit, GitHub builds the site, and the platform is marked as published when the page opens.
* The series is the folder: `series` and `nav` of the text file give `/{series}/{part}/`, `part: 0` is the first page of the series. The same `series` field as for DEV.to.
* "Update the article" changes the same file and keeps its date, without a copy.
* Its own access token, for one repository. Content may come from any 4WP Drive source.

= 0.20.0 =
* Dates from the package: `"scheduled_for"` of a platform in `meta.json` fills the date in the editor boxes and in the calendar. A date without time means 09:00 site time. A date set by hand always wins.
* Platforms with an API still wait for the button: the date is ready in the field, the button schedules it. Only with auto-queue switched on do they go out on that date by themselves.
* Telegram: manual platforms with the same date come in one message; the reminder after publication skips platforms with a later date.
* Telegram: the reminder is repeated every 8 hours until the platform is marked as published or cancelled. Cancel, Cancel all and Restore are in the 4WP Social Manual box, the message links to it. The interval is in the settings, 0 = once.
* New manual platform: GitHub Pages (`github.io`).
* Automatic reminders are sent only from the production site, so a local copy of the database stays silent.

= 0.19.0 =
* DEV.to: publish as your profile or as an organization. Add organizations in Accounts, then choose in the post box or set `"account"` in the `dev.to` entry of `meta.json`. Without a choice articles go to the profile, as before.
* DEV.to: a new article for an organization is saved as a draft first and published only when DEV.to confirms the organization.
* DEV.to: a changed `account` or `series` in `meta.json` refreshes the imported package.
* Bluesky: a package without a video is published as text with a link card and the cover image.

= 0.18.0 =
* Telegram: a reminder is sent when the date you set by hand for a manual platform comes (with "Send the Telegram reminder" switched on). It names the platform and what to post; platforms already published are left out.
* Extension API: type of the site record and of what is sent, publication date, all images of a platform, and a route to read a package image.
* Titles in the extension API are plain text, without HTML entities.

= 0.17.0 =
* Dailymotion: new connector (API v2, private API key from Dailymotion Studio). Uploads the package video up to 100 MB with title, description, link and tags, allows content reuse, and waits until it is encoded. New platform, disabled until you switch it on.

= 0.16.0 =
* Mastodon: new connector (REST API, access token of your own application). One post per package: text up to 500 characters with the link and hashtags, plus the video or the cover image with alt text. New platform, disabled until you switch it on.

= 0.15.0 =
* GIF of the day: a checkbox in the GIF record, one GIF at a time.

= 0.14.1 =
* A GIF and its material share platform links: a material marked as published (extension, editor, queue) updates the GIF, a GIF pushed or linked by hand marks its materials.
* WP-CLI: wp forwp-social gif sync copies missing links in both directions.
* Site toolbar: no empty gap above the panel heading when the admin bar is shown.

= 0.14.0 =
* Tenor: manual GIF platform. The button opens tenor.com/gif-maker, the link is added by hand.
* GIF box: a link field for every platform, GIPHY included. A link goes to the platform of its host.
* KLIPY ids keep the whole slug of the link.
* wp forwp-social gif import also refreshes the material's platforms from meta.json; the text of the material is not touched.
* Videos: empty video file, duration and captions fields are filled from the files attached on import.
* Site toolbar: a button that opens the platform link in a new tab.

= 0.13.0 =
* GIF module: CPT "gif" (no single pages) and "gif-series" taxonomy. GIFs from a material's package media are imported on package import and linked to the material.
* GIF platforms from the GIF list: push to GIPHY (row and bulk action), KLIPY link by hand. Platform ids are kept per GIF and given to cross-posting via the forwp_social_material_gifs filter.
* Block forwp-social/gif-board for the /gif/ page. WP-CLI: wp forwp-social gif import|list|push.

= 0.12.0 =
* GIPHY: uploads the package GIF (the "cover" of the giphy.com entry) with tags and a link back to the post. Connect an API key in Accounts.
* KLIPY: manual platform. KLIPY has no upload API: the button opens klipy.com/create, the link is added by hand.

= 0.11.1 =
* Manual platforms have a date only when you set one. A cleared date stays empty, and nothing is marked as waiting on its own.
* Package import takes a file that is already in the Media Library instead of uploading a copy (compared by contents).
* New: a toolbar in the bottom right corner of the site, for administrators only. Home, lists (videos, blog…) and single pages each show their own numbers, platforms and links.
* Analytics: Google Analytics comes first and has its own panel: metric cards that switch the chart, the previous period on the same chart, pages with search, channels and sources.
* Analytics: "Sources" next to a page shows who opens it: previous page, session source, full address, country and device.
* Analytics: YouTube has the same panel: engaged views, part of the video watched, where viewers come from, search queries, and "Sources" for every video. Open days are not compared with full ones.
* Analytics: periods are buttons, and every panel has its own "Fetch data" button. The GA4 Property ID moved to Settings → Accounts → Google.
* Fixed: posts of Facebook, Instagram and TikTok could show more views for 7 days than for 28.

= 0.11.0 =
* Facebook: a post without a video now goes to the Page as text with a link card. Packages with a video are still Reels.
* The queue no longer accepts what cannot be published: the reason is shown next to the platform in the editor.
* Text files of social platforms may be plain text, and {{original.url}} / {{original.title}} are replaced there too.
* daily.dev: new connector (Public API, API token). Articles go to your squad in full, video posts as a link with a short comment. "Update the article" edits the same post. daily.dev has no canonical URL, so a link to the original is added when the text has none.
* daily.dev requires the paid "API posting" feature of the squad; Accounts shows whether it is on. On sites with a saved platform list, choose the daily.dev connector in Platforms.

= 0.10.1 =
* Editor: each platform has its own state. A queued platform no longer locks the button for the others.
* Articles (DEV.to, Hashnode): own publish date and "Already on …?", same as the media platforms.
* "Publish again" is now a button in the row of a published platform; for articles it is "Update the article".
* A date set before the post is published stays: publishing the post no longer starts that job early.
* The button publishes at once, or on the date you set. The meta.json delay applies only to automatic publishing.

= 0.10.0 =
* Block editor: the Media, Articles and Manual boxes moved from the Post tab to their own 4WP Social panel (share icon in the top bar). The classic editor keeps the boxes.
* Hashnode: new connector (GraphQL API, Personal Access Token). Articles from the package file with title, tags, cover and canonical URL; choose the blog in Accounts. Public packages are published, others are saved as drafts; "Publish again" updates the same article. On sites with a saved platform list, choose the Hashnode connector in Platforms.
* Articles: new filter forwp_social_article_body runs on the Markdown body before cross-posting (API and extension). 4WP Advanced Code uses it to replace ```mermaid fences with the diagram's static PNG; if a diagram has no PNG yet, publishing stops with a clear error.

= 0.9.0 =
* Tumblr: new connector (Tumblr API v2, OAuth2). One post per package: the text, the cover / featured image (uploaded, works on a local site too) and a link card to the material; package tags become Tumblr tags. The blog is the primary one of the account or the one set in Accounts. Private packages are posted as private. Over the daily Tumblr limit the job is retried later.

= 0.8.3 =
* Queue: an empty or missing 4WP Planner no longer blocks publishing. New setting "Who lets a queued job start": the queue (automatic, default) or 4WP Planner. In automatic mode every queued job goes at its time; 4WP Planner can still hold a job. Planner mode applies only while 4WP Planner is active.
* Queue: Facebook, Instagram, TikTok and Threads jobs that were already uploaded are checked on every run, approved or not. Before, an unapproved job stopped being checked after the upload and was closed as "stuck" two hours later.
* "Run now" approves the job.
* Admin on phones: the queue list and "Who is in the queue now" show each job as a card; before, the columns overlapped and the page scrolled sideways.

= 0.8.2 =
* Threads: video posts. A package with a video (MP4 / MOV in the Media Library) is published as a Threads VIDEO; without a video — the cover image; without both — text with a link preview. The job stays "processing" while Meta prepares the video.

= 0.8.1 =
* Queue: jobs waiting for approval in 4WP Planner no longer block the queue. The worker passed over them but still counted them against the two uploads per run, so the two oldest unapproved jobs held the queue forever and newer jobs never went out.
* Queue: a job left in "processing" for over 2 hours (upload interrupted, no answer from the platform) is marked failed, with Retry available, instead of staying open forever.
* Queue tab: "Who is in the queue now" panel: worker last and next run, auto-publishing, approval rule, and every open job with the reason it waits (ready, scheduled, post not published, waiting for approval, processing, stuck).
* Queue tab: "Open queue log" button: plain-text report of the queue and the last worker runs, current at the moment of the click.
* WP-CLI: `wp forwp-social queue [--format=json]` prints the same report.
* Analytics: daily metrics table is created as InnoDB. On MySQL with MyISAM as the default engine the table was not created and daily charts stayed empty.

= 0.8.0 =
* Threads: new connector (Threads API, its own OAuth connection, separate from Meta). Text posts with a link preview, or the cover / featured image with the text. Text over 500 characters is shortened, the trailing link is kept. Public posts only.
* TikTok: a failed job shows TikTok's error code and HTTP status next to the message.

= 0.7.5 =
* Video cards: with a media lightbox (4WP Smart Link 1.5.2+) hover plays a muted preview and a click opens the video with sound in a lightbox; without it, tap to play stays as before.
* Square corners on video players and cards.

= 0.7.4 =
* Queue: one row per network, grouped under the post. Each row shows the network's own text, a readable status with the full message, planned / started / updated / published dates and its own Run, Retry, Check and Delete. Deleting one network no longer hides the rest of the post.

= 0.7.3 =
* TikTok: a TikTok panel in the post box, as the TikTok Content Sharing Guidelines require for the Direct Post audit — account name and avatar, video preview, editable title, "Who can view this video" with no default, Comment / Duet / Stitch off by default (greyed out when the account disables them), "Disclose video content" with Your brand / Branded content and their labels, consent text with the Music Usage Confirmation (and Branded Content Policy) links, max video length check.
* TikTok: posts only with the choices made in the panel. The plugin no longer picks the privacy itself; a TikTok job without choices fails with a hint to publish from the post box.
* REST `GET forwp-social/v1/tiktok/creator`.

= 0.7.2 =
* TikTok: the analytics scopes (user.info.profile, user.info.stats, video.list) are requested only when turned on in Platforms → TikTok → step 2. Before, every connect asked for them and TikTok refused the login with a "scope" error when the approved app lacked them.
* TikTok: step 3 shows the permissions the next connect will request.
* TikTok analytics: a clear message names the missing scopes instead of an API error.

= 0.7.0 =
* Analytics: daily metrics are stored in their own table (`forwp_social_metrics`). The first run loads a year of YouTube history, then every run rewrites the last 7 days.
* Analytics: one shared panel for all platforms — period filter (7 / 28 / 90 / 365 days, this / last month, custom) and "Fetch now" in the header, tiles with change vs the previous period, chart with tooltips, click a day for its top 5, sortable table (newest first by default).
* Account totals and period totals in one row; clicking a day shows its stats, then its top 5. Each video row links to its page on the site (post type icon + path).
* LinkedIn: upload the Aggregate analytics .xlsx export — impressions, engagements and new followers by day, posts, audience demographics. Each file adds its days.
* Google Analytics (GA4): page views, users, sessions and engagement by day, top pages, traffic channels and sources. Needs the analytics.readonly scope (Reconnect Google) and the GA4 Property ID.
* YouTube, TikTok, Facebook and Instagram on the panel. Instagram: reach by day (the only daily series Instagram gives), posts per period from daily snapshots. Facebook: Page insights by day (views, engagements, new follows; needs read_insights), Reels per period from daily snapshots. TikTok gives lifetime counters only: the plugin stores a daily snapshot and shows the change, so TikTok history starts with the first collection. REST `forwp-social/v1/analytics/items` (items of a period, cached for a day).

= 0.6.2 =
* Pinterest: "Sandbox access token" field. With "post to the sandbox" on, pins, media and boards use this token (the OAuth token is rejected by the sandbox).
* Pinterest sandbox: the board is created automatically when the sandbox has none.
* Calendar: jobs of a scheduled post start at its publish time, not on the day they were queued.
* Editor: own publish date per platform (API and manual), a queued job can be moved. "Already on …?" for every platform; linking drops the queued job.

= 0.5.7 =
* Version number fixed: the plugin header and Stable tag now match the release tag.

= 0.5.5 – 0.5.6 =
* New admin structure: Dashboard · Calendar · Analytics · Settings. Platforms moved under Settings; old links redirect.
* Dashboard: month tiles, scheduled posts, failed jobs, active platforms (manual / API / API not connected), analytics status. Full page width.
* Analytics (skeleton): YouTube (YouTube Analytics API, last 28 days), TikTok, Facebook and Instagram (Meta Graph insights). Data is fetched only with the "Fetch now" button and shown as raw JSON. Google Analytics is planned.
* Manual import: upload a CSV export for platforms without an API (LinkedIn first). Other platforms can be added with the `forwp_social_analytics_sources` filter.
* REST `forwp-social/v1/analytics` and `analytics/refresh`. Filter `forwp_social_oauth_scopes` for extra OAuth scopes.
* YouTube asks for the `yt-analytics.readonly` scope; reconnect Google to grant it.
* Queue: first and default tab, status chips, update time with date.

= 0.5.4 =
* Facebook Reels and Instagram Reels via Meta (Graph API).
* Queue: "Run now" and "Delete" for jobs.
* No automatic publishing outside the production environment.

= 0.5.3 =
* The 4WP Social Media box shows on pages and on any post type that has a meta.json package, not only on videos.
* Cross-posting board (browser extension) lists packaged posts of every public post type.
* TikTok: videos up to 64 MB upload as one chunk. A 10–20 MB file was sent as one 10 MB chunk and TikTok rejected it ("The chunk size is invalid").

= 0.5.0 =
* Cross-posting center: Platforms page with a dynamic list. Each platform is manual or bound to one plugin connector; a connector binds to one platform only.
* Status index per post and platform: "Social" column in post lists, Calendar page with site content first, month statistics and a day popup, Queue → List and Month, REST `forwp-social/v1/calendar`, read locally without GitHub requests.
* Manual platforms: waiting status after a delay, "Mark as published" in the editor, Telegram reminder (off by default), REST `forwp-social/v1/crosspost*` for the browser extension.
* Abilities: `forwp-social/calendar`, `forwp-social/scheduled`; `forwp-social/platforms` now lists manual platforms too.
* WP-CLI: `wp forwp-social reindex`, `wp forwp-social migrate-seo [--dry-run]`.

= 0.4.0 =
* New platform: DEV.to. Connect with an API key; the key is verified before saving and stored encrypted.
* New editor box for text articles on posts with a meta.json package. The text comes from the platform "file" (front matter, "# Title", Markdown body), the canonical URL points to the original.
* Privacy "public" publishes; other values, or "published: false" in the file, save a DEV.to draft. "Publish again" updates the same article.

= 0.3.0 =
* New platform: Bluesky (AT Protocol). Connect with a handle and an app password (no developer app); the password is verified before saving and stored encrypted.
* Bluesky posting: text with link and hashtag facets (300-grapheme limit, hashtags added while they fit), video embed up to 100 MB with aspect ratio; public posts only.
* Accounts tab: Bluesky card with connect, test connection and disconnect.

= 0.2.0 =
* Video module: video post type, series taxonomy and tags (filled from the package), SRT captions.
* Post video block (`forwp-social/post-video`): player for the single video page, tap-to-play card for archives and loops.
* Link an existing YouTube video to a post instead of uploading it again.
* Editor box: package media by default, publish button states with job polling; shown only on opted-in post types.

= 0.1.0 =
* Modules: Posting (YouTube, TikTok), Share and Feed contours.
* Drive package import into the Media Library, publishing queue, editor button, REST and abilities.
