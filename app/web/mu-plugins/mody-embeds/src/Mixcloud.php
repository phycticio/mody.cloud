<?php
/**
 * Mixcloud: a channel's name from what a member pastes, and its newest shows
 * from Mixcloud's public API (tickets/mody-embeds.md).
 *
 * - **The channel:** a Mixcloud address (`https://www.mixcloud.com/<name>/`,
 *   with or without `www.` or `m.`, or a show's address, whose first part is
 *   its channel) or the bare name. Only letters, digits, `_` and `-`.
 * - **The shows:** `api.mixcloud.com/<name>/cloudcasts/`, no key, the newest
 *   first. The request carries the channel's name and nothing about the
 *   visitor. One answer per channel is kept for an hour in a site transient,
 *   so every site shares it; a failure is kept for five minutes, so a slow
 *   or unreachable Mixcloud does not slow every page.
 * - Only what the block shows is kept: each show's key, name, address,
 *   date, channel's display name and picture, each checked.
 *
 * @package Mody\Embeds
 */

namespace Mody\Embeds;

defined( 'ABSPATH' ) || exit;

/**
 * Mixcloud's channels and their shows.
 */
final class Mixcloud {

	/** The public API. */
	public const API = 'https://api.mixcloud.com/';

	/** The site, for the channel's and the shows' addresses. */
	public const SITE = 'https://www.mixcloud.com/';

	/** Mixcloud's player (the one its oEmbed gives); the show's address follows `feed=`. */
	public const PLAYER = 'https://www.mixcloud.com/widget/iframe/';

	/** Shows asked for and kept per channel: the most the block lists. */
	public const MAX_SHOWS = 10;

	/** How long an answer is kept. */
	public const CACHE_TTL = HOUR_IN_SECONDS;

	/** How long a failure is kept. */
	public const FAILURE_TTL = 5 * MINUTE_IN_SECONDS;

	/** Mixcloud's own pages, never a channel. */
	private const NOT_CHANNELS = array( 'discover', 'search', 'upload', 'live', 'select', 'settings', 'categories', 'tag', 'about', 'developers', 'pro', 'dashboard', 'notifications', 'messages', 'widget', 'favicon.ico' );

	/**
	 * The channel's name in what a member pasted, or '' when there is none.
	 *
	 * @param string $input A Mixcloud address or a channel's name.
	 */
	public static function channel( string $input ): string {
		$input = trim( $input );
		if ( '' === $input ) {
			return '';
		}
		if ( preg_match( '/^@?([A-Za-z0-9_-]{1,64})$/', $input, $bare ) ) {
			$name = $bare[1];
		} else {
			$url   = preg_match( '#^[a-z][a-z0-9+.-]*://#i', $input ) ? $input : 'https://' . $input;
			$parts = wp_parse_url( $url );
			$host  = strtolower( (string) ( $parts['host'] ?? '' ) );
			if ( ! in_array( $host, array( 'mixcloud.com', 'www.mixcloud.com', 'm.mixcloud.com' ), true ) ) {
				return '';
			}
			$path = explode( '/', trim( (string) ( $parts['path'] ?? '' ), '/' ) );
			$name = rawurldecode( $path[0] );
			if ( ! preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $name ) ) {
				return '';
			}
		}
		return in_array( strtolower( $name ), self::NOT_CHANNELS, true ) ? '' : $name;
	}

	/**
	 * The channel's address on Mixcloud.
	 *
	 * @param string $channel A name from channel().
	 */
	public static function channel_url( string $channel ): string {
		return self::SITE . rawurlencode( $channel ) . '/';
	}

	/**
	 * The player's address for a show.
	 *
	 * @param string $url   A show's address on Mixcloud.
	 * @param bool   $light The light player rather than the dark one.
	 */
	public static function player_url( string $url, bool $light ): string {
		return self::player_base( $light ) . rawurlencode( $url );
	}

	/**
	 * The player's address up to the show's address, which the page's script adds.
	 *
	 * @param bool $light The light player rather than the dark one.
	 */
	public static function player_base( bool $light ): string {
		return self::PLAYER . '?hide_cover=1' . ( $light ? '&light=1' : '' ) . '&feed=';
	}

	/**
	 * The channel's newest shows, at most MAX_SHOWS, or null when Mixcloud
	 * could not be read (an unknown channel gives an empty list).
	 *
	 * @param string $channel A name from channel().
	 * @return array<int, array{key: string, name: string, url: string, time: int, author: string, picture: string}>|null
	 */
	public static function shows( string $channel ): ?array {
		if ( '' === $channel ) {
			return array();
		}
		$cache_key = 'mody_embeds_mixcloud_' . md5( strtolower( $channel ) );
		$cached    = get_site_transient( $cache_key );
		if ( is_array( $cached ) && array_key_exists( 'shows', $cached ) ) {
			return $cached['shows'];
		}

		$response = wp_safe_remote_get(
			self::API . rawurlencode( $channel ) . '/cloudcasts/?limit=' . self::MAX_SHOWS,
			array(
				'timeout'     => 5,
				'redirection' => 2,
				'headers'     => array( 'Accept' => 'application/json' ),
			)
		);
		$code  = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		$shows = null;
		if ( 200 === $code ) {
			$body  = json_decode( (string) wp_remote_retrieve_body( $response ), true );
			$shows = is_array( $body ) && is_array( $body['data'] ?? null ) ? self::clean( $body['data'] ) : null;
		} elseif ( 404 === $code ) {
			$shows = array(); // No such channel.
		}
		set_site_transient( $cache_key, array( 'shows' => $shows ), null === $shows ? self::FAILURE_TTL : self::CACHE_TTL );
		return $shows;
	}

	/**
	 * The shows the API gave, each checked, the newest first.
	 *
	 * @param array<mixed> $data The API's `data`.
	 * @return array<int, array{key: string, name: string, url: string, time: int, author: string, picture: string}>
	 */
	private static function clean( array $data ): array {
		$shows = array();
		foreach ( $data as $show ) {
			if ( ! is_array( $show ) ) {
				continue;
			}
			$key = (string) ( $show['key'] ?? '' );
			if ( ! preg_match( '#^/[A-Za-z0-9_-]+/[^/?\#\s]+/$#', $key ) ) {
				continue;
			}
			$picture = (string) ( $show['pictures']['medium'] ?? '' );
			$host    = (string) wp_parse_url( $picture, PHP_URL_HOST );
			$shows[] = array(
				'key'     => $key,
				'name'    => sanitize_text_field( (string) ( $show['name'] ?? '' ) ),
				'url'     => rtrim( self::SITE, '/' ) . $key,
				'time'    => (int) strtotime( (string) ( $show['created_time'] ?? '' ) ),
				'author'  => sanitize_text_field( (string) ( $show['user']['name'] ?? '' ) ),
				'picture' => str_starts_with( $picture, 'https://' ) && str_ends_with( $host, '.mixcloud.com' ) ? $picture : '',
			);
			if ( count( $shows ) >= self::MAX_SHOWS ) {
				break;
			}
		}
		return $shows;
	}
}
