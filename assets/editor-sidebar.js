/* global wp, forwpSocialSidebar */
/**
 * Block editor: the 4WP Social boxes in their own sidebar instead of the Post tab.
 * The boxes stay ordinary meta boxes: without this script they show up in the Post tab as before.
 */
( function ( wp, config ) {
	'use strict';

	const { PluginSidebar, PluginSidebarMoreMenuItem } = ( wp && wp.editor ) || {};
	if ( ! PluginSidebar || ! PluginSidebarMoreMenuItem || ! wp.plugins || ! config ) {
		return;
	}

	const { createElement: el, Fragment, useEffect, useRef } = wp.element;
	const { PanelBody } = wp.components;
	const NAME = 'forwp-social-sidebar';
	const FORM_ID = 'forwp-social-metabox-form';

	// Keeps the content in the page (with typed values) while the sidebar or a panel is closed.
	const parking = document.createElement( 'div' );
	parking.hidden = true;

	const boxes = config.boxes.reduce( ( found, box ) => {
		const postbox = document.getElementById( box.id );
		const inside = postbox && postbox.querySelector( '.inside' );
		if ( ! inside ) {
			return found;
		}

		// The editor saves meta boxes from their form: keep the moved fields attached to it.
		const form = postbox.closest( 'form' );
		if ( form ) {
			form.id = form.id || FORM_ID;
			inside.querySelectorAll( '[name]' ).forEach( ( field ) => field.setAttribute( 'form', form.id ) );
		}

		parking.appendChild( inside );
		postbox.classList.add( 'forwp-social-moved' );
		found.push( { id: box.id, title: box.title, node: inside } );
		return found;
	}, [] );

	if ( ! boxes.length ) {
		return;
	}
	document.body.appendChild( parking );

	const Box = ( { node } ) => {
		const ref = useRef( null );
		useEffect( () => {
			ref.current.appendChild( node );
			return () => {
				parking.appendChild( node );
			};
		}, [ node ] );

		return el( 'div', { ref } );
	};

	wp.plugins.registerPlugin( NAME, {
		icon: 'share',
		render: () =>
			el(
				Fragment,
				null,
				el( PluginSidebarMoreMenuItem, { target: NAME, icon: 'share' }, config.title ),
				el(
					PluginSidebar,
					{ name: NAME, title: config.title, icon: 'share' },
					boxes.map( ( box ) =>
						el( PanelBody, { key: box.id, title: box.title, initialOpen: true }, el( Box, { node: box.node } ) )
					)
				)
			),
	} );
} )( window.wp, window.forwpSocialSidebar );
