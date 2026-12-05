<?php
/**
 * Beatport's player, through WordPress's own Embed block (tickets/mody-embeds.md,
 * part 2, 2026-12-05).
 *
 * Beatport has no oEmbed, and its embed code is an `<iframe>`, which
 * WordPress removes when anyone but a super admin saves it (members have no
 * `unfiltered_html` on a multisite). So Mody writes the iframe itself:
 *
 * - **An embed handler** (`wp_embed_register_handler()`) turns a Beatport
 *   address, alone on its line or in an Embed block, into Beatport's player:
 *   a chart's, a release's or a track's page
 *   (`https://www.beatport.com/chart/<name>/<id>`, with or without a language
 *   prefix such as `/es/`), or the player's own address
 *   (`https://embed.beatport.com/?id=<id>&type=chart`).
 * - **The editor's preview:** WordPress's oEmbed proxy would first fetch the
 *   page from our server, looking for oEmbed (Beatport has none), and only
 *   then use the handler; for a Beatport address the proxy answers with the
 *   handler's player at once (`rest_dispatch_request`, after the route's own
 *   permission check).
 * - **A variation of the Embed block**, "Beatport" (`assets/beatport-variation.js`),
 *   so members find it in the inserter.
 * - Only a number and one of three types reach the iframe. Nothing is asked
 *   of Beatport by our server: the visitor's browser loads the player, like
 *   any embed.
 *
 * @package Mody\Embeds
 */

namespace Mody\Embeds;

defined( 'ABSPATH' ) || exit;

/**
 * Beatport's player.
 */
final class Beatport {

	public const HANDLER = 'mody_beatport';

	public const EDITOR = 'mody-beatport-variation';

	/** The player's address; `id` and `type` follow. */
	public const PLAYER = 'https://embed.beatport.com/';

	/** What Beatport's player shows, and its height: a track is the player alone, a chart or a release lists its tracks. */
	public const HEIGHTS = array(
		'track'   => 162,
		'release' => 362,
		'chart'   => 362,
	);

	/** A chart's, a release's or a track's page, with or without a language prefix. */
	public const PAGE_PATTERN = '#^https?://(?:www\.)?beatport\.com/(?:[a-z]{2}(?:-[a-z]{2})?/)?(track|release|chart)/[^/?\#\s]+/(\d{1,12})/?(?:[?\#]\S*)?$#i';

	/** The player's own address. */
	public const PLAYER_PATTERN = '#^https?://embed\.beatport\.com/?\?(\S+)$#i';

	/**
	 * Hooked on load.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'register_handlers' ) );
		add_action( 'enqueue_block_editor_assets', array( self::class, 'enqueue_variation' ) );
		add_filter( 'rest_dispatch_request', array( self::class, 'proxy' ), 10, 3 );
	}

	/**
	 * Whether an address is a Beatport page's or its player's.
	 *
	 * @param string $url An address.
	 */
	public static function matches( string $url ): bool {
		return (bool) preg_match( self::PAGE_PATTERN, $url ) || (bool) preg_match( self::PLAYER_PATTERN, $url );
	}

	/**
	 * `rest_dispatch_request`: the oEmbed proxy's answer for a Beatport
	 * address, without fetching it (the route's permission check has run).
	 *
	 * @param mixed           $result  Null, or another filter's answer.
	 * @param WP_REST_Request $request The request.
	 * @param string          $route   The route.
	 * @return mixed
	 */
	public static function proxy( $result, $request, $route ) {
		if ( null !== $result || '/oembed/1.0/proxy' !== $route || ! $request instanceof \WP_REST_Request ) {
			return $result;
		}
		$url = (string) $request->get_param( 'url' );
		if ( ! self::matches( $url ) ) {
			return $result;
		}
		$html = $GLOBALS['wp_embed']->get_embed_handler_html( array(), $url );
		if ( ! is_string( $html ) || ! str_contains( $html, '<iframe' ) ) {
			return $result;
		}
		return array(
			'version'       => '1.0',
			'type'          => 'rich',
			'provider_name' => 'Beatport',
			'provider_url'  => 'https://www.beatport.com/',
			'html'          => $html,
			'scripts'       => array(),
		);
	}

	/**
	 * `init`: the two kinds of address.
	 */
	public static function register_handlers(): void {
		wp_embed_register_handler( self::HANDLER, self::PAGE_PATTERN, array( self::class, 'embed_page' ) );
		wp_embed_register_handler( self::HANDLER . '_player', self::PLAYER_PATTERN, array( self::class, 'embed_player' ) );
	}

	/**
	 * `enqueue_block_editor_assets`: the Embed block's Beatport variation.
	 */
	public static function enqueue_variation(): void {
		$root = dirname( __DIR__ );
		$file = $root . '/assets/beatport-variation.js';
		wp_enqueue_script(
			self::EDITOR,
			plugins_url( 'assets/beatport-variation.js', $root . '/mody-embeds.php' ),
			array( 'wp-blocks', 'wp-dom-ready', 'wp-i18n', 'wp-primitives', 'wp-element' ),
			file_exists( $file ) ? (string) filemtime( $file ) : '1',
			true
		);
		TextDomain::script( self::EDITOR );
	}

	/**
	 * A page's address: its type and number.
	 *
	 * @param array<int, string> $matches PAGE_PATTERN's matches.
	 * @param array<mixed>       $attr    The embed's attributes.
	 * @param string             $url     The address.
	 * @param array<mixed>       $rawattr The attributes as given.
	 */
	public static function embed_page( $matches, $attr, $url, $rawattr ): string {
		return self::player( strtolower( (string) ( $matches[1] ?? '' ) ), (string) ( $matches[2] ?? '' ), (string) $url );
	}

	/**
	 * The player's own address: `id` and `type` from its query, in any order.
	 *
	 * @param array<int, string> $matches PLAYER_PATTERN's matches.
	 * @param array<mixed>       $attr    The embed's attributes.
	 * @param string             $url     The address.
	 * @param array<mixed>       $rawattr The attributes as given.
	 */
	public static function embed_player( $matches, $attr, $url, $rawattr ): string {
		parse_str( html_entity_decode( (string) ( $matches[1] ?? '' ), ENT_QUOTES ), $query );
		return self::player( strtolower( (string) ( $query['type'] ?? '' ) ), (string) ( $query['id'] ?? '' ), (string) $url );
	}

	/**
	 * Beatport's player, or the address as a link when it is not one.
	 *
	 * @param string $type One of HEIGHTS' keys.
	 * @param string $id   Beatport's number for it.
	 * @param string $url  The address pasted.
	 */
	public static function player( string $type, string $id, string $url ): string {
		if ( ! isset( self::HEIGHTS[ $type ] ) || ! preg_match( '/^\d{1,12}$/', $id ) ) {
			return sprintf( '<a href="%1$s">%2$s</a>', esc_url( $url ), esc_html( $url ) );
		}
		$titles = array(
			'track'   => __( 'Beatport player: a track', 'mody_cloud' ),
			'release' => __( 'Beatport player: a release', 'mody_cloud' ),
			'chart'   => __( 'Beatport player: a chart', 'mody_cloud' ),
		);
		return sprintf(
			'<iframe class="mody-beatport mody-beatport--%1$s" src="%2$s" title="%3$s" width="100%%" height="%4$d" style="border:0;width:100%%" scrolling="no" loading="lazy" referrerpolicy="strict-origin-when-cross-origin"></iframe>',
			esc_attr( $type ),
			esc_url( add_query_arg( array( 'id' => $id, 'type' => $type ), self::PLAYER ) ),
			esc_attr( $titles[ $type ] ),
			self::HEIGHTS[ $type ]
		);
	}
}
