<?php
/**
 * Plugin Name: Mody Embeds
 * Description: Embeds WordPress does not cover well: a Mixcloud channel's latest show and its recent shows, Beatport's player. Always active.
 * Author:      Mody Cloud
 * License:     GPL-2.0-or-later
 *
 * WordPress loads only the PHP files at the top level of mu-plugins/, so this
 * file loads the plugin from its directory.
 *
 * @package Mody\Embeds
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/mody-embeds/mody-embeds.php';
