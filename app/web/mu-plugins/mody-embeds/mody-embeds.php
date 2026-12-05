<?php
/**
 * Plugin Name:       Mody Embeds
 * Description:       Embeds WordPress does not cover well: a Mixcloud channel, with its latest show's player and a list of its recent shows, and Beatport's player for a chart, a release or a track.
 * Version:           1.0.0
 * Author:            Mody Cloud
 * License:           GPL-2.0-or-later
 * Requires PHP:      8.1
 * Update URI:        false
 * Text Domain:       mody_cloud
 *
 * On the platform, mu-plugins/mody-embeds.php loads this file; a site
 * downloaded from Mody Cloud (tickets/take-your-site-with-you.md) runs it
 * as a normal plugin, so it carries its own header.
 *
 * Mody Embeds (asked by the maintainer on 2026-12-05, tickets/mody-embeds.md):
 * one job, the embeds WordPress's own Embed block does not cover well. Each
 * new one joins this plugin. Embeds are the member's choice (decided on
 * 2026-11-11): a member puts them on their own site.
 *
 * - **Mixcloud channel** (`mody/mixcloud-channel`, MixcloudChannel): core
 *   embeds a Mixcloud show, but a channel only as a small Follow card, and
 *   Mixcloud's player takes no channel. This block asks Mixcloud's public
 *   API for the channel's newest shows (Mixcloud, cached for an hour and
 *   shared by every site) and shows the newest in Mixcloud's player, with
 *   the recent ones listed below; a click plays one in the same player.
 *
 * - **Beatport** (Beatport, 2026-12-05): Beatport has no oEmbed and its
 *   embed code is an iframe, which WordPress removes when a member saves it.
 *   An embed handler turns a Beatport chart's, release's or track's address
 *   into its player, in WordPress's own Embed block ("Beatport" in the
 *   inserter) or alone on its line. Nothing is asked of Beatport by our
 *   server.
 *
 * It names no other Mody plugin.
 *
 * @package Mody\Embeds
 */

namespace Mody\Embeds;

defined( 'ABSPATH' ) || exit;

/*
 * Classes load on first use: Mody\Embeds\Mixcloud is src/Mixcloud.php.
 */
spl_autoload_register(
	static function ( string $class_name ): void {
		if ( str_starts_with( $class_name, __NAMESPACE__ . '\\' ) ) {
			$file = __DIR__ . '/src/' . str_replace( '\\', '/', substr( $class_name, strlen( __NAMESPACE__ ) + 1 ) ) . '.php';
			if ( is_readable( $file ) ) {
				require $file;
			}
		}
	}
);

// Mody's words in the site's or the user's language: languages/ (TextDomain).
TextDomain::register( __DIR__ );

MixcloudChannel::register();
Beatport::register();
