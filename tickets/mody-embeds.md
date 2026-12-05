# Mody Embeds: custom embeds, first a Mixcloud channel

**Builds on:** the embeds decision of 2026-11-11 (embeds are the member's choice), [independent Mody plugins](independent-mody-plugins.md), [Spanish by default](spanish-by-default.md) · **Feeds:** members' sites, first `www.phycticio.com` · **Status:** built on 2026-12-05, not deployed · **Issue:** [#58](https://github.com/phycticio/mody.cloud/issues/58)

## Goal (maintainer, 2026-12-05)
> Quiero crear un bloque de embed de mixcloud para phycticio.com para embeber mi canal de mixcloud en la web. Pero no quiero instalar un plugin para ello, podrias agregar un plugin de mody llamado mody-embeds para todos los custom embeds que puedan aparecer?

So: a Mody plugin, `mody-embeds`, that holds the embeds WordPress does not cover well. The first one is a Mixcloud channel.

## What exists today (checked 2026-12-05)
- **WordPress already embeds Mixcloud:** it lists Mixcloud as an oEmbed provider (`class-wp-oembed.php`), and the Embed block has a Mixcloud variation. A show's URL gives Mixcloud's player.
- **A channel's URL gives only a "Follow" card**, 200×250 pixels: the picture, the followers and a Follow button, with no player.
- **Mixcloud's player takes a show or a playlist, never a whole channel.** With a channel as its feed it says "Sorry we can't find that content" (checked in a headless browser).
- **Mixcloud's public API** (`api.mixcloud.com/<user>/cloudcasts/`, no key) lists a channel's shows, newest first.
- Nothing in Mody filters embeds or blocks Mixcloud. SpectraGuard refuses only its own list of hosts.

## Decision (maintainer, 2026-12-05)
Asked what the block shows, the maintainer chose **the latest show's player and a list of the recent shows**:
- the server reads Mixcloud's public API, cached for an hour;
- the visitor's browser loads the player, like any embed.

## Plan
1. **The plugin:** `app/web/mu-plugins/mody-embeds/`, the shape of `mody-seo`. It runs on every site and as a normal plugin in a downloaded site, so it goes in `Portable::PLUGINS`.
2. **The block `mody/mixcloud-channel`:**
   - **Settings:** the channel's address, how many recent shows to list (0 to 10, 5 by default) and a light or dark player.
   - **Rendering:** on the server.
     - **The player:** Mixcloud's own player with the newest show.
     - **The list:** the next shows, each with its date. A click plays it in the same player; without JavaScript it links to Mixcloud.
     - **No shows, or Mixcloud unreachable:** a link to the channel.
3. **Mixcloud's API:**
   - **One request per channel and hour,** shared by every site (a site transient).
   - **A failure is remembered for five minutes,** so a slow Mixcloud does not slow every page.
   - **Only a channel name in the address** (letters, digits, `_` and `-`).
   - **What is sent:** the channel's name and nothing about the visitor.
4. **Words:** in English in the code, Spanish and Catalan in `languages/`.
5. **The test:** `scripts/embeds-test.php`, with Mixcloud faked.

**Inference:** Mixcloud is in the United Kingdom, in Europe but outside the EU. The server's request is made because a member chose to embed their channel, so it falls under the embeds decision of 2026-11-11 and not under rule 1. The visitor's browser loads Mixcloud's player anyway, as with any embed.

## Open questions
- Q1. Which other embeds belong here when they come up. Each one is added to this plugin, not to a new plugin.

## Results

**Built on 2026-12-05** (`feature/#58-mody-embeds`), not deployed.

- **The plugin `mody-embeds`:**
  - **Files:** `app/web/mu-plugins/mody-embeds/` with its loader, `TextDomain`, `Mixcloud` (the channel and its shows) and `MixcloudChannel` (the block).
  - **The block:** `blocks/mixcloud-channel/` holds `block.json`, `style.css` and `view.js`; `assets/mixcloud-channel-block.js` is the editor. Both scripts are plain JS with no build step.
  - **Where it runs:** on every site, and in a downloaded site as a normal plugin (`Portable::PLUGINS`).
- **The block "Mixcloud channel":**
  - **In the editor:** you paste the channel's address. A wrong address gets its own message. The settings are the address, the shows in the list (0 to 10, 5 by default) and a light player. The preview is rendered on the server, and its links stay in the editor.
  - **On the page:** Mixcloud's player with the newest show, and the list with pictures and dates. A click plays a show in the same player and marks it. On a phone the date goes under the name. Without shows, a link to the channel.
- **Mixcloud's player:** the address Mixcloud's own oEmbed gives (`www.mixcloud.com/widget/iframe/?feed=<show's address>`). The `player-widget.mixcloud.com` address answered "Sorry we can't find that content".
- **A channel can refuse embedding:**
  - **NTS Radio's shows** show "Sorry we can't find that content" even in Mixcloud's own oEmbed iframe.
  - **Other channels play:** Spartacus, Mixmag, Resident Advisor and Worldwide FM.
  - **The block cannot tell beforehand:** the API has no such field. The list and the link to the channel still work.
- **Words:** 24 texts, in Spanish and Catalan (Claude's, for a native read).
- **Tests:**
  - `scripts/embeds-test.php`, with Mixcloud faked: all checks pass.
  - `scripts/mody-translations-test.php`: passes.
  - `scripts/export-portable-test.sh`: 55 of 55 pass, and Mody Embeds activates on a plain WordPress.
  - **Headless browser, local member site:** the editor (the address form, a wrong address, the preview) and the page at desktop and phone width (no sideways scroll). Clicking a show plays it. No JavaScript errors.
- **Not done:** the block on `www.phycticio.com` (after the deploy, in the editor: Insert → Mixcloud channel, then paste the channel's address).

