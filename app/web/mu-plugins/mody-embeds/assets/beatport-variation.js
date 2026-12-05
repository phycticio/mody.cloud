/**
 * "Beatport" in the inserter: a variation of WordPress's own Embed block.
 * Pasting a Beatport chart, release or track address (or the player's own
 * address) picks it too. Mody Embeds' Beatport class writes the player.
 * Plain script, no build step (tickets/mody-embeds.md).
 */
( function ( wp ) {
	const { __ } = wp.i18n;
	const el = wp.element.createElement;

	const icon = el(
		'svg',
		{ xmlns: 'http://www.w3.org/2000/svg', viewBox: '0 0 24 24', width: 24, height: 24, 'aria-hidden': true },
		el( 'path', { d: 'M9 3v11.1A4 4 0 1 0 11 17.5V8.3a7 7 0 0 1 5 6.7h2a9 9 0 0 0-7-8.8V3H9zm-1 12.5a2 2 0 1 1 0 4 2 2 0 0 1 0-4z' } )
	);

	wp.domReady( () => {
		wp.blocks.registerBlockVariation( 'core/embed', {
			name: 'beatport',
			title: 'Beatport',
			icon,
			keywords: [ __( 'music', 'mody_cloud' ), 'dj', __( 'chart', 'mody_cloud' ) ],
			description: __( 'Embed a Beatport chart, release or track: paste its address.', 'mody_cloud' ),
			patterns: [
				/^https?:\/\/(www\.)?beatport\.com\/([a-z]{2}(-[a-z]{2})?\/)?(track|release|chart)\/[^/?#\s]+\/\d+/i,
				/^https?:\/\/embed\.beatport\.com\/?\?\S+/i,
			],
			attributes: { providerNameSlug: 'beatport', responsive: false },
			// The sidebar and the list view name the block "Beatport".
			isActive: [ 'providerNameSlug' ],
		} );
	} );
}( window.wp ) );
