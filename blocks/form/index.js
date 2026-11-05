( function ( wp ) {
	'use strict';

	const el                                   = wp.element.createElement;
	const { registerBlockType }                = wp.blocks;
	const { __ }                               = wp.i18n;
	const { InspectorControls, useBlockProps } = wp.blockEditor;
	const { PanelBody, SelectControl, ToggleControl, TextControl, RangeControl, Placeholder, Spinner, Notice } = wp.components;
	const { useSelect } = wp.data;

	registerBlockType(
		'elcft/form',
		{
			edit: function ( props ) {
				const attributes    = props.attributes;
				const setAttributes = props.setAttributes;
				const blockProps    = useBlockProps( { className: 'elcft-form-selector' } );

				const forms = useSelect(
					function ( select ) {
						return select( 'core' ).getEntityRecords(
							'postType',
							'elcft_form',
							{
								per_page: 100,
								status: 'publish',
								orderby: 'title',
								order: 'asc'
							}
						);
					},
					[]
				);

				const options = [
				{ label: __( 'Select a form…', 'effortless-custom-form-type' ), value: '' }
				];

				if ( forms ) {
					forms.forEach(
						function ( form ) {
							options.push(
								{
									label: form.title && form.title.rendered ? form.title.rendered.replace( /<[^>]+>/g, '' ) : form.slug,
									value: form.slug
								}
							);
						}
					);
				}

				const selected = forms && forms.find(
					function ( form ) {
						return form.slug === attributes.formSlug;
					}
				);

				const inspector = el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Form settings', 'effortless-custom-form-type' ), initialOpen: true },
						el(
							SelectControl,
							{
								label: __( 'Form', 'effortless-custom-form-type' ),
								value: attributes.formSlug,
								options: options,
								onChange: function ( value ) {
									setAttributes( { formSlug: value } ); }
							}
						),
						el(
							ToggleControl,
							{
								label: __( 'Open as popup', 'effortless-custom-form-type' ),
								checked: attributes.popup,
								onChange: function ( value ) {
									setAttributes( { popup: value } ); }
							}
						),
						attributes.popup ? el(
							TextControl,
							{
								label: __( 'Trigger label override', 'effortless-custom-form-type' ),
								help: __( 'Leave empty to use the translated form excerpt.', 'effortless-custom-form-type' ),
								value: attributes.trigger,
								onChange: function ( value ) {
									setAttributes( { trigger: value } ); }
							}
						) : null,
						attributes.popup ? el(
							RangeControl,
							{
								label: __( 'Close after success (seconds)', 'effortless-custom-form-type' ),
								help: __( '0 keeps the popup open. The form stays locked after a successful submission.', 'effortless-custom-form-type' ),
								value: Number.isFinite( attributes.closeAfter ) ? attributes.closeAfter : 4,
								min: 0,
								max: 30,
								step: 1,
								onChange: function ( value ) {
									setAttributes( { closeAfter: value } ); }
							}
						) : null
					)
				);

				let preview;
				if ( null === forms ) {
					preview = el( Placeholder, { icon: 'feedback', label: __( 'EffortLess Form', 'effortless-custom-form-type' ) }, el( Spinner ) );
				} else if ( ! forms.length ) {
					preview = el(
						Placeholder,
						{ icon: 'feedback', label: __( 'EffortLess Form', 'effortless-custom-form-type' ) },
						el( Notice, { status: 'warning', isDismissible: false }, __( 'No published forms were found. Create a Form post first.', 'effortless-custom-form-type' ) )
					);
				} else {
					preview = el(
						Placeholder,
						{ icon: 'feedback', label: __( 'EffortLess Form', 'effortless-custom-form-type' ) },
						el(
							SelectControl,
							{
								label: __( 'Choose the form to display', 'effortless-custom-form-type' ),
								value: attributes.formSlug,
								options: options,
								onChange: function ( value ) {
									setAttributes( { formSlug: value } ); }
							}
						),
						attributes.formSlug ? el(
							'p',
							{ className: 'elcft-form-selection-summary' },
							__( 'Selected:', 'effortless-custom-form-type' ) + ' ' + ( selected ? selected.title.rendered.replace( /<[^>]+>/g, '' ) : attributes.formSlug ) +
							' · ' + ( attributes.popup ? __( 'Popup', 'effortless-custom-form-type' ) : __( 'Inline', 'effortless-custom-form-type' ) ) +
							( attributes.popup ? ' · ' + __( 'close:', 'effortless-custom-form-type' ) + ' ' + ( Number.isFinite( attributes.closeAfter ) ? attributes.closeAfter : 4 ) + 's' : '' )
						) : null
					);
				}

				return el( wp.element.Fragment, null, inspector, el( 'div', blockProps, preview ) );
			},
			save: function () {
				return null;
			}
		}
	);
} )( window.wp );
