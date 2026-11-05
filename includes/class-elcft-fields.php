<?php
/**
 * Form field definitions: block rendering, schema extraction and server-side validation.
 *
 * @package ELCFT_Custom_Form_Type
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Field helper used by the form renderer and the submission handler.
 */
final class ELCFT_Fields {

	/**
	 * Supported field types of the generic field block.
	 *
	 * @var string[]
	 */
	const TYPES = array( 'text', 'email', 'tel', 'url', 'number', 'date', 'time', 'textarea', 'select', 'radio', 'checkbox', 'file', 'hidden' );

	/**
	 * Per-request counter that keeps generated element IDs unique.
	 *
	 * @var int
	 */
	private static $counter = 0;

	/**
	 * Field keys already used while rendering the current form.
	 *
	 * @var array
	 */
	private static $seen = array();

	/**
	 * Forget the keys of the previous form. Call before rendering a form's content.
	 */
	public static function reset_keys() {
		self::$seen = array();
	}

	/**
	 * Make a key unique inside a form: a repeated key gets _2, _3 ... in document order.
	 *
	 * @param string $key  Key.
	 * @param array  $seen Keys already used (by reference).
	 * @return string
	 */
	private static function unique_key( $key, &$seen ) {
		$candidate = $key;
		$n         = 2;

		while ( isset( $seen[ $candidate ] ) ) {
			$candidate = $key . '_' . $n;
			++$n;
		}

		$seen[ $candidate ] = true;

		return $candidate;
	}

	/**
	 * Allowed upload extensions mapped to MIME types.
	 *
	 * @return array
	 */
	public static function upload_mimes() {
		$mimes = array(
			'jpg|jpeg|jpe' => 'image/jpeg',
			'png'          => 'image/png',
			'gif'          => 'image/gif',
			'webp'         => 'image/webp',
			'pdf'          => 'application/pdf',
			'txt'          => 'text/plain',
			'csv'          => 'text/csv',
			'doc'          => 'application/msword',
			'docx'         => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
			'xls'          => 'application/vnd.ms-excel',
			'xlsx'         => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
		);

		/**
		 * Filters the file types accepted by File fields (extension pattern => MIME type).
		 *
		 * @param array $mimes Allowed types.
		 */
		return apply_filters( 'elcft_upload_mimes', $mimes );
	}

	/**
	 * Maximum upload size in bytes.
	 *
	 * @return int
	 */
	public static function max_upload_bytes() {
		/**
		 * Filters the maximum size of one uploaded file in bytes.
		 *
		 * @param int $bytes Default 5 MB.
		 */
		return max( 1, (int) apply_filters( 'elcft_max_upload_bytes', 5 * MB_IN_BYTES ) );
	}

	/**
	 * Fill in defaults for a field block's attributes.
	 *
	 * @param array $attributes Block attributes.
	 * @return array
	 */
	public static function normalize( $attributes ) {
		$attributes = is_array( $attributes ) ? $attributes : array();
		$type       = isset( $attributes['fieldType'] ) ? (string) $attributes['fieldType'] : 'text';

		if ( ! in_array( $type, self::TYPES, true ) ) {
			$type = 'text';
		}

		$label = isset( $attributes['label'] ) ? sanitize_text_field( $attributes['label'] ) : '';
		$key   = isset( $attributes['name'] ) ? sanitize_key( str_replace( '-', '_', (string) $attributes['name'] ) ) : '';

		if ( '' === $key && '' !== $label ) {
			$key = sanitize_key( str_replace( '-', '_', sanitize_title( $label ) ) );
		}

		if ( '' === $key ) {
			$key = 'field_' . substr( md5( (string) wp_json_encode( $attributes ) ), 0, 6 );
		}

		$width = isset( $attributes['width'] ) && 'half' === $attributes['width'] ? 'half' : 'full';

		return array(
			'key'         => $key,
			'type'        => $type,
			'label'       => $label,
			'placeholder' => isset( $attributes['placeholder'] ) ? sanitize_text_field( $attributes['placeholder'] ) : '',
			'help'        => isset( $attributes['helpText'] ) ? sanitize_text_field( $attributes['helpText'] ) : '',
			'default'     => isset( $attributes['defaultValue'] ) ? sanitize_text_field( $attributes['defaultValue'] ) : '',
			'required'    => ! empty( $attributes['required'] ),
			'options'     => self::parse_options( isset( $attributes['options'] ) ? (string) $attributes['options'] : '' ),
			'maxlength'   => isset( $attributes['maxLength'] ) ? max( 0, min( 20000, (int) $attributes['maxLength'] ) ) : 0,
			'min'         => isset( $attributes['min'] ) ? sanitize_text_field( $attributes['min'] ) : '',
			'max'         => isset( $attributes['max'] ) ? sanitize_text_field( $attributes['max'] ) : '',
			'width'       => $width,
		);
	}

	/**
	 * Parse the options textarea: one option per line, optionally "value|Label".
	 *
	 * @param string $raw Raw text.
	 * @return array List of array( value, label ).
	 */
	public static function parse_options( $raw ) {
		$options = array();

		foreach ( preg_split( '/\R/', (string) $raw ) as $line ) {
			$line = trim( $line );

			if ( '' === $line ) {
				continue;
			}

			$parts = explode( '|', $line, 2 );
			$value = sanitize_text_field( trim( $parts[0] ) );
			$label = isset( $parts[1] ) ? sanitize_text_field( trim( $parts[1] ) ) : $value;

			if ( '' !== $value ) {
				$options[] = array( $value, '' !== $label ? $label : $value );
			}
		}

		return $options;
	}

	/**
	 * Fields declared by the blocks of a form post, keyed by field key.
	 *
	 * @param WP_Post $post Form post.
	 * @return array
	 */
	public static function schema( $post ) {
		$fields = array();

		self::walk( parse_blocks( $post->post_content ), $fields );

		// Forms built before field blocks existed: a single email field.
		if ( ! $fields && ( has_shortcode( $post->post_content, 'elcft_email' ) || false !== strpos( $post->post_content, 'name="email"' ) ) ) {
			$fields['email'] = array(
				'key'         => 'email',
				'type'        => 'email',
				'label'       => __( 'Email address', 'effortless-custom-form-type' ),
				'placeholder' => '',
				'help'        => '',
				'default'     => '',
				'required'    => true,
				'options'     => array(),
				'maxlength'   => 0,
				'min'         => '',
				'max'         => '',
				'width'       => 'full',
			);
		}

		return $fields;
	}

	/**
	 * Collect field blocks recursively.
	 *
	 * @param array $blocks Parsed blocks.
	 * @param array $fields Collected fields (by reference).
	 * @param int   $depth  Synced pattern nesting level.
	 */
	private static function walk( $blocks, &$fields, $depth = 0 ) {
		foreach ( $blocks as $block ) {
			$name = isset( $block['blockName'] ) ? $block['blockName'] : '';
			$attr = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();

			if ( 'core/block' === $name && ! empty( $attr['ref'] ) && $depth < 3 ) {
				$synced = get_post( (int) $attr['ref'] );

				if ( $synced && 'wp_block' === $synced->post_type && 'publish' === $synced->post_status ) {
					self::walk( parse_blocks( $synced->post_content ), $fields, $depth + 1 );
				}
			}

			if ( 'elcft/field' === $name ) {
				$field                   = self::normalize( $attr );
				$field['key']            = self::unique_key( $field['key'], $fields );
				$fields[ $field['key'] ] = $field;
			} elseif ( 'elcft/email-field' === $name && ! isset( $fields['email'] ) ) {
				$html  = isset( $block['innerHTML'] ) ? $block['innerHTML'] : '';
				$label = __( 'Email address', 'effortless-custom-form-type' );

				if ( preg_match( '/aria-label="([^"]*)"/', $html, $found ) && '' !== trim( $found[1] ) ) {
					$label = sanitize_text_field( html_entity_decode( $found[1] ) );
				} elseif ( ! empty( $attr['label'] ) ) {
					$label = sanitize_text_field( $attr['label'] );
				}

				$fields['email'] = array(
					'key'         => 'email',
					'type'        => 'email',
					'label'       => $label,
					'placeholder' => '',
					'help'        => '',
					'default'     => '',
					'required'    => ! ( isset( $attr['required'] ) && false === $attr['required'] ),
					'options'     => array(),
					'maxlength'   => 0,
					'min'         => '',
					'max'         => '',
					'width'       => 'full',
				);
			}

			if ( ! empty( $block['innerBlocks'] ) ) {
				self::walk( $block['innerBlocks'], $fields, $depth );
			}
		}
	}

	/**
	 * Render callback of the field block.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render_block( $attributes ) {
		$f        = self::normalize( $attributes );
		$id       = 'elcft-f-' . ( ELCFT_Custom_Form_Type::current_form_id() ) . '-' . ( ++self::$counter );
		$key      = self::unique_key( $f['key'], self::$seen );
		$f['key'] = $key;

		if ( 'hidden' === $f['type'] ) {
			return '<input type="hidden" name="elcft_fields[' . esc_attr( $key ) . ']" value="' . esc_attr( $f['default'] ) . '">';
		}

		$help_id  = '' !== $f['help'] ? $id . '-help' : '';
		$describe = '' !== $help_id ? ' aria-describedby="' . esc_attr( $help_id ) . '"' : '';
		$required = $f['required'] ? ' required' : '';
		$classes  = 'elcft-field elcft-field-' . $f['type'] . ' elcft-width-' . $f['width'];
		$label    = esc_html( $f['label'] );
		$star     = $f['required'] ? '<span class="elcft-required" aria-hidden="true"> *</span>' : '';
		$html     = '<div class="' . esc_attr( $classes ) . '" data-elcft-field="' . esc_attr( $key ) . '">';

		switch ( $f['type'] ) {
			case 'textarea':
				$max   = $f['maxlength'] ? ' maxlength="' . (int) $f['maxlength'] . '"' : '';
				$html .= '<label class="elcft-label" for="' . esc_attr( $id ) . '">' . $label . $star . '</label>';
				$html .= '<textarea id="' . esc_attr( $id ) . '" name="elcft_fields[' . esc_attr( $key ) . ']" rows="5" placeholder="' . esc_attr( $f['placeholder'] ) . '"' . $max . $required . $describe . '>' . esc_textarea( $f['default'] ) . '</textarea>';
				break;

			case 'select':
				$html .= '<label class="elcft-label" for="' . esc_attr( $id ) . '">' . $label . $star . '</label>';
				$html .= '<select id="' . esc_attr( $id ) . '" name="elcft_fields[' . esc_attr( $key ) . ']"' . $required . $describe . '>';
				$html .= '<option value="">' . esc_html( '' !== $f['placeholder'] ? $f['placeholder'] : __( 'Select…', 'effortless-custom-form-type' ) ) . '</option>';

				foreach ( $f['options'] as $option ) {
					$html .= '<option value="' . esc_attr( $option[0] ) . '"' . selected( $f['default'], $option[0], false ) . '>' . esc_html( $option[1] ) . '</option>';
				}

				$html .= '</select>';
				break;

			case 'radio':
			case 'checkbox':
				if ( 'checkbox' === $f['type'] && ! $f['options'] ) {
					$html .= '<label class="elcft-choice" for="' . esc_attr( $id ) . '">';
					$html .= '<input type="checkbox" id="' . esc_attr( $id ) . '" name="elcft_fields[' . esc_attr( $key ) . ']" value="1"' . $required . $describe . '>';
					$html .= '<span>' . $label . $star . '</span></label>';
					break;
				}

				$name  = 'elcft_fields[' . esc_attr( $key ) . ']' . ( 'checkbox' === $f['type'] ? '[]' : '' );
				$group = '';
				if ( 'checkbox' === $f['type'] && $f['required'] ) {
					/* translators: %s: field label. */
					$group = ' data-elcft-required="' . esc_attr( sprintf( __( '“%s” is required.', 'effortless-custom-form-type' ), self::label( $f ) ) ) . '"';
				}

				$html .= '<fieldset' . $describe . $group . '><legend class="elcft-label">' . $label . $star . '</legend>';

				foreach ( $f['options'] as $index => $option ) {
					$option_id = $id . '-' . $index;
					$req       = ( 'radio' === $f['type'] ) ? $required : '';
					$html     .= '<label class="elcft-choice" for="' . esc_attr( $option_id ) . '"><input type="' . esc_attr( $f['type'] ) . '" id="' . esc_attr( $option_id ) . '" name="' . $name . '" value="' . esc_attr( $option[0] ) . '"' . checked( $f['default'], $option[0], false ) . $req . '><span>' . esc_html( $option[1] ) . '</span></label>';
				}

				$html .= '</fieldset>';
				break;

			case 'file':
				$accept = '.' . implode( ',.', array_filter( explode( '|', implode( '|', array_keys( self::upload_mimes() ) ) ) ) );
				$html  .= '<label class="elcft-label" for="' . esc_attr( $id ) . '">' . $label . $star . '</label>';
				$html  .= '<input type="file" id="' . esc_attr( $id ) . '" name="elcft_files[' . esc_attr( $key ) . ']" accept="' . esc_attr( $accept ) . '"' . $required . $describe . '>';
				break;

			default:
				$attrs = '';

				if ( 'number' === $f['type'] ) {
					$attrs .= '' !== $f['min'] ? ' min="' . esc_attr( $f['min'] ) . '"' : '';
					$attrs .= '' !== $f['max'] ? ' max="' . esc_attr( $f['max'] ) . '"' : '';
					$attrs .= ' step="any"';
				} elseif ( 'date' === $f['type'] ) {
					$attrs .= '' !== $f['min'] ? ' min="' . esc_attr( $f['min'] ) . '"' : '';
					$attrs .= '' !== $f['max'] ? ' max="' . esc_attr( $f['max'] ) . '"' : '';
				} elseif ( $f['maxlength'] ) {
					$attrs .= ' maxlength="' . (int) $f['maxlength'] . '"';
				}

				$autocomplete = array(
					'email' => 'email',
					'tel'   => 'tel',
					'url'   => 'url',
				);
				$attrs       .= isset( $autocomplete[ $f['type'] ] ) ? ' autocomplete="' . $autocomplete[ $f['type'] ] . '"' : '';
				$input_type   = 'email' === $f['type'] || 'tel' === $f['type'] || 'url' === $f['type'] || 'number' === $f['type'] || 'date' === $f['type'] || 'time' === $f['type'] ? $f['type'] : 'text';

				$html .= '<label class="elcft-label" for="' . esc_attr( $id ) . '">' . $label . $star . '</label>';
				$html .= '<input type="' . esc_attr( $input_type ) . '" id="' . esc_attr( $id ) . '" name="elcft_fields[' . esc_attr( $key ) . ']" value="' . esc_attr( $f['default'] ) . '" placeholder="' . esc_attr( $f['placeholder'] ) . '"' . $attrs . $required . $describe . '>';
		}

		if ( '' !== $help_id ) {
			$html .= '<p class="elcft-help" id="' . esc_attr( $help_id ) . '">' . esc_html( $f['help'] ) . '</p>';
		}

		return $html . '</div>';
	}

	/**
	 * Validate submitted values against the form schema.
	 *
	 * @param array $schema Field definitions.
	 * @param array $posted Sanitized values from elcft_fields (key => string|array).
	 * @param array $files Reshaped $_FILES entries (key => file array).
	 * @return array array( values, errors ) where values is key => array( field, value ) and errors key => message.
	 */
	public static function validate( $schema, $posted, $files ) {
		$values = array();
		$errors = array();

		foreach ( $schema as $key => $field ) {
			$raw = isset( $posted[ $key ] ) ? $posted[ $key ] : '';

			if ( 'hidden' === $field['type'] ) {
				$values[ $key ] = array( $field, $field['default'] );
				continue;
			}

			/* translators: %s: field label. */
			$required_message = sprintf( __( '“%s” is required.', 'effortless-custom-form-type' ), self::label( $field ) );
			/* translators: %s: field label. */
			$invalid_message = sprintf( __( '“%s” is not valid.', 'effortless-custom-form-type' ), self::label( $field ) );

			if ( 'file' === $field['type'] ) {
				$has_file = isset( $files[ $key ] ) && UPLOAD_ERR_NO_FILE !== (int) $files[ $key ]['error'];

				if ( ! $has_file ) {
					if ( $field['required'] ) {
						$errors[ $key ] = $required_message;
					}
					continue;
				}

				$check = self::check_file( $files[ $key ] );

				if ( is_wp_error( $check ) ) {
					$errors[ $key ] = sprintf( '%s: %s', self::label( $field ), $check->get_error_message() );
				} else {
					$values[ $key ] = array( $field, $files[ $key ] );
				}
				continue;
			}

			if ( 'checkbox' === $field['type'] && $field['options'] ) {
				$list = is_array( $raw ) ? array_values( array_filter( array_map( 'strval', $raw ), 'strlen' ) ) : array();
				$ok   = wp_list_pluck( $field['options'], 0 );

				if ( array_diff( $list, $ok ) ) {
					$errors[ $key ] = $invalid_message;
				} elseif ( ! $list && $field['required'] ) {
					$errors[ $key ] = $required_message;
				} elseif ( $list ) {
					$values[ $key ] = array( $field, $list );
				}
				continue;
			}

			$value = is_array( $raw ) ? '' : trim( (string) $raw );

			if ( '' === $value ) {
				if ( $field['required'] ) {
					$errors[ $key ] = $required_message;
				}
				continue;
			}

			$limit = $field['maxlength'] ? $field['maxlength'] : ( 'textarea' === $field['type'] ? 5000 : 500 );

			if ( mb_strlen( $value ) > $limit ) {
				/* translators: 1: field label, 2: character limit. */
				$errors[ $key ] = sprintf( __( '“%1$s” must be at most %2$d characters.', 'effortless-custom-form-type' ), self::label( $field ), $limit );
				continue;
			}

			switch ( $field['type'] ) {
				case 'email':
					$value = sanitize_email( $value );
					$valid = is_email( $value );
					break;

				case 'url':
					$value = esc_url_raw( $value, array( 'http', 'https' ) );
					$valid = '' !== $value && false !== filter_var( $value, FILTER_VALIDATE_URL );
					break;

				case 'tel':
					$valid = 1 === preg_match( '/^[0-9+\-\s().]{5,30}$/', $value );
					break;

				case 'number':
					$valid = is_numeric( $value )
						&& ( '' === $field['min'] || (float) $value >= (float) $field['min'] )
						&& ( '' === $field['max'] || (float) $value <= (float) $field['max'] );
					break;

				case 'date':
					$valid = 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $d ) && checkdate( (int) $d[2], (int) $d[3], (int) $d[1] )
						&& ( '' === $field['min'] || $value >= $field['min'] )
						&& ( '' === $field['max'] || $value <= $field['max'] );
					break;

				case 'time':
					$valid = 1 === preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $value );
					break;

				case 'select':
				case 'radio':
					$valid = in_array( $value, wp_list_pluck( $field['options'], 0 ), true );
					break;

				case 'checkbox':
					$valid = '1' === $value;
					break;

				default:
					$valid = true;
			}

			if ( ! $valid ) {
				$errors[ $key ] = $invalid_message;
				continue;
			}

			$values[ $key ] = array( $field, $value );
		}

		return array( $values, $errors );
	}

	/**
	 * Printable field label.
	 *
	 * @param array $field Field definition.
	 * @return string
	 */
	public static function label( $field ) {
		return '' !== $field['label'] ? $field['label'] : $field['key'];
	}

	/**
	 * Check an uploaded file before it is moved.
	 *
	 * @param array $file One $_FILES entry.
	 * @return true|WP_Error
	 */
	private static function check_file( $file ) {
		if ( UPLOAD_ERR_INI_SIZE === (int) $file['error'] || UPLOAD_ERR_FORM_SIZE === (int) $file['error'] ) {
			return new WP_Error( 'elcft_upload', __( 'the file is too large for this server.', 'effortless-custom-form-type' ) );
		}

		if ( UPLOAD_ERR_OK !== (int) $file['error'] ) {
			return new WP_Error( 'elcft_upload', __( 'the upload failed.', 'effortless-custom-form-type' ) );
		}

		if ( ! is_uploaded_file( $file['tmp_name'] ) ) {
			return new WP_Error( 'elcft_upload', __( 'the upload failed.', 'effortless-custom-form-type' ) );
		}

		if ( (int) $file['size'] > self::max_upload_bytes() ) {
			/* translators: %s: maximum size such as 5 MB. */
			return new WP_Error( 'elcft_upload', sprintf( __( 'the file is larger than %s.', 'effortless-custom-form-type' ), size_format( self::max_upload_bytes() ) ) );
		}

		$name = sanitize_file_name( $file['name'] );
		$type = wp_check_filetype_and_ext( $file['tmp_name'], $name, self::upload_mimes() );

		if ( empty( $type['ext'] ) || empty( $type['type'] ) ) {
			return new WP_Error( 'elcft_upload', __( 'this file type is not allowed.', 'effortless-custom-form-type' ) );
		}

		return true;
	}

	/**
	 * Put an empty index.php in uploads/elcft so the folder cannot be listed.
	 */
	private static function protect_directory() {
		$dirs  = wp_upload_dir();
		$base  = trailingslashit( $dirs['basedir'] ) . 'elcft';
		$index = $base . '/index.php';

		if ( file_exists( $index ) || ! wp_mkdir_p( $base ) ) {
			return;
		}

		global $wp_filesystem;

		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}

		if ( $wp_filesystem ) {
			$wp_filesystem->put_contents( $index, "<?php\n// Silence is golden.\n" );
		}
	}

	/**
	 * Move a validated upload into uploads/elcft with an unguessable name.
	 *
	 * @param array $file One $_FILES entry.
	 * @return array|WP_Error array( url, file, name ).
	 */
	public static function store_file( $file ) {
		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$file['name'] = sanitize_file_name( $file['name'] );
		$subdir       = static function ( $dirs ) {
			$dirs['subdir'] = '/elcft';
			$dirs['path']   = $dirs['basedir'] . '/elcft';
			$dirs['url']    = $dirs['baseurl'] . '/elcft';
			return $dirs;
		};
		$unique       = static function ( $dir, $name, $ext ) {
			return wp_generate_password( 16, false ) . '-' . sanitize_file_name( basename( $name, $ext ) ) . $ext;
		};

		add_filter( 'upload_dir', $subdir );
		self::protect_directory();
		$result = wp_handle_upload(
			$file,
			array(
				'test_form'                => false,
				'mimes'                    => self::upload_mimes(),
				'unique_filename_callback' => $unique,
			)
		);
		remove_filter( 'upload_dir', $subdir );

		if ( ! empty( $result['error'] ) ) {
			return new WP_Error( 'elcft_upload', $result['error'] );
		}

		return array(
			'url'  => $result['url'],
			'file' => $result['file'],
			'name' => $file['name'],
		);
	}

	/**
	 * Plain-text version of a validated value.
	 *
	 * @param array $field Field definition.
	 * @param mixed $value Stored value.
	 * @return string
	 */
	public static function display( $field, $value ) {
		if ( is_array( $value ) && isset( $value['url'] ) ) {
			return $value['url'];
		}

		if ( is_array( $value ) ) {
			$labels = array();

			foreach ( $value as $item ) {
				$labels[] = self::option_label( $field, $item );
			}

			return implode( ', ', $labels );
		}

		if ( 'checkbox' === $field['type'] && '1' === $value ) {
			return __( 'Yes', 'effortless-custom-form-type' );
		}

		return self::option_label( $field, (string) $value );
	}

	/**
	 * Label of a choice value.
	 *
	 * @param array  $field Field definition.
	 * @param string $value Choice value.
	 * @return string
	 */
	private static function option_label( $field, $value ) {
		foreach ( $field['options'] as $option ) {
			if ( $option[0] === $value ) {
				return $option[1];
			}
		}

		return $value;
	}
}
