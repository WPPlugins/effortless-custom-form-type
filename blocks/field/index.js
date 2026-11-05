( function ( wp ) {
	'use strict';

	const el                                   = wp.element.createElement;
	const { registerBlockType }                = wp.blocks;
	const { __ }                               = wp.i18n;
	const { InspectorControls, useBlockProps } = wp.blockEditor;
	const { PanelBody, TextControl, TextareaControl, ToggleControl, SelectControl, RangeControl } = wp.components;

	const TYPES = [
		{ value: 'text', label: __( 'Text', 'effortless-custom-form-type' ) },
		{ value: 'textarea', label: __( 'Message (textarea)', 'effortless-custom-form-type' ) },
		{ value: 'email', label: __( 'Email', 'effortless-custom-form-type' ) },
		{ value: 'tel', label: __( 'Phone', 'effortless-custom-form-type' ) },
		{ value: 'url', label: __( 'Website URL', 'effortless-custom-form-type' ) },
		{ value: 'number', label: __( 'Number', 'effortless-custom-form-type' ) },
		{ value: 'date', label: __( 'Date', 'effortless-custom-form-type' ) },
		{ value: 'time', label: __( 'Time', 'effortless-custom-form-type' ) },
		{ value: 'select', label: __( 'Dropdown', 'effortless-custom-form-type' ) },
		{ value: 'radio', label: __( 'Radio buttons', 'effortless-custom-form-type' ) },
		{ value: 'checkbox', label: __( 'Checkboxes / consent', 'effortless-custom-form-type' ) },
		{ value: 'file', label: __( 'File upload', 'effortless-custom-form-type' ) },
		{ value: 'hidden', label: __( 'Hidden value', 'effortless-custom-form-type' ) }
	];

	function slugify( text ) {
		return String( text || '' )
			.toLowerCase()
			.normalize( 'NFD' )
			.replace( /[̀-ͯ]/g, '' )
			.replace( /[^a-z0-9]+/g, '_' )
			.replace( /^_+|_+$/g, '' );
	}

	function parseOptions( raw ) {
		return String( raw || '' )
			.split( /\r?\n/ )
			.map( function ( line ) {
				return line.trim();
			} )
			.filter( Boolean )
			.map( function ( line ) {
				const parts = line.split( '|' );
				return { value: parts[0].trim(), label: ( parts[1] || parts[0] ).trim() };
			} );
	}

	registerBlockType(
		'elcft/field',
		{
			edit: function ( props ) {
				const a             = props.attributes;
				const setAttributes = props.setAttributes;
				const blockProps    = useBlockProps( { className: 'elcft-field elcft-field-' + a.fieldType + ' elcft-width-' + a.width } );
				const hasOptions    = [ 'select', 'radio', 'checkbox' ].indexOf( a.fieldType ) !== -1;
				const isText        = [ 'text', 'email', 'tel', 'url' ].indexOf( a.fieldType ) !== -1;
				const options       = parseOptions( a.options );

				function labelChange( value ) {
					const next = { label: value };
					// Keep the field key in step with the label until it is edited by hand.
					if ( ! a.name || a.name === slugify( a.label ) ) {
						next.name = slugify( value );
					}
					setAttributes( next );
				}

				const inspector = el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Field', 'effortless-custom-form-type' ), initialOpen: true },
						el( SelectControl, { label: __( 'Type', 'effortless-custom-form-type' ), value: a.fieldType, options: TYPES, onChange: function ( v ) {
							setAttributes( { fieldType: v } ); } } ),
						el( TextControl, { label: __( 'Label', 'effortless-custom-form-type' ), value: a.label, onChange: labelChange } ),
						el( TextControl, { label: __( 'Field key', 'effortless-custom-form-type' ), help: __( 'Unique within the form. Letters, numbers and underscores. Used in emails as {key}.', 'effortless-custom-form-type' ), value: a.name, onChange: function ( v ) {
							setAttributes( { name: slugify( v ) } ); } } ),
						'hidden' !== a.fieldType ? el( ToggleControl, { label: __( 'Required', 'effortless-custom-form-type' ), checked: !! a.required, onChange: function ( v ) {
							setAttributes( { required: v } ); } } ) : null,
						'hidden' !== a.fieldType ? el( SelectControl, { label: __( 'Width', 'effortless-custom-form-type' ), value: a.width, options: [ { value: 'full', label: __( 'Full', 'effortless-custom-form-type' ) }, { value: 'half', label: __( 'Half (two columns)', 'effortless-custom-form-type' ) } ], onChange: function ( v ) {
							setAttributes( { width: v } ); } } ) : null
					),
					el(
						PanelBody,
						{ title: __( 'Details', 'effortless-custom-form-type' ), initialOpen: false },
						'hidden' !== a.fieldType && 'file' !== a.fieldType && 'checkbox' !== a.fieldType && 'radio' !== a.fieldType ? el( TextControl, { label: __( 'Placeholder', 'effortless-custom-form-type' ), value: a.placeholder, onChange: function ( v ) {
							setAttributes( { placeholder: v } ); } } ) : null,
						'file' !== a.fieldType ? el( TextControl, { label: 'hidden' === a.fieldType ? __( 'Value', 'effortless-custom-form-type' ) : __( 'Default value', 'effortless-custom-form-type' ), value: a.defaultValue, onChange: function ( v ) {
							setAttributes( { defaultValue: v } ); } } ) : null,
						'hidden' !== a.fieldType ? el( TextControl, { label: __( 'Help text', 'effortless-custom-form-type' ), value: a.helpText, onChange: function ( v ) {
							setAttributes( { helpText: v } ); } } ) : null,
						hasOptions ? el( TextareaControl, { label: __( 'Options', 'effortless-custom-form-type' ), help: __( 'One per line. Use value|Label to show a different text. A checkbox without options is a single consent box.', 'effortless-custom-form-type' ), rows: 6, value: a.options, onChange: function ( v ) {
							setAttributes( { options: v } ); } } ) : null,
						isText || 'textarea' === a.fieldType ? el( RangeControl, { label: __( 'Maximum length (0 = default)', 'effortless-custom-form-type' ), value: a.maxLength || 0, min: 0, max: 5000, onChange: function ( v ) {
							setAttributes( { maxLength: v || 0 } ); } } ) : null,
						'number' === a.fieldType || 'date' === a.fieldType ? el( TextControl, { label: __( 'Minimum', 'effortless-custom-form-type' ), value: a.min, onChange: function ( v ) {
							setAttributes( { min: v } ); } } ) : null,
						'number' === a.fieldType || 'date' === a.fieldType ? el( TextControl, { label: __( 'Maximum', 'effortless-custom-form-type' ), value: a.max, onChange: function ( v ) {
							setAttributes( { max: v } ); } } ) : null
					)
				);

				const label = el( 'span', { className: 'elcft-label' }, a.label || __( '(no label)', 'effortless-custom-form-type' ), a.required ? ' *' : '' );
				let control;

				if ( 'hidden' === a.fieldType ) {
					control = el( 'em', null, __( 'Hidden value:', 'effortless-custom-form-type' ) + ' ' + ( a.defaultValue || '—' ) );
				} else if ( 'textarea' === a.fieldType ) {
					control = el( 'textarea', { rows: 3, placeholder: a.placeholder, disabled: true } );
				} else if ( 'select' === a.fieldType ) {
					control = el( 'select', { disabled: true }, el( 'option', null, a.placeholder || __( 'Select…', 'effortless-custom-form-type' ) ), options.map( function ( o ) {
						return el( 'option', { key: o.value }, o.label ); } ) );
				} else if ( 'radio' === a.fieldType || ( 'checkbox' === a.fieldType && options.length ) ) {
					control = el( 'div', null, options.map( function ( o ) {
						return el( 'label', { className: 'elcft-choice', key: o.value }, el( 'input', { type: a.fieldType, disabled: true } ), el( 'span', null, o.label ) ); } ) );
				} else if ( 'checkbox' === a.fieldType ) {
					control = el( 'label', { className: 'elcft-choice' }, el( 'input', { type: 'checkbox', disabled: true } ), el( 'span', null, a.label + ( a.required ? ' *' : '' ) ) );
				} else if ( 'file' === a.fieldType ) {
					control = el( 'input', { type: 'file', disabled: true } );
				} else {
					control = el( 'input', { type: 'text', placeholder: a.placeholder, disabled: true } );
				}

				return el(
					wp.element.Fragment,
					null,
					inspector,
					el(
						'div',
						blockProps,
						'checkbox' === a.fieldType && ! options.length ? null : label,
						control,
						a.helpText && 'hidden' !== a.fieldType ? el( 'p', { className: 'elcft-help' }, a.helpText ) : null
					)
				);
			},
			save: function () {
				return null;
			}
		}
	);
} )( window.wp );
