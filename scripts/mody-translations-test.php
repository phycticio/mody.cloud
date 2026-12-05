<?php
/**
 * Tests Mody's own screens in Spanish and Catalan (tickets/spanish-by-default.md,
 * parts 5 and 6): every Mody plugin's languages/ folder and its TextDomain.
 *
 * Run from the repository root, after ./scripts/i18n.sh:
 *
 *   docker exec -i -u www-data mody_cloud_app \
 *     wp --path=/var/www/html/wp --url=https://mody.local eval-file - < scripts/mody-translations-test.php
 *
 * 1. The loader: every Mody plugin carries the same TextDomain class in its
 *    own namespace and registers it from its main file.
 * 2. The files: the POT, and for Spanish and Catalan the .po and the
 *    .l10n.php (a plain array), with the POT's texts.
 * 3. Translated: every text in both languages, but what the model reads
 *    (rule 8: the abilities' labels, descriptions and input descriptions)
 *    and the plugin headers' name and author, which stay English.
 * 4. Placeholders and tags: each translation keeps the original's %s, %d,
 *    %1$s… and HTML tags.
 * 5. Loaded: WordPress gives each plugin's words in the language switched
 *    to, and English again afterwards.
 * 6. Scripts: the JSON files of the scripts that read their words with
 *    wp.i18n.
 */

$failures = 0;
$check    = static function ( string $label, bool $ok, string $detail = '' ) use ( &$failures ): void {
	$failures += $ok ? 0 : 1;
	printf( "%-4s %-74s %s\n", $ok ? 'ok' : 'FAIL', $label, $ok ? '' : $detail );
};
$section = static function ( string $title ): void {
	echo "\n$title\n";
};

const LOCALES = array( 'es_ES', 'ca' );

/** Texts a translation may leave English on purpose, beyond the abilities' (keep it short). */
const ENGLISH_ON_PURPOSE = array();

/** Scripts with their own JSON: plugin => handles. */
const SCRIPTS = array(
	'mody-seo'       => array( 'mody-seo-panel' ),
	'mody-embeds'    => array( 'mody-mixcloud-channel-editor', 'mody-beatport-variation' ),
	'mody-languages' => array( 'mody-language-switcher-editor', 'mody-admin-language' ),
	'mody-members'   => array( 'mody-register-block' ),
	'mody-dashboard' => array( 'mody-analytics-board' ),
);

$root    = WPMU_PLUGIN_DIR;
$plugins = array();
foreach ( glob( $root . '/mody-*', GLOB_ONLYDIR ) as $dir ) {
	if ( 'mody-mail' !== basename( $dir ) ) {
		$plugins[ basename( $dir ) ] = $dir;
	}
}

// 1. The loader.
$section( '1. The loader' );
$copies = array();
$unregistered = array();
foreach ( $plugins as $name => $dir ) {
	$file = "$dir/src/TextDomain.php";
	$copies[ $name ] = is_readable( $file ) ? preg_replace( '/^namespace [^;]+;/m', 'namespace X;', (string) file_get_contents( $file ) ) : '';
	if ( ! str_contains( (string) file_get_contents( "$dir/$name.php" ), 'TextDomain::register( __DIR__ );' ) ) {
		$unregistered[] = $name;
	}
}
$check( 'Every Mody plugin has src/TextDomain.php (' . count( $plugins ) . ')', ! in_array( '', $copies, true ), implode( ', ', array_keys( $copies, '', true ) ) );
$check( 'The copies are identical but for the namespace', 1 === count( array_unique( $copies ) ), implode( ', ', array_keys( $copies ) ) );
$check( 'Every main file registers it', array() === $unregistered, implode( ', ', $unregistered ) );

// What the model reads stays English: every mody/* ability's words, and their category's.
$model = array();
$collect = static function ( $schema ) use ( &$collect, &$model ): void {
	if ( ! is_array( $schema ) ) {
		return;
	}
	foreach ( $schema as $key => $value ) {
		if ( in_array( $key, array( 'description', 'title' ), true ) && is_string( $value ) ) {
			$model[ $value ] = true;
		} elseif ( is_array( $value ) ) {
			$collect( $value );
		}
	}
};
if ( function_exists( 'wp_get_abilities' ) ) {
	foreach ( wp_get_abilities() as $ability ) {
		if ( ! str_starts_with( $ability->get_name(), 'mody/' ) ) {
			continue;
		}
		$model[ $ability->get_label() ]       = true;
		$model[ $ability->get_description() ] = true;
		$collect( $ability->get_input_schema() );
		$collect( $ability->get_output_schema() );
	}
	$category = function_exists( 'wp_get_ability_category' ) ? wp_get_ability_category( 'mody' ) : null;
	if ( $category ) {
		$model[ $category->get_label() ]       = true;
		$model[ $category->get_description() ] = true;
	}
}
$check( 'The abilities\' words were found (the model reads them)', count( $model ) > 20, (string) count( $model ) );
// An original with placeholders is the model's when a text the model reads is it, filled in (sprintf).
$is_model = static function ( string $original ) use ( $model ): bool {
	if ( isset( $model[ $original ] ) ) {
		return true;
	}
	// Only an original with enough words of its own: "%1$s of %2$s" would match almost anything.
	if ( ! str_contains( $original, '%' ) || strlen( (string) preg_replace( '/%(?:\d+\$)?[sdfuF]/', '', $original ) ) < 25 ) {
		return false;
	}
	$pattern = '/^' . preg_replace( '/%(?:\d+\\\\\$)?[sdfuF]/', '.*', preg_quote( $original, '/' ) ) . '$/s';
	foreach ( array_keys( $model ) as $text ) {
		if ( preg_match( $pattern, (string) $text ) ) {
			return true;
		}
	}
	return false;
};

// 2 to 4, per plugin.
$placeholders = static function ( string $text ): array {
	preg_match_all( '/%(?:\d+\$)?[sdfuF%]|<\/?[a-zA-Z][a-zA-Z0-9]*/', $text, $found );
	$list = $found[0];
	sort( $list );
	return $list;
};
$section( '2 to 4. Files, translations, placeholders' );
$samples = array();
foreach ( $plugins as $name => $dir ) {
	$lang = "$dir/languages";
	if ( ! is_readable( "$lang/mody_cloud.pot" ) ) {
		$check( "$name: languages/mody_cloud.pot", false, 'missing: run ./scripts/i18n.sh' );
		continue;
	}
	$pot      = Gettext\Translations::fromPoFile( "$lang/mody_cloud.pot" );
	$problems = array();
	foreach ( LOCALES as $locale ) {
		$php = "$lang/mody_cloud-$locale.l10n.php";
		if ( ! is_readable( "$lang/mody_cloud-$locale.po" ) || ! is_readable( $php ) ) {
			$problems[] = "$locale: no .po or .l10n.php";
			continue;
		}
		if ( ! preg_match( '/^<\?php\s+return\s+\[/', (string) file_get_contents( $php ) ) ) {
			$problems[] = "$locale: the .l10n.php is not a plain array";
			continue;
		}
		$messages = ( include $php )['messages'] ?? array();
		foreach ( $pot as $entry ) {
			$original = $entry->getOriginal();
			$key      = ( '' !== (string) $entry->getContext() ? $entry->getContext() . "\4" : '' ) . $original;
			$value    = $messages[ $key ] ?? ( $messages[ $key . "\0" . $entry->getPlural() ] ?? '' );
			$value    = is_array( $value ) ? implode( "\0", $value ) : (string) $value;
			$comments = implode( ' ', $entry->getExtractedComments() );
			$header   = str_contains( $comments, 'Plugin Name of the plugin' ) || str_contains( $comments, 'Author of the plugin' ) || str_contains( $comments, 'URI of the plugin' );
			if ( $is_model( $original ) ) {
				if ( '' !== $value ) {
					$problems[] = "$locale: the model reads this, keep it English: " . substr( $original, 0, 60 );
				}
				continue;
			}
			if ( '' === $value ) {
				if ( ! $header && ! in_array( $original, ENGLISH_ON_PURPOSE, true ) ) {
					$problems[] = "$locale: not translated: " . substr( $original, 0, 60 );
				}
				continue;
			}
			$forms = explode( "\0", $value );
			if ( $placeholders( $original ) !== $placeholders( $forms[0] ) || ( '' !== (string) $entry->getPlural() && $placeholders( (string) $entry->getPlural() ) !== $placeholders( end( $forms ) ) ) ) {
				$problems[] = "$locale: placeholders or tags differ: " . substr( $original, 0, 60 );
			}
			if ( ! $header && '' === (string) $entry->getContext() && '' === (string) $entry->getPlural() && ! isset( $samples[ $name ][ $locale ] ) && $forms[0] !== $original && strlen( $original ) > 12 ) {
				$samples[ $name ][ $locale ] = array( $original, $forms[0] );
			}
		}
	}
	$check( sprintf( '%s (%d texts)', $name, count( $pot ) ), array() === $problems, count( $problems ) . ': ' . implode( ' | ', array_slice( $problems, 0, 4 ) ) );
}

// 5. Loaded, and switched.
$section( '5. Loaded' );
$wrong = array();
foreach ( $samples as $name => $by_locale ) {
	foreach ( $by_locale as $locale => [ $original, $translation ] ) {
		switch_to_locale( $locale );
		// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
		$got = __( $original, 'mody_cloud' );
		restore_previous_locale();
		if ( $got !== $translation ) {
			$wrong[] = "$name $locale";
		}
	}
}
$check( sprintf( 'Each plugin\'s words in the language switched to (%d checks)', count( $samples ) * 2 ), array() === $wrong && count( $samples ) > 10, implode( ', ', $wrong ) );
switch_to_locale( 'en_US' );
$first = reset( $samples );
// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
$check( 'English again in English', ! $first || __( $first['es_ES'][0], 'mody_cloud' ) === $first['es_ES'][0] );
restore_previous_locale();
$check( 'A text the model reads stays English in Spanish', ( static function () use ( $model ): bool {
	switch_to_locale( 'es_ES' );
	$same = true;
	foreach ( array_slice( array_keys( $model ), 0, 40 ) as $text ) {
		// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
		$same = $same && __( $text, 'mody_cloud' ) === $text;
	}
	restore_previous_locale();
	return $same;
} )() );

// 6. Scripts.
$section( '6. Scripts' );
foreach ( SCRIPTS as $name => $handles ) {
	foreach ( $handles as $handle ) {
		foreach ( LOCALES as $locale ) {
			$file = "$root/$name/languages/mody_cloud-$locale-$handle.json";
			$data = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null;
			$messages = (array) ( $data['locale_data']['messages'] ?? array() );
			unset( $messages[''] );
			$filled = array_filter( $messages, static fn( $forms ) => '' !== (string) ( $forms[0] ?? '' ) );
			$check( "$handle ($locale)", $data && $locale === ( $data['locale_data']['messages']['']['lang'] ?? '' ) && count( $filled ) > 0 && count( $filled ) === count( $messages ), $data ? count( $filled ) . ' of ' . count( $messages ) . ' translated' : 'no file' );
		}
	}
}

echo $failures ? "\n$failures check(s) failed.\n" : "\nAll checks passed.\n";
if ( $failures ) {
	exit( 1 );
}
