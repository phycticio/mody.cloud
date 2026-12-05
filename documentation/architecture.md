# Architecture

## Current stack (unchanged)

The infrastructure is the Docker stack already in this repository. The briefing's stack recommendations were deliberately not adopted (see below).

| Layer | Implementation | Defined in |
| --- | --- | --- |
| Web server | Nginx (alpine). Serves 80/443, proxies PHP to `wordpress:9000`. | `compose.yml`, `config/nginx/app.conf.template` |
| Application | Image built from the official `wordpress:${WORDPRESS_IMAGE_VERSION}` (PHP-FPM alpine). Adds gd, mysqli, pdo_mysql, zip, bcmath, exif, redis, msmtp, WP-CLI and Composer. Imagick comes with the official image (ImageMagick 7.1 with WebP, AVIF and HEIC; `mody-images` relies on it, 2026-11-14). | `config/Dockerfile` |
| Database | MariaDB 11.4.7 (`database` service) | `compose.yml`, `config/my.cnf` |
| Cache | Redis (alpine) container. No object-cache plugin is installed yet. | `compose.yml` |
| Mail | The `mody-mail` MU plugin (`app/web/mu-plugins/mody-mail/`, decided by the maintainer on 2026-11-10; it replaced WP Mail SMTP, used from 2026-11-09) sends all of the platform's mail. It has no settings screen: it reads `MAIL_SENDER_EMAIL`, `MAIL_SENDER_NAME` and `BREVO_API_KEY` from the environment (`.env`, through `env_file`). Every message leaves from that one sender; the name replaces only WordPress's default "WordPress". With `BREVO_API_KEY` set, `wp_mail()` is handed a `BrevoMailer` that posts each message to Brevo's transactional API (production, see [Temporary exceptions to rule 1](#temporary-exceptions-to-rule-1)). Without it, WordPress sends as usual: PHP's `mail()` through msmtp to Mailpit, which captures everything locally, served at `MAIL_HOST` through Nginx. Production without the key fails every message with a clear error instead. Every failure's reason (never the key, never the message) goes to PHP's error log as `[mody-mail] Email not sent: …`. Stage and production disable Mailpit (profile `never-start`) and do not load its Nginx template. No library: Brevo's API is one HTTPS request (`wp_remote_post()`); any dependency it ever needs goes in `app/composer.json`. Test: `scripts/mail-test.php`. | `app/web/mu-plugins/mody-mail/`, `compose.yml`, `config/nginx/mailpit.conf.template`, `config/php/` |
| Images | The `mody-images` MU plugin (`app/web/mu-plugins/mody-images/`, decided by the maintainer on 2026-11-14): every uploaded JPEG, PNG or HEIC is stored as a WebP, upright, at most 2560 pixels on a side, without camera data; the sizes are WebP. Imagick in the app image does the work (ImageMagick with WebP, AVIF and HEIC; GD otherwise). No outside service, no settings. [tickets/image-optimization.md](../tickets/image-optimization.md) | `app/web/mu-plugins/mody-images/` |
| SEO | The `mody-seo` MU plugin (`app/web/mu-plugins/mody-seo/`, decided by the maintainer on 2026-11-16: Mody's plugins do one thing each, see [Mody plugins](#mody-plugins)): a page's SEO title and SEO description, post meta on every public post type, edited in the editor's sidebar and printed in the head; the page's title and excerpt when empty. No outside service, no settings. [tickets/seo.md](../tickets/seo.md) | `app/web/mu-plugins/mody-seo/` |
| Site languages | The `mody-languages` MU plugin (`app/web/mu-plugins/mody-languages/`, decided by the maintainer on 2026-11-10): translations as pages, language prefixes in addresses, the switcher and the translation matrix, on every site. No third-party multilingual plugin and no outbound calls. | [tickets/site-languages.md](../tickets/site-languages.md) |
| Backups | The `backup` service (production only, `compose.prod.yml.sample`; decided by the maintainer on 2026-11-14): restic, run by the host's Ofelia, sends the database every 6 hours, and the uploads, the server's `.env` and `compose.prod.yml` and Nginx Proxy Manager's data every night, to an encrypted repository at Infomaniak Swiss Backup (Switzerland). The dumps also stay on the laptop's internal disk. `bin/restore-drill` restores the newest snapshot into scratch containers and checks it. [tickets/backups.md](../tickets/backups.md) | `config/backup/`, `bin/restore-drill` |
| Dependencies | Composer. WordPress plugins and themes install into `app/web/`. | `app/composer.json` |
| Plugins | Pinned to the versions first installed by hand in production, and brought into Composer on 2026-11-04: Wordfence 9.0.2 (security; removed on 2026-11-21, replaced by our own Mody Security, [tickets/security-plugin-replaces-wordfence.md](../tickets/security-plugin-replaces-wordfence.md)), `ai` 1.5.0 (WordPress AI features), `ai-provider-for-ollama` 1.4.0 and `mcp-adapter` 0.7.1 (exposes WordPress abilities to MCP clients). The OpenAI and Mistral providers installed with them were removed. Spectra (`spectra-blocks` 1.0.13) added on 2026-11-06, network-activated, then a MU plugin since 2026-11-08 (Composer installs it into `web/mu-plugins/spectra-blocks/`, M3-11), guarded by `SpectraGuard` ([mvp-spec.md §10](mvp-spec.md#10-plugin-market-and-capability-gating)). Antispam Bee 2.11.13 added on 2026-11-10, a MU plugin the same way (`web/mu-plugins/antispam-bee/`), with its outside checks pinned off by the `mody-antispam` plugin ([tickets/antibot-altcha.md](../tickets/antibot-altcha.md)). Members switch installed plugins on their own site's Plugins screen; platform plugins are hidden from them (M4-02, same section). | `app/composer.json` |
| Dev tooling | Query Monitor and its `db.php` drop-in symlink; User Switching 1.12.2 (added 2026-11-08 at the maintainer's request, to act as another user locally, for example a member; checked: no outbound calls). The only dev requirements. `bin/deploy` builds with `--no-dev`, so neither reaches production. | `app/composer.json`, `app/web/db.php` |
| JS and CSS build | `@wordpress/scripts` through pnpm: `src/` compiles into `app/dist`. Only the libraries a feature needs ([theme-development.md](theme-development.md#rules)). | `package.json`, `config/webpack/config.js` |
| Environments | `compose.yml` plus `compose.local.yml` (local, mkcert TLS). Stage and production are compose overrides where TLS ends at an upstream proxy. Production is described in [Production](#production). | `compose.local.yml`, `compose.stage.yml.sample`, `compose.prod.yml.sample` |
| Deployment | Pull requests merged on GitHub; `./bin/deploy` builds the merged `origin/main` in its own checkout, then syncs an rsync allowlist over SSH, with checks and a confirmation. | `bin/deploy` |

## Repository layout

WordPress core and content are split Bedrock-style. Core lives in `app/wp`, content in `app/web`.

```text
.
├── app/                         # mounted at /var/www/html in the containers
│   ├── composer.json            # Composer root
│   ├── index.php                # front controller, loads wp/wp-blog-header.php
│   ├── wp-config.php            # configured from environment variables
│   ├── wp/                      # WordPress core (generated by ./bin/version, not tracked)
│   ├── web/                     # WP_CONTENT_DIR
│   │   ├── themes/theme/       # the FSE theme (the only tracked theme)
│   │   ├── plugins/             # Composer-managed, not tracked
│   │   ├── mu-plugins/          # Mody's plugins (mody-<name>/ and its loader mody-<name>.php), Spectra and Antispam Bee
│   │   ├── uploads/             # media, not tracked
│   │   └── db.php               # symlink to the Query Monitor drop-in
│   ├── dist/                    # pnpm build output (not tracked)
│   └── assets/                  # inherited from an earlier project, see local-development.md
├── bin/                         # helper scripts (wp, composer, certs, version, db, build, deploy, ...)
├── config/                      # Dockerfile, my.cnf, nginx/, php/, webpack/, bin/*.config
├── documentation/               # this documentation and the briefing PDF
├── src/                         # JS and SCSS sources for @wordpress/scripts
├── compose.yml                  # base stack
├── compose.local.yml            # local overrides (wildcard server_name, Xdebug build arg)
├── compose.*.yml.sample         # stage and production overrides
├── sample.env                   # copy to .env
├── wp-cli.yml                   # WP-CLI alias used by ./bin/wp
├── package.json, pnpm-lock.yaml # JS build with @wordpress/scripts
├── AGENTS.md, CLAUDE.md         # agent instructions
└── readme.md
```

`wp-config.php` sets `WP_CONTENT_DIR` to `app/web` and `ABSPATH` to `app/wp/`. **No address carries `/wp`** (decided by the maintainer on 2026-11-10): every site's `home` and `siteurl` are its bare domain (`https://mody.cloud`), and `WP_SITEURL` matches (multisite reads the options, not the constant). Nginx serves core from the root by rewriting `/wp-admin`, `/wp-includes` and root `wp-*.php` into `/wp/` internally (not `xmlrpc.php`: it is refused, see [Security hardening](#security-hardening)), and sends any old `/wp/…` address to the same address without `/wp` (a 308, which keeps a posted login form's method; it names `https://$host`, so `/wp//evil.example` cannot leave the site). Other redirects are relative (`absolute_redirect off`), so they stay `https` behind the proxies.

## Mody plugins

Decided by the maintainer on 2026-11-16 ([tickets/independent-mody-plugins.md](../tickets/independent-mody-plugins.md)). It replaces "platform logic lives in one MU plugin" (`mody-platform`) and the exceptions made to it one by one (`mody-mail`, `mody-languages`, `mody-analytics`, `mody-images`, `mody-seo`).

- **One thing each.** A Mody plugin takes care of one single thing.
- **Independent.** Each has its own folder (`app/web/mu-plugins/mody-<name>/`), loader (`mu-plugins/mody-<name>.php`), plugin header, namespace (`Mody\<Name>`), autoloader, assets and tests. It runs with no other Mody plugin present. It reaches another only through hooks that one documents, or behind a `class_exists()` or `function_exists()` check with a fallback. A missing plugin means less is done, never a fatal error.
- **Every Mody plugin is a normal plugin; some are loaded as MU plugins** (decided 2026-11-17). Each is written as a normal plugin. Plugins for performance, for languages and global plugins (what must hold on every site, with no switch) are loaded as MU plugins (always on, nobody can switch them off). **Every Mody plugin that exists today is a MU plugin.** Where a future normal Mody plugin lives (`app/web/plugins/` is Composer-managed and not tracked) is an open question in the ticket.
- **The plugin header** lets the same folder run as a normal plugin in a site downloaded with Take your site with you, as `mody-seo` does.
- **Load order.** WordPress loads `mu-plugins/*.php` alphabetically. A plugin that needs another checks for it from `plugins_loaded` (Mody Billing, the signup in Mody Members, the dashboard's board and analyst), never at load time. The Spectra guard must load before Spectra: `mody-spectra` sorts before `spectra-blocks`, as a MU plugin and as a normal one.
- **How they talk.** Through hooks one plugin documents and another answers, such as `mody_dashboard_sections` and `mody_dashboard_section_<slug>` (Mody Dashboard), `mody_brand_context` (Mody Brand), `mody_agent_site_locked` (Mody Agent), `mody_site_limit`, `mody_can_create_site`, `mody_sites_payment_pending`, `mody_sites_on_launch_offer` and `mody_sites_plan_url` (Mody Sites), `mody_onboarding_no_site_url` and `mody_onboarding_free_until` (Mody Onboarding). Otherwise behind `class_exists()`. A plugin built on another (Mody Billing on Mody Members and Mody Sites, the analyst on Mody Agent) checks once, where it registers.
- **REST routes** keep the namespace `mody-platform/v1` they always had, so no address changed.
- **The `ai` plugin** names a MU plugin by its folder: Mody's own MU plugins (`mody-*`) are approved for the Infomaniak connector (Mody Agent's `ConnectorApprovals`; Mody Locks pins the same on member sites).

Every Mody plugin, all loaded as MU plugins (since 2026-11-17 there is no `mody-platform`):

| Plugin | One thing | A downloaded site carries it |
| --- | --- | --- |
| `mody-admin-colors` | Ocean as every user's wp-admin scheme | Yes |
| `mody-agent` | Mody: the model, the chat in the editors, its tools | No |
| `mody-analytics` | The cookieless visitor counter | No |
| `mody-antispam` | Antispam Bee without its outside checks | Yes |
| `mody-billing` | Card payments through Mollie | No |
| `mody-brand` | Mission, tone and Settings → Brand | No |
| `mody-dashboard` | Every site's Dashboard, the analytics board and its analyst | No |
| `mody-domains` | Custom domains | No |
| `mody-embeds` | Embeds the Embed block does not cover well: a Mixcloud channel, Beatport's player (2026-12-05) | Yes |
| `mody-export` | Take your site with you | No |
| `mody-fonts` | The Font Library with the Mody fonts | No (Inter is baked into the theme) |
| `mody-health` | Network Admin → Mody → Health: the platform at a glance, for super admins (2026-11-20) | No |
| `mody-images` | Web-efficient uploads and how big a picture may be | Yes |
| `mody-languages` | Site languages | Yes |
| `mody-locks` | What members may not do | No |
| `mody-login` | The login page in the site's brand | Yes |
| `mody-mail` | Outgoing mail | No |
| `mody-members` | Accounts (free since 2026-11-20), the signup chat, invites | No |
| `mody-onboarding` | The first login and the editor tour | No |
| `mody-palette` | Palette-only color pickers | Yes |
| `mody-patterns` | The Mody pattern collection and placeholders | Yes |
| `mody-profiles` | Profile pictures, initials, one network profile | Yes |
| `mody-security` | ALTCHA, rate limits, secrets, hardening | No |
| `mody-seo` | A page's search appearance and its shared links (Open Graph, 2026-12-05) | Yes |
| `mody-sites` | The New site wizard, provisioning, the quota | No |
| `mody-spectra` | Spectra without its outside connections | Yes |
| `mody-storage` | 500 MB per site | No |
| `mody-styles` | Writing a site's Global Styles | No |
| `mody-updates` | No updates from wp-admin | No |

A new feature gets a plugin of its own, or joins the plugin whose one thing it is.

## Target system

```text
Member ──▶ WordPress (accounts, wizard, site panel)
              │  stores        ┌──────────────────────┐
              ├──────────────▶ │ each site's settings │  the brand (M2-08)
              │                │ and Global Styles    │
              │                └──────────┬───────────┘
              │ site creation / "add page"│
              ▼                           ▼
        Agent (MU plugin, WP AI Client) ─ SYSTEM(the site's brand) + USER ─▶ Infomaniak AI (Switzerland)
              │                                                  Qwen/Qwen3.8-27B-FP8
              │ ◀──────────── serialized Gutenberg blocks ───────┘
              ▼
        Block validator (syntax, JSON, whitelist, HTML, palette slugs, local media)
              │ valid
              ▼
        WordPress, in-process (no REST, no Application Password) ──▶ site content + styles
              │
              └──▶ Infomaniak Newsletter API (domain + monthly sending cap)
```

| Component | Role | Phase |
| --- | --- | --- |
| WordPress | Subdomain Multisite, one site per generated website (enabled in M0-01). Site 1 is the main site (the home page and the signup). | 0 |
| FSE block theme | Header, footer, templates and global styles are blocks and JSON editable with Gutenberg. | 0 |
| Spectra | Extra block library alongside native Gutenberg. `spectra-blocks` (Brainstorm Force's current Spectra; `ultimate-addons-for-gutenberg` is now "Spectra Legacy") is in Composer since 2026-11-06, and a MU plugin since 2026-11-08 ([M3-11](../tickets/M3-11-spectra-mu-plugin-all-blocks.md)). `SpectraGuard` (the `mody-spectra` plugin) switches off every part of it that connects outside Europe ([mvp-spec.md §10](mvp-spec.md#10-plugin-market-and-capability-gating)). It is the platform's block library; the fork into our own `mody/*` blocks is set aside ([tickets/mody-blocks-from-spectra.md](../tickets/mody-blocks-from-spectra.md)). | 0 |
| Agent | Tool loop and block validator in the MU plugin, calling models through the WordPress AI Client with the Infomaniak provider. Its actions are WordPress abilities (category `mody`), which MCP clients can also call. The first, `mody/generate-page`, and the validator exist (2026-11-06). See [ai-engine.md](ai-engine.md). | 1 |
| Infomaniak AI Services | Model inference in Switzerland. See [ai-engine.md](ai-engine.md). | 1 |
| Infomaniak Newsletter | Per-domain sending with monthly caps. See [newsletter.md](newsletter.md). | 3 |
| Infomaniak DNS | Domain DNS, included with the domain. | 0 |
| Dedicated Hetzner VPS | The briefing's top membership tier. Not offered since 2026-11-10: the plans stop at 10 sites ([membership-tiers.md](membership-tiers.md#open-questions)). | 3 |
| Payments | Mollie (EU), decided 2026-11-01. See [mvp-spec.md](mvp-spec.md#4-price-launch-offer-and-billing). | 3 |

### Briefing recommendations not adopted

The briefing's stack section (§2) and Docker plus Nginx Proxy Manager section (§8) describe a different infrastructure. The current repository stack replaces it.

| Briefing recommendation | Decision |
| --- | --- |
| Nginx Proxy Manager as the TLS and proxy layer, with a proxy host for `mody.cloud` | Not adopted. The stack's own Nginx is used. Stage and production samples assume TLS ends at an upstream proxy, which can be NPM or anything else. |
| The sample `docker-compose` in §8 (stock `wordpress:latest`, `mariadb:10`, `mody_net`) | Superseded by `compose.yml`. |
| Matomo self-hosted container | Not part of the stack. Analytics is undecided. Whatever is chosen must be EU-hosted and GDPR-coherent. |
| Hosting description (single European VPS with a static IP, one A record) | Not prescribed. Only the sovereignty rule applies: servers in Europe or Switzerland. |

### Invariants that carry over from the briefing

- Only the web tier is public. The PHP-FPM container and the database are never reachable from the internet. Any proxy admin UI must be IP-restricted.
- `compose.yml` publishes Xdebug (`9003`) and MariaDB (`3306`) for local work, on the loopback address only (`127.0.0.1`, so nothing on the network reaches the development database). `compose.prod.yml.sample` resets both and must be used in production. Production has used it since 2026-11-04.
- Credentials and Application Passwords never go into the repository, into logs or into prompts.
- The Nginx document root is `app/`, which also holds `auth.json` (Composer credentials), `composer.json`, `composer.lock`, `vendor/`, `logs/`, `dumps/` and `wp-config.php`. `config/nginx/app.conf.template` serves static files only from an allow-list of folders and denies the sensitive names besides, in any letter case. Keep these rules when the template changes: [Security hardening](#security-hardening).

### Security hardening

Added 2026-11-12 after a security audit. `config/nginx/app.conf.template` is the place, with a comment on every rule; the test is `scripts/nginx-hardening-test.sh` (renders the template, runs `nginx -t` in a throwaway container for the local and the production variant, then checks every rule with curl).

- **Letter case.** The document root can be a case-insensitive disk: production is a Mac behind Colima's sshfs mount, where `/Logs/debug.log` is the file `/logs/debug.log` (and `/AUTH.JSON` is `auth.json`). Every filename rule is therefore case-insensitive (`~*`). A PHP address in any other case than `.php` is a 404, never served as text.
- **What is served from disk** is an allow-list: `web/uploads`, `web/plugins`, `web/mu-plugins`, `web/themes`, `dist`, `assets`, and core's `wp-admin` and `wp-includes` (reached through the rewrites). Every other address goes to WordPress, even if a file exists under `app/` (`/core`, a stray dump, a copy of a config). **A new public folder under `app/` must be added to the allow-list**; a new private one needs nothing. `web/uploads/downloads/` (the main site's plugin zips and `latest.json`, which installed Mody plugins ask for their update notice) is served the same way, with no access log (2026-11-21, [product-pages-bari-and-plugins.md](../tickets/product-pages-bari-and-plugins.md), part 5).
- **Denied by name** on top of that: `auth.json`, `composer.*`, `vendor/`, `logs/`, `dumps/`, `wp-config.php`, dotfiles (except `/.well-known/`), `*.sql`, `*.sql.gz`, `*.log`, `*.bak`, `*.md`, `*.yml`, `package*.json`, core dumps (`core`, `core.<pid>`) inside the served folders, readme, license and changelog files and archives next to plugin and theme code, and PHP under `web/uploads/`. PHP runs only from `index.php`, core (`/wp/…`) and the code folders; `xmlrpc.php` and `wp-trackback.php` are 404 (nothing uses them, and XML-RPC skips ALTCHA).
- **Core dumps.** `compose.yml` sets `ulimits: core: 0` on the PHP and database containers (`docker exec` included), `.gitignore` lists `app/core` and `app/core.*`, and `bin/deploy` neither sends them nor stays silent about one on the server. A dump holds the container's whole environment.
- **Request bodies.** `client_max_body_size` is 32M everywhere. The upload endpoints a member uses raise it to 1024M (PHP's per-file limit, [membership-tiers.md](membership-tiers.md)): `/wp-admin/async-upload.php` and `media-new.php`, and the REST routes `wp/v2/media` and `wp/v2/font-families` (also under a language prefix such as `/es/`). Nginx reads the limit in the location a request *ends in*, so each of those is a PHP location of its own; **a new endpoint that takes big files needs one too**. The three PHP locations carry the same FastCGI parameters; change them together.
- **Headers.** `server_tokens off`, `expose_php = Off` (`config/php/security.ini`) and `fastcgi_hide_header X-Powered-By`; `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `X-Frame-Options: SAMEORIGIN` (not on WordPress embeds, `/embed/` and `?embed=true`, which exist to be framed). HSTS is sent only when this Nginx ends the TLS connection itself; behind a proxy (all of production) the proxy owns it. No Content-Security-Policy yet: the editors need a tested one.
- **Published ports.** `compose.yml` binds MariaDB and Xdebug to `127.0.0.1`.
- **Accepted for now: the PHP container receives the whole `.env`** (`env_file`), including `DB_ROOT_PASSWORD`, `SATISPRESS_KEY` and `SITE_ADMIN_PASSWD`, which PHP never needs, and PHP-FPM workers inherit it. Narrowing it to an explicit `environment:` list risks silently changing behavior on production, whose `.env` cannot be read from here, so it waits for its own change. The plan: list what PHP uses (`WORDPRESS_*`, `HOST_NAME`, `PROXY_NAME`, `APP_DOMAINS`, `ENVIRONMENT*`, `INFOMANIAK_*`, `BREVO_API_KEY`, `MAIL_*`, `SITE_ADMIN_*` only for `bin/install`), give `DB_ROOT_PASSWORD` to the database only, test every script that reads it (they can use a local override), and remove `SITE_ADMIN_PASSWD` from the production `.env` after install. Until then, keep the server's `.env` free of what the stack does not use.
- **Not done here:** rate limiting (`limit_req`) needs the visitor's real address first (Cloudflare and the proxy hide it from this Nginx), and a Content-Security-Policy (above).

### Multisite (enabled, M0-01)

Subdomain Multisite is on. `wp-config.php` reads `WORDPRESS_ALLOW_MULTISITE`, `WORDPRESS_MULTISITE` and `WORDPRESS_SUBDOMAIN_INSTALL`; `compose.yml` still defaults all three to `false`, and `sample.env` sets them to `true`. The wildcard `server_name` comes from `compose.local.yml` locally, and the wildcard certificate from `APP_DOMAINS` (`*.${HOST_NAME}`) via `./bin/certs`. In production the wildcard certificate for `*.mody.cloud` is terminated upstream; the briefing proposes a DNS challenge against Infomaniak DNS for it.

Two constants in `wp-config.php` deserve attention, because they are the pieces a subdomain network breaks on:

- **`DOMAIN_CURRENT_SITE` is `HOST_NAME`, always without a port.** `wp-includes/ms-settings.php` strips only `:80` and `:443` from the request host before looking the site up, so a host carrying any other port never matches `wp_site.domain` or `wp_blogs.domain` and every request ends on the `wp-signup.php` "site not installed" redirect. Requests therefore have to arrive on a standard port: either the stack's Nginx owns 443, or a proxy in front of it does and forwards the original `Host` header. `NGINX_HTTP_PORT` and `NGINX_HTTPS_PORT` are only where the container publishes itself on the host and must never reach a site URL.
- **`COOKIE_DOMAIN` is the main network domain**, which is what gives members the one shared login across all subdomains that the access model assumes ([mvp-spec.md](mvp-spec.md) §3). A `Domain` attribute covers subdomains even without a leading dot (RFC 6265 §5.2.3).

Where a proxy fronts the stack, it needs a server name covering `*.${HOST_NAME}` as well as the bare host, or only the main site answers over HTTPS and the subsites fail TLS on an unrecognised SNI name. Details and the local check are in [local-development.md](local-development.md#site-urls-never-carry-a-port).

## Production

**Status, checked 2026-11-04.** `https://mody.cloud` is live. It serves the network's main site: WordPress 7.1.4, subdomain Multisite, theme `theme`, with public registration disabled. No member subsite is reachable from the internet yet. None of the platform features exist yet (registration, billing, wizard, agent). See [roadmap.md](roadmap.md).

### Request path

```text
Visitor
  └─▶ Cloudflare (proxied DNS record, terminates TLS)       ← temporary exception to rule 1, see below
        └─▶ home router, ports 80 and 443
              └─▶ home.local: Nginx Proxy Manager (proxy_app), Let's Encrypt certificate for mody.cloud
                    └─▶ http://mody_cloud_server:80  (plain HTTP over the Docker network proxy_default)
                          └─▶ mody_cloud_server (Nginx) ─▶ mody_cloud_app (PHP-FPM)
                                                             ├─▶ mody_cloud_db (MariaDB 11.4.7)
                                                             └─▶ mody_cloud_redis
```

**Members' custom domains** (2026-11-13, [tickets/custom-domains.md](../tickets/custom-domains.md)) take another path: the member's CNAME points at `sites.mody.cloud`, a DNS-only record (not proxied by Cloudflare) on the home's address, so the request goes straight to the router, then to a proxy host that the platform creates in Nginx Proxy Manager through its API (with its own Let's Encrypt certificate), then to the stack like `mody.cloud`'s. WordPress maps the host to the site in `app/web/sunrise.php`. The app container reaches NPM's API at `NPM_API_URL`.

### Host

| Item | Value |
| --- | --- |
| Machine | `home.local`, an SSH alias in the maintainer's `~/.ssh/config`. It is a MacBook Air M3 (macOS) on the home network. The same machine runs about a dozen other Compose projects. Eight of them are WordPress stacks built from the same template, and since 2026-11-04 all of them disable Mailpit in their `compose.prod.yml` the same way. |
| Docker | Colima, Docker context `colima`, `sshfs` mounts, `USER_ID=502`. Non-interactive SSH sessions do not have Homebrew in `PATH`, so prefix commands with `PATH=/opt/homebrew/bin:$PATH`. Nothing starts Colima at login (no `brew services` entry, no LaunchAgent), so after a reboot every site on the host stays down until someone runs `colima start`. |
| Project directory | `/Volumes/Extreme/mody.cloud`, an external disk, since 2026-11-10 (found when a deploy failed; `bin/deploy`'s default since 2026-11-17). From 2026-11-09 to 2026-11-10 it was `/Users/javo/web/sites/mody.cloud` on the laptop's internal disk. Until then it was `/Volumes/Toshiba/mody.cloud`, on an external USB disk that failed twice (see [Open questions](#open-questions), Production host). It is a plain copy of the deployable files, not a git checkout. `REVISION` records the deployed commit and, since 2026-11-17, WordPress's version. |
| Proxy | Nginx Proxy Manager, Compose project `proxy` (container `proxy_app`) in `~/web/npm`. Its data is in the named volumes `proxy_data` and `proxy_letsencrypt`. The proxy host for `mody.cloud` (id 18, also `*.mody.cloud` and `sites.mody.cloud`) forwards to `http://mody_cloud_server:80` over the shared Docker network `proxy_default` (seen 2026-11-14; it was `http://host.docker.internal:8195` before), and NPM sends `X-Forwarded-Proto`, which `wp-config.php` trusts. Change proxy hosts in the NPM admin UI. If that is not possible, update both the `proxy_host` row in `/data/database.sqlite` and the generated `/data/nginx/proxy_host/<id>.conf`, then run `nginx -s reload` in `proxy_app`. NPM also serves `plugins.mody.cloud` (the SatisPress Composer repository, its own stack `mody_plugins_*`) and some unrelated hosts. |
| Stack | Containers `mody_cloud_*`. The server `.env` sets `HOST_NAME` and `PROXY_NAME` to `mody.cloud`, `WORDPRESS_ENVIRONMENT=production` and the three Multisite switches to `true`. `WORDPRESS_POST_REVISIONS=50`: WordPress keeps 50 revisions of each page, post and site style (the maintainer's choice on 2026-11-11, up from 3; `sample.env` and the default in `compose.yml` say the same). `WORDPRESS_DISALLOW_FILE_MODS=true`: plugins, themes and core change only through Composer and `./bin/deploy`, never from wp-admin. Since 2026-11-04 it loads `COMPOSE_FILE="compose.yml;compose.prod.yml"`, so Nginx publishes only 8195 (HTTP), and MariaDB, PHP-FPM and Xdebug publish nothing. Nginx mounts only the app template (no Mailpit server block) and the mkcert certificate from `config/ssl`, which serves an internal-only 443 listener. WordPress calls its own `https://mody.cloud` for WP-Cron and Site Health, and the Docker network alias points those calls at this container. Without the listener they fail, as they did briefly on 2026-11-04. Port 443 is never published. Mailpit is never started. |
| Server-owned files | `.env` (and its `.env.*` backups), `compose.prod.yml`, `app/auth.json`, `app/web/uploads/`, `app/logs/`, `config/ssl/`, `REVISION`, and `.user.ini` files. Deploys never send or delete them (Wordfence's own files were removed from the server on 2026-11-21). The deploy sends `app/files.sha256`, the list of code files Mody Security's file check compares with, and reloads PHP-FPM after a sync that changed files (OPcache kept old code once). |

### Deploying

**Pull requests, then a deploy of what GitHub merged** (decided by the maintainer on 2026-11-17, [tickets/deploy-through-pull-requests.md](../tickets/deploy-through-pull-requests.md); it replaces the local `--no-ff` merges of 2026-11-08):
1. Every change goes on its own topic branch from `origin/main`, named after its GitHub issue ([tickets.md](tickets.md)): `feature/#12-registration`, `fix/…`, `docs/…`. Work without an issue keeps the plain form, `feature/<topic>`.
2. Push the branch and open a pull request against `main`. Its body says `Closes #12` (or `Part of #12` when the ticket has more parts), the tests run and what is not checked.
3. The maintainer reviews it and merges it on GitHub with **Create a merge commit** (the only merge method the repository allows, so the branch stays visible in the history, as `--no-ff` did). GitHub deletes the branch and closes the issue. Nobody pushes to `main` directly; the `main` ruleset asks for pull requests.
4. Deploy with `./bin/deploy --env=prod`. It builds `origin/main` (what GitHub merged) in its own checkout and syncs that build, whatever branch the working copy is on.

Coding agents push branches and open pull requests when the maintainer asks; the maintainer merges. Only the maintainer asks for a deploy. The build needs the Node version in `.nvmrc` (22): the script stops at once on another version.

```bash
git fetch origin && git switch -c 'feature/#12-topic' origin/main   # 1. a branch per change
git commit …
git push -u origin 'feature/#12-topic'                               # 2. push it
gh pr create --base main --title "…" --body "Closes #12 …"           #    and open the pull request
#                                                                       3. review and merge on GitHub
./bin/deploy --env=prod --dry-run      # 4. build origin/main, run every check, list what would change
./bin/deploy --env=prod                #    the same, then type "prod" to sync
./bin/deploy --env=prod --ref=<sha>    #    a rollback: an earlier commit of main
```

**The release build.** `bin/deploy` builds in a git worktree of the commit, `~/.cache/mody.cloud/release` (outside the repository, because ESLint reads its parents' configuration; `DEPLOY_RELEASE_DIR` moves it). Every run cleans it but `node_modules`, then: `pnpm install --frozen-lockfile && pnpm build`, and `composer install --no-dev --optimize-autoloader` in a one-off container of the local app image (the same PHP as production; Composer's cache is `~/.cache/mody.cloud/composer`). The local stack and the working copy are never touched, so the local dev requirements stay installed. Three things are not in git and are copied in from the working copy: WordPress core (`app/wp`, installed by `./bin/version`; its version is shown in the preview and written to `REVISION`), the visitor-location file, and `app/auth.json` (for Composer; never sent). The local stack's app container must exist, because its image builds the release.

`bin/deploy` stops before it changes anything when one of these checks fails:

- The commit is not part of `origin/main` (production deploys only what was merged on GitHub), or Node is not 22.
- SSH needs a prompt. Key authentication and a host key already in `known_hosts` are required (`BatchMode`, `StrictHostKeyChecking=yes`).
- The target is not the production stack. The script checks for `compose.yml` and `.env` in the directory, which also catches a wrong or missing directory, and for `HOST_NAME=mody.cloud`.
- There is no WordPress core in `app/wp`, or no visitor-location file (the sync would remove the server's copy).
- The build fails, or it changes tracked files (for example the lockfile).
- The server's `app/composer.json` or `app/composer.lock` matches neither the commit being deployed nor the last deployed one (from `REVISION`). Then it was edited on the server, and the sync would delete what that edit added. A change made in the repository passes.
- The server's `app/web/plugins`, `app/web/mu-plugins` or `app/web/themes` has an entry the build does not, for example a plugin installed from wp-admin. Added after five wp-admin installs nearly got deleted on 2026-11-04. An entry the server's deployed `composer.lock` installed is Composer's own, and an entry git tracked at the deployed commit is ours (since 2026-11-17, when `mody-platform` was split), so the sync may remove them.

The preview shows the commit, WordPress's version, the deployed commit and what was merged since (or a warning when the deploy goes back in history), and every path to add, update or delete. Then it syncs an allowlist from the release with `rsync --checksum --delete-after` (contents, not times, because the release is a fresh checkout): `app/`, `bin/`, `config/`, `compose.yml`, `compose.local.yml`, the two compose samples and `wp-cli.yml`. Server-owned files are excluded, so they are never sent and never deleted. Nothing else is sent: documentation, tickets, `src/`, `node_modules/`, `.git` and `backups/`. Core dumps (`app/core`, `app/core.<pid>`) are neither sent nor deleted, and the script warns when the server has one: it holds the container's whole environment, so delete it there by hand ([Security hardening](#security-hardening)). Finally it writes `REVISION` (`commit`, `branch=main`, `wordpress`, `deployed_at`). A build and dry run take about a minute.

**Visitor locations** ([tickets/visitor-location.md](../tickets/visitor-location.md), 2026-11-13): run `./bin/geoip` before a deploy, at least monthly. It downloads DB-IP City Lite (Eris Networks S.A.S., France; CC BY 4.0) to `app/data/geoip/dbip-city-lite.mmdb`, checks it with our own reader, and the deploy carries it with `app/`. The file is not in git (about 130 MB). The server never downloads it. Nginx denies `/data/` and keeps it out of the allow-list. `bin/deploy` stops when the file is missing and warns when it is more than 45 days old.

The script does not restart containers. When `config/` or a compose file changes, it prints the command to run on the server: `docker compose up -d --build && docker compose restart nginx`. Nginx renders its templates only when it starts. Right after a sync, PHP may answer 500 for a second or two while files change under it (OPcache revalidates every 2 seconds); it heals by itself.

**No CI on GitHub** (2026-11-17): GitHub's hosted runners run on Azure (rule 1), so tests run locally and the pull request lists them. The Tamarind workflows in `.github/workflows/` were removed.

### Temporary exceptions to rule 1

Decided by the maintainer on 2026-11-04: two US services stay in production until Mody Cloud can afford to replace them. This is a cost decision, not a change to rule 1. Do not add other US services, and do not use these for anything new. One of them, Wordfence, was replaced by our own Mody Security on 2026-11-21 (the row below).

On 2026-11-09 the maintainer added Brevo for production mail, for the same kind of reason: "I know is not compliant with our ideals but is a service I am already paying for and it is good for what we need now, which is getting people to use the app."

| Service | What it does here | Direction for replacing it |
| --- | --- | --- |
| Cloudflare | Proxied DNS records for `mody.cloud` (and `*.mody.cloud`, M5-02). It terminates TLS, sees every request and hides the home connection's IP address. SSL mode "Full (strict)". **One new use, decided by the maintainer on 2026-11-08:** an API token, limited to DNS edits, that Nginx Proxy Manager uses for the Let's Encrypt DNS challenge of the `*.mody.cloud` certificate, so it keeps renewing ([M5-02](../tickets/M5-02-production-member-sites.md)). | DNS at Infomaniak with plain records and TLS at the proxy. This goes together with moving off the home connection (see the open question on the production host). |
| ~~Wordfence 9.0.2~~ | Security plugin, network-active, which contacted Wordfence's servers for firewall rules, malware signatures and scans. **Replaced on 2026-11-21** by our own `mody-security` (two-step login, login protection, firewall, file check, security log, alerts; no outside calls), [tickets/security-plugin-replaces-wordfence.md](../tickets/security-plugin-replaces-wordfence.md). Removed from `app/composer.json`; production loses it at the next deploy, after the ticket's Production steps. | Done. |
| Brevo (Brevo SAS, France) | Sends every email in production (2026-11-09). The `mody-mail` MU plugin posts each message to `api.brevo.com` with `BREVO_API_KEY` from the server's `.env` (since 2026-11-10; before, WP Mail SMTP's Brevo mailer). Brevo sees every message: recipients, subjects and bodies, including password-reset links. Where Brevo runs its sending is not checked here. | An EU relay that fits rule 1 (spec §16 question 2 named Infomaniak Mail or self-hosted): another transport class in `mody-mail` beside `BrevoMailer`, chosen by its environment values. |

### Deviations to resolve

These are differences between production and the conventions above. None of them is fixed by a deploy. The steps for them, and the decisions they need, are in [tickets/M5-02-production-member-sites.md](../tickets/M5-02-production-member-sites.md) (2026-11-08).

1. **Subsites cannot be reached.** There is no wildcard DNS record, and the NPM certificate and proxy host cover only `mody.cloud`. M2 needs `*.mody.cloud` (DNS, certificate and proxy host, as in [Multisite](#multisite-enabled-m0-01)). `www.mody.cloud` returns a Cloudflare 525 error, because the origin has no certificate for it.
2. **No outgoing mail until the Brevo API key is on the server.** Mail is sent by the `mody-mail` MU plugin since 2026-11-10 (the Mail row above; it replaced WP Mail SMTP). Without `BREVO_API_KEY` in the server's `.env`, every `wp_mail()` in production fails with "No mail transport: BREVO_API_KEY is not set.", so password resets and notifications are not delivered. Before 2026-11-04, Mailpit captured that mail and discarded it, which was also a loss, only a silent one. M1 needs real delivery for registration and billing emails. The steps on the server are in [M5-02 step 6](../tickets/M5-02-production-member-sites.md): a sending domain and an API key in Brevo, the key (and optionally the sender) in the server's `.env`, the old WP Mail SMTP block out of `compose.prod.yml`, then `docker compose up -d`.
3. ~~**`home` carries `/wp`.**~~ Resolved on 2026-11-10 ([M5-02 step 5](../tickets/M5-02-production-member-sites.md)): no address carries `/wp`, locally or in production (see [Repository layout](#repository-layout)).

## Open questions

- **WordPress.org update checks and rule 1** (raised 2026-11-08, M4-02). Core asks `api.wordpress.org` for core, plugin and theme updates: on a WP-Cron timer, on admin page loads (twice a day at most), and on every load of the Plugins screen (at most hourly). This is not new and happens for every admin today, but since M4-02 members open the Plugins screen too. **Decided and built 2026-11-08** ([tickets/updates-through-composer-only.md](../tickets/updates-through-composer-only.md), [mvp-spec.md §10](mvp-spec.md#10-plugin-market-and-capability-gating)). Nobody updates WordPress or a plugin from wp-admin: `Updates` (the `mody-updates` plugin) refuses the update capabilities to everyone. Core no longer checks on its own, so page loads never call WordPress.org for updates.
  - **Still calling it directly:** Site Health → Info, and WP-CLI run by hand (Wordfence's scans and activity report did too, until it was removed on 2026-11-21).
  - **Still open:**
    - whether those direct calls stay, given rule 1;
    - how the maintainer hears about security releases, for example `./bin/composer outdated` and `./bin/wp core check-update` run by hand;
    - the Dashboard's other WordPress.org calls: the Events and News widget, and the browser and PHP version checks. They are not update checks, and are not covered;
    - ~~the Pattern Directory~~: switched off on 2026-11-08. Every site's patterns are now the Mody collection, rewritten from the Directory and core, with the platform's own placeholder images ([tickets/design-market-themes-patterns.md](../tickets/design-market-themes-patterns.md));
    - ~~**Gravatar**~~ (found 2026-11-08): decided and built 2026-11-11. Avatars are local: pictures uploaded on the main site's profile, initials drawn at `/mody-avatar/`; nothing calls gravatar.com ([network-profile-local-avatars.md](../tickets/network-profile-local-avatars.md)).
- **The billing jobs run outside WP-Cron** (decided by the maintainer on 2026-11-13): the host's Ofelia scheduler runs `wp mody-billing run` daily inside the app container, from the `ofelia.job-exec.mody-billing.*` labels on the `wordpress` service in `compose.prod.yml.sample` (they replace compose.yml's stale newsletter labels there). The server's `compose.prod.yml` needs the same labels; `./bin/deploy` never sends it. The question below stays open for everything else on WP-Cron.
- **WP-Cron on subsites.** Docker's embedded DNS has no wildcard, so PHP in the app container cannot resolve `<slug>.${HOST_NAME}` and every loopback request from a subsite fails — WP-Cron spawning `wp-cron.php`, Site Health, REST calls between sites. Browser traffic is unaffected, because that path ends at Nginx and Nginx does have the wildcard `server_name`. `extra_hosts` is not a way out: Docker's `--add-host` takes an IP, not a service name, and one entry per site does not survive member-created sites. [mvp-spec.md](mvp-spec.md) §12 assumes WP-Cron is enabled and carries the hourly billing and sweep jobs, so this needs an answer before M1. The candidates are a static IP for the Nginx container plus generated `extra_hosts`, a `cron_request` filter in the MU plugin that posts to `http://nginx` with the target `Host` header (the pattern the agent service already uses), or `DISABLE_WP_CRON` with an external scheduler running `wp cron event run --due-now` per site. Workaround meanwhile: `./bin/wp --site=<slug> cron event run --due-now`. The agent chat does not depend on WP-Cron: its background jobs finish after the response with `fastcgi_finish_request()` ([ai-engine.md](ai-engine.md#background-jobs)).
- ~~**Per-site `theme.json`.**~~ Resolved (mvp-spec §7, built 2026-11-06 in M2-01): each site's identity goes through its own Global Styles (`wp_global_styles`), not a per-site file or a child theme. The briefing says the agent writes the site's `theme.json`; in Multisite all sites share one theme directory, so a per-site file is not possible.
- ~~**Payments provider.** The briefing prefers Mollie ("more European") over Stripe. Stripe sits uneasily with the sovereignty rule. Decide in Milestone 3.2.~~ Decided 2026-11-01: Mollie ([mvp-spec.md](mvp-spec.md) decision 2).
- **Where gating logic lives.** Likely a network-level plugin. Not specified.
- **Analytics.** Replacement for Matomo, if any.
- **Production host. Decided by the maintainer on 2026-11-14: the laptop at launch, for budget.** Production runs on a laptop, on a home connection shared with other projects. That is in Europe, so rule 1's location requirement holds, but it is not the European VPS the briefing assumes. A move to a VPS (Hetzner, Infomaniak) comes later, when revenue pays for it. Because of this, backups must leave the laptop (M5-01). **The project directory left the USB disk on 2026-11-09.** The disk failed for about an hour on 2026-11-08 (from about 19:10 CET): the kernel logged USB stalls, resets and `disk4s2: I/O error`, every access to `/Volumes/Toshiba` hung, and mody.cloud timed out until it recovered by itself at about 20:14. On 2026-11-09 it hung again and the stack went down. The same day the maintainer moved the project directory, with the code, `app/web/uploads/` and the server-owned files, to the internal disk (`~/web/sites/mody.cloud`, see [Host](#host)), and `bin/deploy` targets it. The database was never at risk: it is the Docker volume `mody_cloud_data` inside Colima's VM. A database backup streams from the database container (`--no-defaults`, so the client does not read `custom.cnf`, a bind mount from the project directory): `ssh home.local "docker exec mody_cloud_db sh -c 'MYSQL_PWD=\"\$MARIADB_ROOT_PASSWORD\" exec mariadb-dump --no-defaults -h127.0.0.1 -uroot --single-transaction --routines --triggers \"\$MARIADB_DATABASE\"'" > backups/<name>.sql` (with `/opt/homebrew/bin` in `PATH`). Replacing Cloudflare depends on this (see [Temporary exceptions to rule 1](#temporary-exceptions-to-rule-1)). Separately, the SSH alias `mody.cloud` in the maintainer's config points at a different Linux server, which does not serve the site (it answers 404 for `mody.cloud`). Its role is not documented.
