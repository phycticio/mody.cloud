<?php
/**
 * How a page looks when its link is shared: Open Graph and `twitter:card`
 * in the head (tickets/seo.md, "How it works", built 2026-12-05).
 *
 * @package Mody\Seo
 */

namespace Mody\Seo;

defined( 'ABSPATH' ) || exit;

/**
 * On a page or post, the posts page, and the front page:
 *
 * - **Text:**
 *   - `og:title`: the SEO title, else the page's title; on the front page,
 *     the site's title.
 *   - `og:description`: the description search results get (Head).
 *   - `og:url`: the canonical address.
 *   - `og:type`: `article` for a post, `website` otherwise, with a post's
 *     dates.
 *   - `og:site_name`.
 * - **Language:** `og:locale`, the page's language (Mody Languages, when
 *   present), and `og:locale:alternate` for its published translations.
 * - **The image:** the featured image, else the site logo, else the site
 *   icon. Its size, type and alt text come from the media library, with no
 *   request.
 * - **`twitter:card`:** `summary_large_image` with a featured image,
 *   `summary` otherwise. X reads the rest from Open Graph.
 * - **A password-protected page** shares no description and no image.
 * - **Archives** (category, tag, author) print nothing, as for the
 *   description.
 *
 * Only what the media library and the page already hold is printed. Nothing
 * is stored, and nothing is fetched.
 */
final class OpenGraph {

	/** WordPress's locales without a region, and Open Graph's (language_TERRITORY). */
	private const LOCALES = array(
		'ca' => 'ca_ES',
		'en' => 'en_US',
		'es' => 'es_ES',
		'eu' => 'eu_ES',
		'gl' => 'gl_ES',
		'fr' => 'fr_FR',
		'de' => 'de_DE',
		'it' => 'it_IT',
		'pt' => 'pt_PT',
		'nl' => 'nl_NL',
	);

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'wp_head', array( self::class, 'print_tags' ), 3 ); // After the description (1) and hreflang (2).
	}

	/**
	 * `wp_head`: the tags.
	 */
	public static function print_tags(): void {
		foreach ( self::tags() as [ $attribute, $key, $value ] ) {
			printf( '<meta %1$s="%2$s" content="%3$s" />' . "\n", esc_attr( $attribute ), esc_attr( $key ), esc_attr( $value ) );
		}
	}

	/**
	 * The tags for what is being shown, in order: [attribute, key, value].
	 * Empty where none apply.
	 *
	 * @return array<int, array{0: string, 1: string, 2: string}>
	 */
	public static function tags(): array {
		$post  = Head::page();
		$front = is_front_page();
		if ( ! $post && ! $front ) {
			return array();
		}
		$site      = self::plain( (string) get_bloginfo( 'name' ) );
		$protected = $post && post_password_required( $post );

		if ( $post ) {
			$seo         = Fields::seo_title( $post );
			$title       = '' !== $seo ? $seo : ( $front ? $site : self::plain( $post->post_title ) ); // Not get_the_title(): no "Protected:" before it.
			$description = Head::description();
			$url         = (string) ( wp_get_canonical_url( $post ) ?: get_permalink( $post ) );
			$type        = 'post' === $post->post_type ? 'article' : 'website';
			$locale      = self::language( $post );
		} else {
			// A front page that lists the latest posts: the site itself.
			$title       = $site;
			$description = self::plain( (string) get_bloginfo( 'description' ) );
			$url         = home_url( '/' );
			$type        = 'website';
			$locale      = get_locale();
		}

		$tags   = array();
		$tags[] = array( 'property', 'og:locale', self::og_locale( $locale ) );
		foreach ( self::alternates( $locale ) as $alternate ) {
			$tags[] = array( 'property', 'og:locale:alternate', $alternate );
		}
		$tags[] = array( 'property', 'og:type', $type );
		if ( '' !== $title ) {
			$tags[] = array( 'property', 'og:title', $title );
		}
		if ( '' !== $description && ! $protected ) {
			$tags[] = array( 'property', 'og:description', $description );
		}
		$tags[] = array( 'property', 'og:url', $url );
		if ( '' !== $site ) {
			$tags[] = array( 'property', 'og:site_name', $site );
		}
		if ( $post && 'article' === $type && 'publish' === $post->post_status ) {
			$tags[] = array( 'property', 'article:published_time', (string) get_post_time( 'c', true, $post ) );
			$tags[] = array( 'property', 'article:modified_time', (string) get_post_modified_time( 'c', true, $post ) );
		}

		$image = $protected ? null : self::image( $post );
		if ( $image ) {
			$tags[] = array( 'property', 'og:image', $image['url'] );
			if ( $image['width'] > 0 && $image['height'] > 0 ) {
				$tags[] = array( 'property', 'og:image:width', (string) $image['width'] );
				$tags[] = array( 'property', 'og:image:height', (string) $image['height'] );
			}
			if ( '' !== $image['type'] ) {
				$tags[] = array( 'property', 'og:image:type', $image['type'] );
			}
			if ( '' !== $image['alt'] ) {
				$tags[] = array( 'property', 'og:image:alt', $image['alt'] );
			}
		}
		$tags[] = array( 'name', 'twitter:card', $image && $image['featured'] ? 'summary_large_image' : 'summary' );
		return $tags;
	}

	/**
	 * The image a shared link shows: the featured image, else the site logo,
	 * else the site icon; null with none.
	 *
	 * @param \WP_Post|null $post The page, if one is shown.
	 * @return array{url: string, width: int, height: int, type: string, alt: string, featured: bool}|null
	 */
	public static function image( ?\WP_Post $post ): ?array {
		$candidates = array();
		if ( $post && has_post_thumbnail( $post ) ) {
			$candidates[] = array( (int) get_post_thumbnail_id( $post ), true );
		}
		$logo = (int) get_option( 'site_logo' );
		if ( ! $logo ) {
			$logo = (int) get_theme_mod( 'custom_logo' );
		}
		$candidates[] = array( $logo, false );
		$candidates[] = array( (int) get_option( 'site_icon' ), false );

		foreach ( $candidates as [ $id, $featured ] ) {
			if ( $id <= 0 || ! wp_attachment_is_image( $id ) ) {
				continue;
			}
			$source = wp_get_attachment_image_src( $id, 'full' );
			if ( ! $source || empty( $source[0] ) ) {
				continue;
			}
			return array(
				'url'      => (string) $source[0],
				'width'    => (int) ( $source[1] ?? 0 ),
				'height'   => (int) ( $source[2] ?? 0 ),
				'type'     => (string) get_post_mime_type( $id ),
				'alt'      => self::plain( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ),
				'featured' => $featured,
			);
		}
		return null;
	}

	/**
	 * Open Graph's form of a WordPress locale: `es_ES` stays, `ca` is `ca_ES`,
	 * `de_DE_formal` is `de_DE`.
	 *
	 * @param string $locale A WordPress locale.
	 */
	public static function og_locale( string $locale ): string {
		$parts = explode( '_', $locale );
		$lang  = strtolower( $parts[0] );
		if ( isset( $parts[1] ) && preg_match( '/^[A-Za-z]{2}$/', $parts[1] ) ) {
			return $lang . '_' . strtoupper( $parts[1] );
		}
		return self::LOCALES[ $lang ] ?? $lang . '_' . strtoupper( $lang );
	}

	/**
	 * A page's language: Mody Languages' (its own, or the site's default),
	 * else the site's.
	 *
	 * @param \WP_Post $post A page or post.
	 */
	private static function language( \WP_Post $post ): string {
		return class_exists( '\Mody\Languages\Translations' ) ? \Mody\Languages\Translations::language( $post ) : get_locale();
	}

	/**
	 * The other languages the page is published in (Mody Languages'
	 * hreflang), in Open Graph's form.
	 *
	 * @param string $locale The page's own language.
	 * @return string[]
	 */
	private static function alternates( string $locale ): array {
		if ( ! class_exists( '\Mody\Languages\Head' ) || ! method_exists( '\Mody\Languages\Head', 'alternates' ) ) {
			return array();
		}
		$others = array_diff( array_keys( \Mody\Languages\Head::alternates() ), array( $locale ) );
		return array_values( array_unique( array_map( array( self::class, 'og_locale' ), $others ) ) );
	}

	/**
	 * Text without tags or entities.
	 *
	 * @param string $text Text.
	 */
	private static function plain( string $text ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( html_entity_decode( $text, ENT_QUOTES, 'UTF-8' ) ) ) );
	}
}
