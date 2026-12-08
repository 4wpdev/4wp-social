/* global wp */
( function ( wp ) {
	const el = wp.element.createElement;
	const { __ } = wp.i18n;
	const { useBlockProps } = wp.blockEditor;

	wp.blocks.registerBlockType( 'forwp-social/post-platforms', {
		apiVersion: 3,
		title: __( 'Post platforms', '4wp-social' ),
		icon: 'share',
		category: 'widgets',
		usesContext: [ 'postId', 'postType' ],
		supports: { html: false },
		edit: () =>
			el(
				'p',
				useBlockProps( { className: 'forwp-social-platforms__empty' } ),
				__( 'Platforms and publishing status — visible to editors only.', '4wp-social' )
			),
		save: () => null,
	} );
} )( window.wp );
