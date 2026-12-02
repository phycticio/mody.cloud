# M5-01 · Hardening, production and launch checklist

**Milestone:** M5 · **Spec:** documentation/mvp-spec.md §15 · **Status:** in progress · **Issue:** [#10](https://github.com/phycticio/mody.cloud/issues/10). Refreshed 2026-11-08 (the wildcard DNS and TLS, `home` and mail moved to [M5-02](M5-02-production-member-sites.md)) and 2026-11-21 (what the security pass and the free service settled; the fresh-machine line moved to Bari, [product-pages-bari-and-plugins.md](product-pages-bari-and-plugins.md)).

## Goal
The free service ([free-mvp.md](free-mvp.md)) is launch-ready: member sites reachable in production, backups proven, and a security pass over everything the MVP added, signed off in this ticket.

## Already done
- **Production compose** (2026-11-04): the server runs `compose.yml` with `compose.prod.yml` from the sample. Only nginx's HTTP port is published; Xdebug and MariaDB publish nothing; Mailpit never starts (architecture.md, Host). There is no agent service any more: the AI runs in PHP since 2026-11-04.
- **Deploys** (2026-11-04): `./bin/deploy --env=prod`, with checks, from pushed commits on `main` only; since 2026-11-17 from pull requests merged on GitHub, built in their own checkout ([deploy-through-pull-requests.md](deploy-through-pull-requests.md)).
- **No updates from wp-admin** (2026-11-08): [updates-through-composer-only.md](updates-through-composer-only.md).

## Deliverables
- **[M5-02](M5-02-production-member-sites.md):** member sites in production (wildcard DNS and certificate, the proxy host), `home` without `/wp`, and real mail through an EU SMTP relay.
- **The production host: decided 2026-11-14, the laptop at launch, for budget** (architecture.md, Open questions). A European VPS (Hetzner, Infomaniak) later; replacing Cloudflare depends on it.
- **Backup and restore drill:** a full database and uploads backup, restored into a clean stack, with one member site checked end to end. Then a backup schedule. **Built 2026-11-14** ([backups.md](backups.md)): restic to Infomaniak Swiss Backup (database every 6 hours, the rest nightly) and `bin/restore-drill`; running on production since 2026-11-14, and the first drill passed (data: sites, members, every attachment, the server's files). The full-stack check is still to do.
- **WP-Cron on subsites** (architecture.md, Open questions): still open. Billing and backups run from Ofelia, not WP-Cron; Mody Domains schedules its check with WP-Cron. Which other scheduled work runs on subsites is to be listed before the sign-off (**Inference**: nothing found in the Mody plugins beyond Domains, by a grep on 2026-11-21).
- **Security pass** over M1 to M4:
  - **Endpoints:** nonce and capability checks on the wizard REST routes (`mody-platform/v1/sites`), the agent chat endpoint and its jobs, and the `mody/*` abilities' permission callbacks (REST and MCP). Inputs sanitized: the wizard fields, the logo upload, chat messages.
  - **Mollie:** the webhook's verification and the idempotency replay test (M1-01 part 3). Not a launch task while payments are off (2026-11-20); it comes back with the paid tiers.
  - **The registration chat** (M1-01 part 2, M1-03): since 2026-11-08 no card stands in the way, so each signup creates an account, a site and an email.
    - **Bot check, done:** since 2026-11-10, creating an account needs an ALTCHA solution ([antibot-altcha.md](antibot-altcha.md)); so do log in, lost password and visitors' comments.
    - **Rate limit, done:** built in the security pass of 2026-11-12 (`Security\RateLimit`, `Security\ClientAddress`, below); the visitor's real address reaching PHP was checked on production on 2026-11-20 ([launch-production-check.md](launch-production-check.md)).
    - **Email lookup, done:** since the same pass no answer reveals an existing account (below).
  - **Plugins on member sites:** the M4-02 rules (hidden plugins by every path) and the `ai` plugin's lock-down (M4-03).
  - **Secrets:** `INFOMANIAK_API_KEY`, `BREVO_API_KEY`, `NPM_API_*` and the Mollie keys only in the server `.env`, never in the database, logs or prompts (rule 6). `.env` untracked.
- **Monitoring:** Query Monitor is a dev requirement and never reaches production, so it is not the answer here. What is left:
  - the error log at `app/logs/debug.log`;
  - a simple system health page for super admins: site count, past-due count, failed provisioning jobs, agent errors from `mody_agent_events`. **Built on 2026-11-20** ([health-page.md](health-page.md), #29): Network Admin → Mody → Health, with Mody's tokens and their cost first, since the service is free.
- **Stale cleanup** (after launch is stable): the Tamarind leftovers listed in local-development.md, "Known stale items". `bin/build` is current and not on that list.

## Security pass (2026-11-12)
An audit of six surfaces (signup and login, the agent and REST, wp-admin handlers, member isolation, configuration, public features), each finding checked by a skeptic: about 30 confirmed, 10 rejected. Fixed in two rounds, each reviewed; the maintainer asked for "fix all security issues" and then "fix everything that needs fixing before deploy".
- **Nginx** (`config/nginx/app.conf.template`): every rule case-insensitive (production's disk is case-insensitive: `/AUTH.JSON`, `/Logs/debug.log` and `wp-config.PHP` could be served); PHP only from core and the plugin and theme folders; static files from an allow-list; core dumps, dotfiles, logs, SQL, archives next to code and plugin readmes refused; XML-RPC and trackbacks closed; the `/wp//host` open redirect fixed; 32 MB bodies except the media and font uploads (1 GB); `server_tokens` off, nosniff, Referrer-Policy, same-origin framing, HSTS when Nginx ends TLS; `expose_php` off (`config/php/security.ini`). Test: `scripts/nginx-hardening-test.sh`.
- **Compose and deploy:** no core dumps (`ulimits core: 0`), MariaDB and Xdebug published on localhost only, core files ignored by git and skipped by the deploy (which warns about one on the server).
- **Secrets:** ALTCHA has its own random secret; while the committed default salts are in use, a per-install secret replaces them (`Security\Secrets`): everyone is logged out once after the deploy, no `.env` change needed.
- **Rate limits** (`Security\RateLimit`, table `mody_rate_limits`, hashed keys): signup 3 per address and per mailbox a day and 30 an hour on the network; the chat's check 30 per 10 minutes; login 10 failures per address, 5 per account at one address, 100 per account (never refusing a browser the owner used before; a new password starts over); lost password 5 an hour; comments 10 an hour; ALTCHA challenges; the visitor beacon. The visitor's address (`Security\ClientAddress`): Cloudflare's header only from Cloudflare's ranges, else the rightmost public forwarded address.
- **Signup:** no answer reveals an existing account (same text, same timing: the site is built after the response); an existing address gets an email instead of a second account; names without links or markup; new logins are not the email's local part; passwords of at least 10 characters; ALTCHA solutions used once, atomically. Anonymous `/wp/v2/users` refused in any form; `?author=` does not reveal logins.
- **The agent:** one job per person and site, three on the network (`Agent\Slots`), deadlines, daily token budgets (`Agent\Budget`, see membership-tiers.md); page content, brand texts and titles fenced as data; a confirmation card when a lower-role user's text would change the whole site; editors do not see settings; `core/get-environment-info` for super admins only; the validator refuses event handlers and unsafe link schemes.
- **Member isolation:** Spectra's custom JavaScript stripped on every save path and off on member sites; every Spectra attribute printed as an element name checked against a safe list, at save and at render; legacy widgets gone for members; Tools → Delete Site refused until the real deletion flow; the plan's site limit counts owned sites (`mody_owner`); caps on admin-email changes (3 a day) and invitations (20 a day) with neutral messages; image dimension limits (logos and avatars 6,000 px; other uploads 20,000 px and 64 megapixels; ImageMagick resource limits); invitation keys out of the site download; 15 minutes between fresh download copies (not after a failure).
- **Accepted for now:** the PHP container receives every `.env` secret (narrowing `env_file` risks production; plan in architecture.md); anyone can send up to 1 GB to the three upload endpoints (Nginx cannot see a login).
- **Tests:** `scripts/security-signup-test.php`, `security-agent-test.php`, `security-isolation-test.php`, `nginx-hardening-test.sh`, plus the existing suites.
- **After the deploy, on the server:** recreate the containers and restart Nginx; delete any `app/core*`; check whether `/AUTH.JSON` or `/Logs/debug.log` answered before (if so, rotate the `plugins.mody.cloud` Composer credential and treat the logs as exposed).

## Small items before launch (2026-11-14)
- **The home page's promises** (rule 7): "Every plugin in our market" became "Everything built in" (Spectra's blocks, languages, cookieless visitor stats, antispam and image optimization; more plugins as we check them), because members have no plugin to switch on yet. Custom domains are no longer "soon" (built and live, 2026-11-13). Done in `scripts/home-page.php` and its translations, and published on production in all four languages.
- **The main site:** WordPress's "Sample Page" and its default "Privacy Policy" draft are in the trash. `wp_page_for_privacy_policy` points at the published privacy page (276), which core links from login and signup.
- **The theme's spacing sizes** are fixed without moving anything (theme-development.md, Design tokens).

## Launch checklist for the free service (2026-11-20)
Mody Cloud launches free ([free-mvp.md](free-mvp.md), decided by the maintainer on 2026-11-20): no payments, so Mollie's live key, invoices and the paid legal texts are not launch tasks any more. What is left, in order:
1. **The free service** built and deployed ([free-mvp.md](free-mvp.md), [#13](https://github.com/phycticio/mody.cloud/issues/13)).
2. **Every member screen in a real browser** ([launch-browser-check.md](launch-browser-check.md), [#17](https://github.com/phycticio/mody.cloud/issues/17)).
3. **Production checked end to end** ([launch-production-check.md](launch-production-check.md), [#16](https://github.com/phycticio/mody.cloud/issues/16)): the server's configuration, Spain only, a real signup, the restore's full-stack check, the Composer credential rotated, the legal pages after the adviser's read.
4. **Mody Security** ([security-plugin-replaces-wordfence.md](security-plugin-replaces-wordfence.md), #38): deployed 2026-11-21; two-step login set up by the maintainer on 2026-11-26 (a security key and an app); Q2 answered the same day; Q1, Q3 and Q4 left.
5. **The security sign-off** recorded below, after 1 to 4 (step 1 is done, deployed 2026-11-20 in `990aa62`).

## Acceptance (launch checklist)
- [x] Register (from Spain) → free site → edit in Site Editor → agent tool → all work over HTTPS on the production front end ([launch-production-check.md](launch-production-check.md)): `aliris.mody.cloud`, a real member, 2026-11-26.
- [ ] Restore drill completes with zero data loss on the test account, and WordPress runs on the restored data ([backups.md](backups.md)).
- [ ] Mody Security set up: two-step login on the maintainer's profile (done 2026-11-26: a security key and an app), Q1 to Q4 answered (Q2 on 2026-11-26; Q1, Q3 and Q4 open).
- [ ] WP-Cron on subsites answered, or recorded as not needed at launch.
- [ ] Security pass sign-off recorded in this ticket (the pass itself: above, 2026-11-12).

The fresh-machine line (`cp sample.env .env`, certificates, `docker compose up`, core install, multisite: a usable site) moved on 2026-11-21 to Bari, where other people run the stack ([product-pages-bari-and-plugins.md](product-pages-bari-and-plugins.md), parts 8 and 9).
