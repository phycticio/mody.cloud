/**
 * The Mixcloud channel block in the editors: the channel's address first,
 * then a server-rendered preview and its settings (the address, how many
 * shows the list has, a light or dark player). Plain script, no build step
 * (tickets/mody-embeds.md).
 */
( function ( wp ) {
	const { createElement: el, useState } = wp.element;
	const { __ } = wp.i18n;
	const { useBlockProps, InspectorControls } = wp.blockEditor;
	const { PanelBody, Placeholder, TextControl, RangeControl, ToggleControl, Button } = wp.components;
	const ServerSideRender = wp.serverSideRender;

	const help = __( 'Your channel’s address, for example https://www.mixcloud.com/yourname/', 'mody_cloud' );

	function AddressForm( { url, error, onSubmit } ) {
		const [ value, setValue ] = useState( url );
		return el(
			Placeholder,
			{
				icon: 'format-audio',
				label: __( 'Mixcloud channel', 'mody_cloud' ),
				instructions: error || __( 'Paste your Mixcloud channel’s address. The block shows its latest show and lists the recent ones; a new show appears by itself.', 'mody_cloud' ),
			},
			el(
				'form',
				{
					style: { display: 'flex', gap: '8px', width: '100%', alignItems: 'flex-start' },
					onSubmit: ( event ) => {
						event.preventDefault();
						onSubmit( value.trim() );
					},
				},
				el(
					'div',
					{ style: { flex: 1 } },
					el( TextControl, {
						label: __( 'Channel address', 'mody_cloud' ),
						hideLabelFromVision: true,
						placeholder: 'https://www.mixcloud.com/…',
						value,
						onChange: setValue,
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
					} )
				),
				el( Button, { variant: 'primary', type: 'submit', __next40pxDefaultSize: true, disabled: '' === value.trim() }, __( 'Embed', 'mody_cloud' ) )
			)
		);
	}

	wp.blocks.registerBlockType( 'mody/mixcloud-channel', {
		edit( { attributes, setAttributes } ) {
			const settings = el(
				InspectorControls,
				null,
				el(
					PanelBody,
					{ title: __( 'Settings', 'mody_cloud' ) },
					el( TextControl, {
						label: __( 'Channel address', 'mody_cloud' ),
						help,
						value: attributes.url,
						onChange: ( value ) => setAttributes( { url: value.trim() } ),
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
					} ),
					el( 'div', { style: { height: '16px' } } ),
					el( RangeControl, {
						label: __( 'Shows in the list', 'mody_cloud' ),
						help: __( 'The latest show plays first; a click on another plays it. 0 shows only the player.', 'mody_cloud' ),
						min: 0,
						max: 10,
						value: attributes.count,
						onChange: ( value ) => setAttributes( { count: Number.isInteger( value ) ? value : 5 } ),
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
					} ),
					el( 'div', { style: { height: '16px' } } ),
					el( ToggleControl, {
						label: __( 'Light player', 'mody_cloud' ),
						checked: attributes.light,
						onChange: ( value ) => setAttributes( { light: value } ),
						__nextHasNoMarginBottom: true,
					} )
				)
			);

			if ( ! attributes.url ) {
				return el( 'div', useBlockProps(), settings, el( AddressForm, { url: '', onSubmit: ( url ) => setAttributes( { url } ) } ) );
			}

			return el(
				'div',
				useBlockProps(),
				settings,
				el(
					'div',
					{
						// The list's links are a preview: a click stays in the editor (the player still plays).
						onClickCapture: ( event ) => {
							if ( event.target instanceof Element && event.target.closest( 'a' ) ) {
								event.preventDefault();
							}
						},
					},
					el( ServerSideRender, {
						block: 'mody/mixcloud-channel',
						attributes,
						skipBlockSupportAttributes: true,
						EmptyResponsePlaceholder: () =>
							el( AddressForm, {
								url: attributes.url,
								error: __( 'This is not a Mixcloud channel’s address. Paste one like https://www.mixcloud.com/yourname/', 'mody_cloud' ),
								onSubmit: ( url ) => setAttributes( { url } ),
							} ),
					} )
				)
			);
		},
		save() {
			return null;
		},
	} );
}( window.wp ) );
