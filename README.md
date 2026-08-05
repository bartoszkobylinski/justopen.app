# justopen.app

**Self-hosted deep link generator** — paste a social URL, get a short link on your own domain that opens the native mobile app when possible and falls back to the web everywhere else.

This project is a **free, open-source alternative** to paid SaaS tools that charge for branded short links and app deep linking. You run it on your server; there is no subscription and no vendor lock-in.

You can also use [public, shared version of this software](https://justopen.app).

## What it does

1. **Home page** — You paste a supported URL (YouTube, Instagram, X, Facebook, LinkedIn). The app parses it and returns a **short link** on your domain (e.g. `https://yourdomain.com/yt/dQw4w9WgXcQ`).
2. **Short link visit** — Behavior depends on the device:
   - **Mobile (iOS / Android)** — A small landing page tries to open the **native app** via platform deep links (`youtube://`, `intent://`, etc.), with a fallback button to the canonical web URL.
   - **Desktop** — Immediate **HTTP redirect** to the original web URL (watch page, post, profile, etc.).

Nothing is persisted: **links are not stored in a database or on disk**. Short paths are derived from the original URL using rules in `services.php`, and resolved again on each request. Stateless by design.

The only exception is **optional click counting**, which is off until you switch it on — see [Analytics](#analytics-optional).

## Requirements

| Requirement | Notes |
|-------------|--------|
| **PHP** | 7.4+ recommended (typed code, closures in config) |
| **Web server** | Apache with `mod_rewrite` (see `.htaccess`), or equivalent rewrite to `index.php` |
| **HTTPS** | Strongly recommended so mobile apps and browsers trust your links |

**No configuration file.** Upload the project files to your domain’s `document_root` and it should work. Ensure URL rewriting sends non-file requests to `index.php` (included `.htaccess` does this on Apache).

Optional: edit `translations.php` for copy, or extend `services.php` to add providers — still no env vars or database setup.

## Supported services

| Service | Short prefix | Supported link types |
|---------|--------------|----------------------|
| **YouTube** | `/yt/` | Videos (`watch`, `youtu.be`, Shorts, live, embed), channels (`@handle`) |
| **Instagram** | `/ig/` | Posts, Reels, IGTV (`/p/`, `/reel/`, `/tv/`), profiles |
| **X** (Twitter) | `/x/` | Status / tweet URLs |
| **Facebook** | `/fb/` | Reels, Watch videos (`facebook.com` and `fb.watch`), profile posts, profiles (`facebook.com/<handle>`, `fb.me/<handle>`) |
| **LinkedIn** | `/li/` | Feed activity updates (`urn:li:activity:…`), shared posts (`/posts/<author>_<slug>-<id>-<code>` → `/li/p/<slug>`), member profiles (`/in/<handle>`) |

Hostnames and parsing rules live in [`services.php`](services.php). Pull requests that add providers or fix edge-case URLs are welcome.

## HTTP API

For programmatic use there is a single JSON endpoint that mirrors the home-page form — same parsing, same validation, no HTML.

**`POST /api/shorten`** — body is `application/x-www-form-urlencoded` with a single `url` field.

```bash
curl -X POST -d 'url=https://www.youtube.com/watch?v=dQw4w9WgXcQ' https://yourdomain.com/api/shorten
```

**`200 OK`**

```json
{
  "ok": true,
  "short_url": "https://yourdomain.com/yt/dQw4w9WgXcQ",
  "canonical_url": "https://www.youtube.com/watch?v=dQw4w9WgXcQ",
  "provider": "yt",
  "provider_label": "YouTube"
}
```

| Status | When | Body |
|--------|------|------|
| `400` | Unsupported or malformed URL | `{"ok": false, "error": "…"}` |
| `405` | Method other than `POST` (response carries `Allow: POST`) | `{"ok": false, "error": "…"}` |

Like the rest of the app the endpoint is **stateless** — nothing is stored; the short link is derived from the input on each call. There is **no authentication or rate limiting**; if you expose it publicly, put rate limiting in front of it (web server or proxy layer).

## Analytics (optional)

Want to know how many people click your links? There is a built-in counter and a small dashboard at `/stats`. It is **off by default** — the app stays fully stateless until you turn it on.

### Why not Google Analytics or Plausible?

They cannot see most of your clicks. On desktop a short link is an immediate HTTP redirect — no page is ever rendered, so no JavaScript tracker can run. On mobile the landing page jumps to the native app after ~120 ms, which usually kills the tracking request mid-flight. Counting therefore happens on the server, where every click is visible.

### Turning it on — two steps

1. Create a folder named **`data`** next to `index.php`. Its presence is the on/off switch; the web server must be able to write into it.
2. Inside it create a file named **`stats.key`** containing one line — your own secret password, at least 8 characters. This is what unlocks the dashboard.

Then open:

```
https://yourdomain.com/stats?key=YOUR-SECRET
```

To turn everything off again, delete the `data` folder. That also deletes the collected numbers.

### Security

The `data` folder holds the click database and your dashboard password, so it must never be downloadable over HTTP. The shipped `.htaccess` blocks it in two independent ways (a rewrite rule and a file-extension rule). **If your server does not use `.htaccess` — for example nginx — you must add an equivalent block yourself before enabling analytics.** Verify it by opening `https://yourdomain.com/data/stats.key` in a browser: you should get 403 or 404, never the file contents.

Without a valid `stats.key`, `/stats` returns a normal 404, so the dashboard does not reveal that it exists. The key travels in the URL, which means it can appear in server access logs; treat it as a shared password, not as a strong secret, and change it by editing the file.

Hardening for the cautious: move the database outside the document root by editing the `JO_STATS_DIR` constant in `analytics.php`.

### What is recorded

One aggregated row per day, short path and platform, holding a counter:

| day | short_path | provider | platform | hits |
|-----|------------|----------|----------|------|
| 2026-08-05 | /yt/dQw4w9WgXcQ | yt | desktop | 42 |

**No IP addresses, no user agents, no cookies, no per-visit rows.** A single visitor cannot be identified or reconstructed, which keeps the feature outside the reach of consent-banner requirements in most jurisdictions. Dates are UTC.

Requests from bots and messenger link previews (WhatsApp, Telegram, Slack, Discord, Facebook and friends) are filtered out — otherwise one paste into a group chat would inflate the counter by several clicks nobody made.

### Known limits

- It counts **clicks, not people**. Distinguishing visitors requires identifying them; this deliberately does not.
- The dashboard lists the 100 most clicked links and the last 14 days.
- If SQLite is unavailable or the folder is read-only, counting silently does nothing. A redirect is never allowed to fail because of analytics.

## Project layout

```
index.php          # Front controller
engine.php         # Routing, parsing, templates, security headers
services.php       # Provider definitions (parse + deep link templates)
translations.php   # UI strings (PL / EN)
analytics.php      # Optional click counting + /stats data (off unless data/ exists)
templates/         # HTML templates (server-side only; blocked from direct HTTP)
data/              # Created by you to enable analytics; blocked from direct HTTP
.htaccess          # Rewrite + protect templates/ and data/
```

## Author

**Jakub ‘unknow’ Mrugalski** — [mrugalski.pl](https://mrugalski.pl)

## Hosting tip

Probably the **cheapest place to host** this stack is a small VPS — for example **[Mikrus VPS](https://mikr.us)** (Polish micro-hosting, PHP + Apache friendly). Any shared hosting with PHP and rewrite support works too.

## Contributing

Bug fixes, new platforms, and documentation improvements are appreciated. **Send a pull request** on GitHub if you have something to share.

Suggested contributions:

- Additional services or URL patterns in `services.php`
- Translation tweaks in `translations.php`
- Template / accessibility improvements under `templates/`

## License

This project is released under the **[MIT License](LICENSE)**. You are free to use, modify, and distribute it with minimal restrictions; see `LICENSE` for the full text.
