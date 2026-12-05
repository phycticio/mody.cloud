<?php
/**
 * The Mixcloud channel block, `mody/mixcloud-channel` (tickets/mody-embeds.md).
 *
 * Rendered on the server, so a new show appears by itself:
 * - **the player:** Mixcloud's own, with the channel's newest show (dark,
 *   or light);
 * - **the list:** the newest shows (0 to 10, 5 by default), with their dates;
 *   the one playing is marked. A click plays a show in the same player
 *   (`view.js`); without JavaScript the link opens it on Mixcloud;
 * - **without shows** (Mixcloud unreachable, or a channel with none): a link
 *   to the channel;
 * - **without a channel** (nothing pasted, or not a Mixcloud address):
 *   nothing; the editor says why.
 *
 * @package Mody\Embeds
 */

namespace Mody\Embeds;

defined( 'ABSPATH' ) || exit;

/**
 * The block.
 */
final class MixcloudChannel {

	public const NAME = 'mody/mixcloud-channel';

	public const EDITOR = 'mody-mixcloud-channel-editor';

	/**
	 * Hooked on load.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'register_block' ) );
	}

	/**
	 * `init`: the editor script, then the block from its block.json.
	 */
	public static function register_block(): void {
		$root = dirname( __DIR__ );
		$file = $root . '/assets/mixcloud-channel-block.js';
		wp_register_script(
			self::EDITOR,
			plugins_url( 'assets/mixcloud-channel-block.js', $root . '/mody-embeds.php' ),
			array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n', 'wp-server-side-render' ),
			file_exists( $file ) ? (string) filemtime( $file ) : '1',
			true
		);
		TextDomain::script( self::EDITOR );
		// The style's and the view script's version is their newest file's time, so proxies never keep an old copy (core uses WordPress's version).
		$dir     = $root . '/blocks/mixcloud-channel';
		$version = static function ( array $metadata ) use ( $dir ): array {
			if ( self::NAME === ( $metadata['name'] ?? '' ) ) {
				$metadata['version'] = (string) max( (int) filemtime( $dir . '/style.css' ), (int) filemtime( $dir . '/view.js' ) );
			}
			return $metadata;
		};
		add_filter( 'block_type_metadata', $version );
		register_block_type( $dir, array( 'render_callback' => array( self::class, 'render' ) ) );
		remove_filter( 'block_type_metadata', $version );
	}

	/**
	 * The block's markup.
	 *
	 * @param array<string, mixed> $attributes The block's attributes.
	 */
	public static function render( $attributes ): string {
		$attributes = is_array( $attributes ) ? $attributes : array();
		$channel    = Mixcloud::channel( (string) ( $attributes['url'] ?? '' ) );
		if ( '' === $channel ) {
			return '';
		}
		$count = max( 0, min( Mixcloud::MAX_SHOWS, (int) ( $attributes['count'] ?? 5 ) ) );
		$light = ! empty( $attributes['light'] );
		$shows = Mixcloud::shows( $channel ) ?? array();
		$title = '' !== ( $shows[0]['author'] ?? '' ) ? $shows[0]['author'] : $channel;
		$link  = sprintf(
			'<p class="wp-block-mody-mixcloud-channel__channel"><a href="%1$s">%2$s</a></p>',
			esc_url( Mixcloud::channel_url( $channel ) ),
			/* translators: %s: a Mixcloud channel's name. */
			esc_html( sprintf( __( 'Listen to %s on Mixcloud', 'mody_cloud' ), $title ) )
		);
		$wrapper = get_block_wrapper_attributes(
			array(
				'class'       => $light ? 'is-light' : 'is-dark',
				'data-player' => Mixcloud::player_base( $light ),
			)
		);
		if ( array() === $shows ) {
			return '<div ' . $wrapper . '>' . $link . '</div>';
		}

		$latest = $shows[0];
		$html   = sprintf(
			'<iframe class="wp-block-mody-mixcloud-channel__player" src="%1$s" title="%2$s" width="100%%" height="120" loading="lazy" allow="autoplay; encrypted-media; fullscreen" referrerpolicy="strict-origin-when-cross-origin"></iframe>',
			esc_url( Mixcloud::player_url( $latest['url'], $light ) ),
			/* translators: %s: the show's name. */
			esc_attr( sprintf( __( 'Mixcloud player: %s', 'mody_cloud' ), $latest['name'] ) )
		);

		if ( $count > 0 ) {
			$items = '';
			foreach ( array_slice( $shows, 0, $count ) as $index => $show ) {
				$items .= sprintf(
					'<li><a href="%1$s" data-feed="%2$s"%3$s>%4$s<span class="wp-block-mody-mixcloud-channel__name">%5$s</span>%6$s</a></li>',
					esc_url( $show['url'] ),
					esc_attr( $show['url'] ),
					0 === $index ? ' aria-current="true"' : '',
					'' !== $show['picture'] ? '<img src="' . esc_url( $show['picture'] ) . '" alt="" width="48" height="48" loading="lazy" decoding="async">' : '<span class="wp-block-mody-mixcloud-channel__no-picture" aria-hidden="true"></span>',
					esc_html( $show['name'] ),
					$show['time'] > 0 ? '<time datetime="' . esc_attr( gmdate( 'c', $show['time'] ) ) . '">' . esc_html( wp_date( (string) get_option( 'date_format' ), $show['time'] ) ) . '</time>' : ''
				);
			}
			$html .= sprintf(
				'<ul class="wp-block-mody-mixcloud-channel__shows" aria-label="%1$s">%2$s</ul>',
				/* translators: %s: a Mixcloud channel's name. */
				esc_attr( sprintf( __( 'Recent shows of %s', 'mody_cloud' ), $title ) ),
				$items
			);
			$html .= $link;
		}

		return '<div ' . $wrapper . '>' . $html . '</div>';
	}
}
