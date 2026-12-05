/**
 * The Mixcloud channel block on the front end: a click on a show plays it in
 * the block's own player and marks it as the one playing. Without this
 * script the link opens the show on Mixcloud. Plain script, no build step
 * (tickets/mody-embeds.md).
 */
( function () {
	document.addEventListener( 'click', ( event ) => {
		if ( ! ( event.target instanceof Element ) || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ) {
			return;
		}
		const link = event.target.closest( '.wp-block-mody-mixcloud-channel__shows a[data-feed]' );
		const block = link && link.closest( '.wp-block-mody-mixcloud-channel' );
		const player = block && block.querySelector( '.wp-block-mody-mixcloud-channel__player' );
		const base = block && block.dataset.player;
		if ( ! player || ! base || 0 !== base.indexOf( 'https://www.mixcloud.com/widget/' ) || 0 !== link.dataset.feed.indexOf( 'https://www.mixcloud.com/' ) ) {
			return;
		}
		event.preventDefault();
		player.src = base + encodeURIComponent( link.dataset.feed ) + '&autoplay=1';
		const name = link.querySelector( '.wp-block-mody-mixcloud-channel__name' );
		if ( name ) {
			player.title = player.title.replace( /:.*$/, ': ' + name.textContent );
		}
		block.querySelectorAll( '.wp-block-mody-mixcloud-channel__shows a[aria-current]' ).forEach( ( other ) => other.removeAttribute( 'aria-current' ) );
		link.setAttribute( 'aria-current', 'true' );
	} );
}() );
