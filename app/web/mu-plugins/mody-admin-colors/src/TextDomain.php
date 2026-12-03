<?php
/**
 * This plugin's words in the site's or the user's language
 * (tickets/spanish-by-default.md, parts 5 and 6).
 *
 * Every Mody plugin shares the `mody_cloud` text domain and carries its own
 * translations in `languages/`, so each still runs alone; every plugin has
 * an identical copy of this class in its own namespace
 * (scripts/mody-translations-test.php checks that the copies match).
 *
 * - **PHP:** `languages/mody_cloud-<locale>.l10n.php`, loaded on `init` for
 *   the request's language (the user's in wp-admin, the site's elsewhere)
 *   and again on `change_locale`, so `switch_to_locale()` (an email in a
 *   member's language, the signup chat) gets this plugin's words too.
 *   WordPress keeps every file loaded for a domain, so the plugins' files
 *   add up.
 * - **JavaScript:** `languages/mody_cloud-<locale>-<handle>.json`, for a
 *   script that reads its words with `wp.i18n` (`script()`).
 * - The files come from `languages/mody_cloud-<locale>.po`, the source,
 *   through `scripts/i18n.sh`. A language without a file stays English.
 *
 * @package Mody
 */

namespace Mody\AdminColors;

defined( 'ABSPATH' ) || exit;

/**
 * Loads this plugin's translations.
 */
final class TextDomain {

	/** The text domain every Mody plugin shares. */
	public const DOMAIN = 'mody_cloud';

	/** This plugin's languages/ folder. */
	private static string $dir = '';

	/**
	 * Called once from the plugin's main file.
	 *
	 * @param string $plugin_dir The plugin's folder.
	 */
	public static function register( string $plugin_dir ): void {
		self::$dir = $plugin_dir . '/languages';
		add_action( 'init', array( self::class, 'load' ), 0 );
		add_action( 'change_locale', array( self::class, 'load' ) );
	}

	/**
	 * `init` and `change_locale`: this plugin's file for a language.
	 *
	 * @param mixed $locale The new locale (`change_locale`), or nothing (`init`): the request's.
	 */
	public static function load( $locale = '' ): void {
		$locale = is_string( $locale ) && '' !== $locale ? $locale : determine_locale();
		if ( '' === self::$dir || ! is_readable( self::$dir . '/' . self::DOMAIN . '-' . $locale . '.l10n.php' ) ) {
			return;
		}
		// WordPress reads the .l10n.php file next to the .mo path it is given.
		load_textdomain( self::DOMAIN, self::$dir . '/' . self::DOMAIN . '-' . $locale . '.mo', $locale );
	}

	/**
	 * A script's words: `languages/mody_cloud-<locale>-<handle>.json`.
	 *
	 * @param string $handle A registered script that uses `wp.i18n` with the `mody_cloud` domain.
	 */
	public static function script( string $handle ): void {
		wp_set_script_translations( $handle, self::DOMAIN, self::$dir );
	}
}
