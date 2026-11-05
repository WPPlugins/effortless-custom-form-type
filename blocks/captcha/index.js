( function ( wp ) {
	'use strict';

	const el                                   = wp.element.createElement;
	const { registerBlockType }                = wp.blocks;
	const { __ }                               = wp.i18n;
	const { InspectorControls, useBlockProps } = wp.blockEditor;
	const { PanelBody, TextControl }           = wp.components;

	registerBlockType(
		'elcft/captcha',
		{
			edit: function ( props ) {
				const attributes    = props.attributes;
				const setAttributes = props.setAttributes;
				const blockProps    = useBlockProps( { className: 'elcft-captcha elcft-captcha-editor' } );

				return el(
					wp.element.Fragment,
					null,
					el(
						InspectorControls,
						null,
						el(
							PanelBody,
							{ title: __( 'CAPTCHA', 'effortless-custom-form-type' ), initialOpen: true },
							el(
								TextControl,
								{
									label: __( 'Label', 'effortless-custom-form-type' ),
									value: attributes.label,
									onChange: function ( value ) {
										setAttributes( { label: value } ); }
								}
							),
							el(
								TextControl,
								{
									label: __( 'Answer placeholder', 'effortless-custom-form-type' ),
									value: attributes.placeholder,
									onChange: function ( value ) {
										setAttributes( { placeholder: value } ); }
								}
							)
						)
					),
					el(
						'div',
						blockProps,
						el(
							'label',
							{ className: 'elcft-captcha-label' },
							attributes.label
							? el( 'span', { className : 'elcft-captcha-prefix' }, attributes.label )
							: null,
							el( 'span', { className: 'elcft-captcha-question' }, '5 + 6 = ?' )
						),
						el(
							'input',
							{
								className: 'elcft-captcha-input',
								type: 'number',
								placeholder: attributes.placeholder,
								disabled: true
							}
						)
					)
				);
			},
			save: function () {
				return null;
			}
		}
	);
} )( window.wp );
