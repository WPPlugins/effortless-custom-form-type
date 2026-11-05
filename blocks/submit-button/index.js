( function ( wp ) {
	'use strict';

	const el                    = wp.element.createElement;
	const { registerBlockType } = wp.blocks;
	const { __ }                = wp.i18n;
	const { InspectorControls, RichText, useBlockProps } = wp.blockEditor;
	const { PanelBody, TextControl }                     = wp.components;

	registerBlockType(
		'elcft/submit-button',
		{
			edit: function ( props ) {
				const attributes    = props.attributes;
				const setAttributes = props.setAttributes;
				const blockProps    = useBlockProps( { className: 'elcft-submit-wrap' } );

				return el(
					wp.element.Fragment,
					null,
					el(
						InspectorControls,
						null,
						el(
							PanelBody,
							{ title: __( 'Submit button', 'effortless-custom-form-type' ), initialOpen: true },
							el(
								TextControl,
								{
									label: __( 'Button text', 'effortless-custom-form-type' ),
									value: attributes.label,
									onChange: function ( value ) {
										setAttributes( { label: value } ); }
								}
							)
						)
					),
					el(
						'div',
						blockProps,
						el(
							'div',
							{ className: 'elcft-submit elcft-submit-editor-preview' },
							el(
								RichText,
								{
									tagName: 'span',
									className: 'elcft-submit-text',
									value: attributes.label,
									allowedFormats: [],
									withoutInteractiveFormatting: true,
									onChange: function ( value ) {
										setAttributes( { label: value } ); },
									placeholder: __( 'Submit', 'effortless-custom-form-type' )
								}
							),
							el( 'span', { 'aria-hidden': 'true' }, ' →' )
						)
					)
				);
			},
			save: function ( props ) {
				const blockProps = useBlockProps.save( { className: 'elcft-submit-wrap' } );

				return el(
					'div',
					blockProps,
					el(
						'button',
						{ className: 'elcft-submit', type: 'submit' },
						el(
							RichText.Content,
							{
								tagName: 'span',
								className: 'elcft-submit-text',
								value: props.attributes.label
							}
						),
						el( 'span', { 'aria-hidden': 'true' }, ' →' )
					)
				);
			}
		}
	);
} )( window.wp );
