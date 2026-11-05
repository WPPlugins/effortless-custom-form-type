( function ( wp ) {
	'use strict';

	const el                             = wp.element.createElement;
	const { registerBlockType }          = wp.blocks;
	const { __ }                         = wp.i18n;
	const { InnerBlocks, useBlockProps } = wp.blockEditor;

	const ALLOWED  = [ 'elcft/email-field', 'elcft/field', 'elcft/captcha', 'elcft/submit-button' ];
	const TEMPLATE = [
		[ 'elcft/email-field', {} ],
		[ 'elcft/submit-button', {} ]
	];

	registerBlockType(
		'elcft/field-row',
		{
			edit: function () {
				const blockProps = useBlockProps( { className: 'elcft-email-row' } );

				return el(
					'div',
					blockProps,
					el(
						InnerBlocks,
						{
							allowedBlocks: ALLOWED,
							template: TEMPLATE,
							templateLock: false,
							orientation: 'horizontal',
							renderAppender: InnerBlocks.ButtonBlockAppender
						}
					)
				);
			},
			save: function () {
				return el(
					'div',
					useBlockProps.save( { className: 'elcft-email-row' } ),
					el( InnerBlocks.Content )
				);
			}
		}
	);
} )( window.wp );
