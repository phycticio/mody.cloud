<?php
/**
 * Tests Mody Embeds (tickets/mody-embeds.md): the Mixcloud channel block,
 * with Mixcloud's API faked (no request leaves the stack).
 *
 * Run from the repository root:
 *
 *   docker exec -i -u www-data mody_cloud_app \
 *     wp --path=/var/www/html/wp --url=https://mody.local eval-file - < scripts/embeds-test.php
 *
 * 1. The channel from what a member pastes, and what is refused.
 * 2. The API: the request, the shows kept and checked, the cache, failures.
 * 3. The block: registered, the player with the newest show, the list, the
 *    count, light or dark, the link without shows, nothing without a channel,
 *    everything escaped.
 */

use Mody\Embeds\Mixcloud;
use Mody\Embeds\MixcloudChannel;

switch_to_locale( 'en_US' );

$failures = 0;
$check    = static function ( string $label, bool $ok, string $detail = '' ) use ( &$failures ): void {
	$failures += $ok ? 0 : 1;
	printf( "%-4s %-74s %s\n", $ok ? 'ok' : 'FAIL', $label, $ok ? '' : $detail );
};
$section = static function ( string $title ): void {
	echo "\n$title\n";
};

if ( ! class_exists( Mixcloud::class ) ) {
	echo "FAIL Mody Embeds is not loaded.\n";
	exit( 1 );
}

// Mixcloud, faked: what each request gets, and the requests made.
$requests = array();
$answer   = array();
$fake     = static function ( $preempt, $args, $url ) use ( &$requests, &$answer ) {
	if ( ! str_starts_with( (string) $url, Mixcloud::API ) ) {
		return $preempt;
	}
	$requests[] = $url;
	if ( isset( $answer['error'] ) ) {
		return new WP_Error( 'http_request_failed', 'timed out' );
	}
	return array(
		'headers'  => array(),
		'body'     => (string) ( $answer['body'] ?? '' ),
		'response' => array( 'code' => (int) ( $answer['code'] ?? 200 ), 'message' => '' ),
		'cookies'  => array(),
		'filename' => null,
	);
};
add_filter( 'pre_http_request', $fake, 0, 3 );
$forget = static function ( string $channel ): void {
	delete_site_transient( 'mody_embeds_mixcloud_' . md5( strtolower( $channel ) ) );
};
$show = static function ( string $slug, string $name, string $time, string $picture = 'https://thumbnailer.mixcloud.com/unsafe/100x100/x.jpg' ): array {
	return array(
		'key'          => "/testchannel/$slug/",
		'url'          => "https://www.mixcloud.com/testchannel/$slug/",
		'name'         => $name,
		'created_time' => $time,
		'user'         => array( 'name' => 'Test <b>Channel</b>' ),
		'pictures'     => array( 'medium' => $picture ),
	);
};
$data = array(
	$show( 'newest-mix', 'Newest <script>alert(1)</script> mix', '2026-12-01T20:00:00Z' ),
	$show( 'second-mix', 'Second "mix"', '2026-11-20T20:00:00Z', 'http://evil.example/x.jpg' ),
	array( 'key' => '/testchannel/../../wp-admin/x?y', 'name' => 'Bad key' ),
	$show( 'third-mix', 'Third mix', '2026-11-10T20:00:00Z', 'https://evil.example/x.jpg' ),
	'not a show',
	$show( 'fourth-mix', 'Fourth mix', '2026-11-01T20:00:00Z' ),
	$show( 'fifth-mix', 'Fifth mix', '2026-10-20T20:00:00Z' ),
	$show( 'sixth-mix', 'Sixth mix', '2026-10-10T20:00:00Z' ),
);

// 1. The channel.
$section( '1. The channel' );
$cases = array(
	'https://www.mixcloud.com/testchannel/'        => 'testchannel',
	'https://mixcloud.com/testchannel'             => 'testchannel',
	'http://m.mixcloud.com/testchannel/uploads/'   => 'testchannel',
	'www.mixcloud.com/testchannel/newest-mix/'     => 'testchannel',
	'https://www.mixcloud.com/testchannel/?utm=1'  => 'testchannel',
	'  test_channel-2 '                            => 'test_channel-2',
	'@testchannel'                                 => 'testchannel',
	''                                             => '',
	'https://www.youtube.com/testchannel/'         => '',
	'https://mixcloud.com.evil.example/testchannel/' => '',
	'https://www.mixcloud.com/'                    => '',
	'https://www.mixcloud.com/discover/house/'     => '',
	'https://www.mixcloud.com/a%2Fb/'              => '',
	'javascript:alert(1)'                          => '',
	'two words'                                    => '',
);
$wrong = array();
foreach ( $cases as $input => $expected ) {
	if ( Mixcloud::channel( (string) $input ) !== $expected ) {
		$wrong[] = "'$input' gave '" . Mixcloud::channel( (string) $input ) . "'";
	}
}
$check( sprintf( 'Addresses and names give the channel, or nothing (%d cases)', count( $cases ) ), array() === $wrong, implode( ', ', $wrong ) );

// 2. The API.
$section( '2. The API' );
$forget( 'testchannel' );
$requests = array();
$answer   = array( 'body' => wp_json_encode( array( 'data' => $data ) ) );
$shows    = Mixcloud::shows( 'testchannel' );
$check( 'One request to the channel\'s shows, newest first', 1 === count( $requests ) && Mixcloud::API . 'testchannel/cloudcasts/?limit=' . Mixcloud::MAX_SHOWS === ( $requests[0] ?? '' ), implode( ' ', $requests ) );
$check( 'Only well-formed shows are kept, in order', is_array( $shows ) && array( '/testchannel/newest-mix/', '/testchannel/second-mix/', '/testchannel/third-mix/', '/testchannel/fourth-mix/', '/testchannel/fifth-mix/', '/testchannel/sixth-mix/' ) === array_column( $shows, 'key' ) );
$check( 'Each show\'s address is on Mixcloud', is_array( $shows ) && 'https://www.mixcloud.com/testchannel/newest-mix/' === $shows[0]['url'] );
$check( 'Names lose their tags', is_array( $shows ) && ! str_contains( $shows[0]['name'] . $shows[0]['author'], '<' ) );
$check( 'Pictures only from Mixcloud, over https', is_array( $shows ) && '' !== $shows[0]['picture'] && '' === $shows[1]['picture'] && '' === $shows[2]['picture'] );
$check( 'Dates read', is_array( $shows ) && strtotime( '2026-12-01T20:00:00Z' ) === $shows[0]['time'] );
Mixcloud::shows( 'TestChannel' );
$check( 'The second call is cached (whatever the case)', 1 === count( $requests ), (string) count( $requests ) );
$expires = (int) get_site_option( '_site_transient_timeout_mody_embeds_mixcloud_' . md5( 'testchannel' ) );
$check( 'Kept for an hour', 0 === $expires || abs( $expires - time() - HOUR_IN_SECONDS ) < 10, (string) ( $expires - time() ) );

$forget( 'brokenchannel' );
$requests = array();
$answer   = array( 'error' => true );
$check( 'Mixcloud unreachable: null', null === Mixcloud::shows( 'brokenchannel' ) );
Mixcloud::shows( 'brokenchannel' );
$check( 'A failure is remembered (no second request)', 1 === count( $requests ), (string) count( $requests ) );
$expires = (int) get_site_option( '_site_transient_timeout_mody_embeds_mixcloud_' . md5( 'brokenchannel' ) );
$check( 'For five minutes', 0 === $expires || abs( $expires - time() - 5 * MINUTE_IN_SECONDS ) < 10, (string) ( $expires - time() ) );
$forget( 'brokenchannel' );
$answer = array( 'code' => 500, 'body' => 'oops' );
$check( 'A server error: null', null === Mixcloud::shows( 'brokenchannel' ) );
$forget( 'brokenchannel' );
$answer = array( 'body' => 'not json' );
$check( 'Not JSON: null', null === Mixcloud::shows( 'brokenchannel' ) );
$forget( 'nochannel' );
$answer = array( 'code' => 404, 'body' => '{"error":{}}' );
$check( 'No such channel: an empty list', array() === Mixcloud::shows( 'nochannel' ) );
$check( 'No channel: no request', array() === Mixcloud::shows( '' ) );

// 3. The block.
$section( '3. The block' );
$check( 'mody/mixcloud-channel is registered', WP_Block_Type_Registry::get_instance()->is_registered( MixcloudChannel::NAME ) );
$check( 'Its editor script is registered', wp_script_is( MixcloudChannel::EDITOR, 'registered' ) );
$render = static function ( array $attrs ): string {
	return render_block(
		array(
			'blockName'    => MixcloudChannel::NAME,
			'attrs'        => $attrs,
			'innerBlocks'  => array(),
			'innerHTML'    => '',
			'innerContent' => array(),
		)
	);
};
$html = $render( array( 'url' => 'https://www.mixcloud.com/testchannel/' ) );
$check( 'The player plays the newest show', str_contains( $html, 'src="https://www.mixcloud.com/widget/iframe/?hide_cover=1&#038;feed=https%3A%2F%2Fwww.mixcloud.com%2Ftestchannel%2Fnewest-mix%2F"' ), substr( $html, 0, 300 ) );
$check( 'Dark by default', str_contains( $html, 'is-dark' ) && ! str_contains( $html, 'light=1' ) );
$check( 'The list has 5 shows by default, the newest marked', 5 === substr_count( $html, '<li>' ) && 1 === substr_count( $html, 'aria-current="true"' ) && str_contains( $html, 'data-feed="https://www.mixcloud.com/testchannel/newest-mix/" aria-current="true"' ) );
$check( 'Each show links to Mixcloud', str_contains( $html, 'href="https://www.mixcloud.com/testchannel/second-mix/"' ) );
$check( 'Dates in the site\'s format', str_contains( $html, '<time datetime="2026-12-01T20:00:00+00:00">' ) );
$check( 'A show without a picture gets a blank square', str_contains( $html, '__no-picture' ) );
$check( 'Names are escaped', ! str_contains( $html, '<script' ) && str_contains( $html, 'Second &quot;mix&quot;' ) );
$check( 'The channel\'s display name and its link', str_contains( $html, 'Listen to Test Channel on Mixcloud' ) && str_contains( $html, 'href="https://www.mixcloud.com/testchannel/"' ) );
$html = $render( array( 'url' => 'testchannel', 'count' => 2, 'light' => true ) );
$check( 'A count of 2 lists 2', 2 === substr_count( $html, '<li>' ) );
$check( 'The light player', str_contains( $html, 'is-light' ) && str_contains( $html, 'light=1' ) );
$html = $render( array( 'url' => 'testchannel', 'count' => 0 ) );
$check( 'A count of 0: only the player', str_contains( $html, '<iframe' ) && ! str_contains( $html, '<ul' ) );
$html = $render( array( 'url' => 'testchannel', 'count' => 99 ) );
$check( 'A count over 10 gets the default, 5 (WordPress drops values outside block.json\'s range)', 5 === substr_count( $html, '<li>' ) );
$check( 'And the class alone never lists more than there are', 6 === substr_count( MixcloudChannel::render( array( 'url' => 'testchannel', 'count' => 10 ) ), '<li>' ) );
$html = $render( array( 'url' => 'https://www.mixcloud.com/nochannel/' ) );
$check( 'No shows: a link to the channel, no player', str_contains( $html, 'href="https://www.mixcloud.com/nochannel/"' ) && ! str_contains( $html, '<iframe' ) );
$forget( 'brokenchannel' );
$answer = array( 'error' => true );
$html   = $render( array( 'url' => 'brokenchannel' ) );
$check( 'Mixcloud unreachable: a link to the channel', str_contains( $html, 'href="https://www.mixcloud.com/brokenchannel/"' ) && ! str_contains( $html, '<iframe' ) );
$check( 'No channel: nothing', '' === $render( array( 'url' => 'https://example.com/x' ) ) && '' === $render( array() ) );
$requests = array();
$render( array( 'url' => 'https://example.com/x' ) );
$check( 'No channel: no request', array() === $requests );

remove_filter( 'pre_http_request', $fake, 0 );
foreach ( array( 'testchannel', 'brokenchannel', 'nochannel' ) as $channel ) {
	$forget( $channel );
}

echo $failures ? "\n$failures check(s) failed.\n" : "\nAll checks passed.\n";
if ( $failures ) {
	exit( 1 );
}
