( function ( wp ) {
	'use strict';

	const el                                        = wp.element.createElement;
	const { registerBlockType }                     = wp.blocks;
	const { __ }                                    = wp.i18n;
	const { InspectorControls, useBlockProps }      = wp.blockEditor;
	const { PanelBody, TextControl, ToggleControl } = wp.components;

	registerBlockType(
		'elcft/email-field',
		{
			edit: function ( props ) {
				const attributes    = props.attributes;
				const setAttributes = props.setAttributes;
				const blockProps    = useBlockProps( { className: 'elcft-email-field' } );

				return el(
					wp.element.Fragment,
					null,
					el(
						InspectorControls,
						null,
						el(
							PanelBody,
							{ title: __( 'Email field', 'effortless-custom-form-type' ), initialOpen: true },
							el(
								TextControl,
								{
									label: __( 'Accessible label', 'effortless-custom-form-type' ),
									value: attributes.label,
									onChange: function ( value ) {
										setAttributes( { label: value } ); }
								}
							),
							el(
								TextControl,
								{
									label: __( 'Placeholder', 'effortless-custom-form-type' ),
									value: attributes.placeholder,
									onChange: function ( value ) {
										setAttributes( { placeholder: value } ); }
								}
							),
							el(
								ToggleControl,
								{
									label: __( 'Required', 'effortless-custom-form-type' ),
									checked: attributes.required,
									onChange: function ( value ) {
										setAttributes( { required: value } ); }
								}
							)
						)
					),
					el(
						'div',
						blockProps,
						el(
							'input',
							{
								type: 'email',
								placeholder: attributes.placeholder,
								'aria-label': attributes.label,
								required: attributes.required,
								disabled: true
							}
						)
					)
				);
			},
			save: function ( props ) {
				const attributes = props.attributes;
				const blockProps = useBlockProps.save( { className: 'elcft-email-field' } );

				return el(
					'div',
					blockProps,
					el(
						'input',
						{
							name: 'email',
							type: 'email',
							autoComplete: 'email',
							placeholder: attributes.placeholder,
							'aria-label': attributes.label,
							required: attributes.required || undefined
						}
					)
				);
			}
		}
	);
} )( window.wp );
