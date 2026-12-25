<?php
/**
 * Main plugin class.
 *
 * @package ELCFT_Custom_Form_Type
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Custom form post type, blocks, shortcodes and submission handler.
 */
final class ELCFT_Custom_Form_Type {
	const VERSION   = ELCFT_VERSION;
	const POST_TYPE = 'elcft_form';
	const NONCE     = 'elcft_submit_';

	/**
	 * Form ID being rendered.
	 *
	 * @var int
	 */
	private static $render_form_id = 0;

	/**
	 * Init.
	 */
	public static function init() {
		ELCFT_Entries::init();
		new ELCFT_Donate_Notice( ELCFT_FILE, array( 'edit-' . self::POST_TYPE, self::POST_TYPE ) );

		add_action( 'init', array( __CLASS__, 'register_assets' ), 5 );
		add_action( 'init', array( __CLASS__, 'register_post_type' ), 10 );
		add_action( 'init', array( __CLASS__, 'register_shortcodes' ), 12 );
		add_action( 'init', array( __CLASS__, 'register_blocks' ), 20 );
		add_action( 'init', array( __CLASS__, 'maybe_upgrade' ), 30 );

		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue_editor_assets' ) );

		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_boxes' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( __CLASS__, 'save_form_meta' ) );

		add_action( 'wp_ajax_elcft_submit', array( __CLASS__, 'handle_submit' ) );
		add_action( 'wp_ajax_nopriv_elcft_submit', array( __CLASS__, 'handle_submit' ) );

		add_filter( 'block_categories_all', array( __CLASS__, 'register_block_category' ) );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( __CLASS__, 'column_content' ), 10, 2 );
	}

	/**
	 * Register post type.
	 */
	public static function register_post_type() {
		$labels = array(
			'name'               => __( 'Forms', 'effortless-custom-form-type' ),
			'singular_name'      => __( 'Form', 'effortless-custom-form-type' ),
			'add_new'            => __( 'Add Form', 'effortless-custom-form-type' ),
			'add_new_item'       => __( 'Add New Form', 'effortless-custom-form-type' ),
			'edit_item'          => __( 'Edit Form', 'effortless-custom-form-type' ),
			'new_item'           => __( 'New Form', 'effortless-custom-form-type' ),
			'view_item'          => __( 'View Form', 'effortless-custom-form-type' ),
			'search_items'       => __( 'Search Forms', 'effortless-custom-form-type' ),
			'not_found'          => __( 'No forms found.', 'effortless-custom-form-type' ),
			'not_found_in_trash' => __( 'No forms found in Trash.', 'effortless-custom-form-type' ),
			'menu_name'          => __( 'Forms', 'effortless-custom-form-type' ),
		);

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => $labels,
				'description'         => __( 'Reusable translatable custom forms rendered with a shortcode.', 'effortless-custom-form-type' ),
				'public'              => true,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'show_in_nav_menus'   => false,
				'show_in_admin_bar'   => false,
				'show_in_rest'        => true,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'menu_icon'           => 'dashicons-email-alt2',
				'supports'            => array( 'title', 'editor', 'excerpt', 'revisions' ),
				'map_meta_cap'        => true,
			)
		);
	}


	/**
	 * Register shortcodes.
	 */
	public static function register_shortcodes() {
		add_shortcode( 'elcft_form', array( __CLASS__, 'form_shortcode' ) );
		add_shortcode( 'elcft_email', array( __CLASS__, 'email_shortcode' ) );
		add_shortcode( 'elcft_captcha', array( __CLASS__, 'captcha_shortcode' ) );
		add_shortcode( 'elcft_submit', array( __CLASS__, 'submit_shortcode' ) );
	}

	/**
	 * Register block category.
	 *
	 * @param mixed $categories Value.
	 */
	public static function register_block_category( $categories ) {
		foreach ( $categories as $category ) {
			if ( isset( $category['slug'] ) && 'elcft' === $category['slug'] ) {
				return $categories;
			}
		}

		array_unshift(
			$categories,
			array(
				'slug'  => 'elcft',
				'title' => __( 'EffortLess', 'effortless-custom-form-type' ),
				'icon'  => null,
			)
		);

		return $categories;
	}

	/**
	 * ID of the form being rendered (0 outside a form).
	 *
	 * @return int
	 */
	public static function current_form_id() {
		return (int) self::$render_form_id;
	}

	/**
	 * Register blocks.
	 */
	public static function register_blocks() {
		$blocks = plugin_dir_path( ELCFT_FILE ) . 'blocks/';

		register_block_type(
			$blocks . 'form',
			array(
				'render_callback' => array( __CLASS__, 'render_form_block' ),
			)
		);

		register_block_type(
			$blocks . 'field',
			array(
				'render_callback' => array( 'ELCFT_Fields', 'render_block' ),
			)
		);
		register_block_type( $blocks . 'field-row' );
		register_block_type( $blocks . 'email-field' );
		register_block_type(
			$blocks . 'captcha',
			array(
				'render_callback' => array( __CLASS__, 'render_captcha_block' ),
			)
		);
		register_block_type( $blocks . 'submit-button' );

		// Editor strings come from the language pack, or from the bundled files when none is installed.
		foreach ( array( 'field', 'field-row', 'email-field', 'captcha', 'form', 'submit-button' ) as $block ) {
			wp_set_script_translations(
				generate_block_asset_handle( 'elcft/' . $block, 'editorScript' ),
				'effortless-custom-form-type',
				plugin_dir_path( ELCFT_FILE ) . 'languages'
			);
		}
	}

	/**
	 * Enqueue editor assets.
	 */
	public static function enqueue_editor_assets() {
		wp_enqueue_style(
			'effortless-custom-form-type-editor',
			plugin_dir_url( ELCFT_FILE ) . 'assets/editor.css',
			array( 'wp-edit-blocks' ),
			self::VERSION
		);
	}

	/**
	 * Render form block.
	 *
	 * @param mixed $attributes Value.
	 */
	public static function render_form_block( $attributes ) {
		$slug = isset( $attributes['formSlug'] ) ? sanitize_title( $attributes['formSlug'] ) : '';

		if ( '' === $slug ) {
			return '';
		}

		$popup       = ! isset( $attributes['popup'] ) || (bool) $attributes['popup'];
		$trigger     = isset( $attributes['trigger'] ) ? sanitize_text_field( $attributes['trigger'] ) : '';
		$close_after = isset( $attributes['closeAfter'] ) ? max( 0, min( 60, (int) $attributes['closeAfter'] ) ) : 4;

		$output = self::form_shortcode(
			array(
				'slug'        => $slug,
				'popup'       => $popup ? 'true' : 'false',
				'trigger'     => $trigger,
				'close_after' => $close_after,
			)
		);

		if ( '' === $output ) {
			return '';
		}

		$wrapper_attributes = get_block_wrapper_attributes(
			array(
				'class' => 'elcft-form-block',
			)
		);

		return '<div ' . $wrapper_attributes . '>' . $output . '</div>';
	}

	/**
	 * Register assets.
	 */
	public static function register_assets() {
		$base = plugin_dir_url( ELCFT_FILE );

		wp_register_style(
			'effortless-custom-form-type',
			$base . 'assets/forms.css',
			array(),
			self::VERSION
		);

		wp_register_script(
			'effortless-custom-form-type',
			$base . 'assets/forms.js',
			array(),
			self::VERSION,
			true
		);

		wp_localize_script(
			'effortless-custom-form-type',
			'ELCFTForms',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'i18n'    => array(
					'genericError' => __( 'Something went wrong. Please try again.', 'effortless-custom-form-type' ),
					'working'      => __( 'Sending…', 'effortless-custom-form-type' ),
					'sent'         => __( 'Sent ✓', 'effortless-custom-form-type' ),
				),
			)
		);
	}

	/**
	 * Form shortcode.
	 *
	 * @param mixed $atts Value.
	 */
	public static function form_shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'id'          => 0,
				'slug'        => '',
				'popup'       => 'true',
				'trigger'     => '',
				'close_after' => 4,
				'class'       => '',
			),
			$atts,
			'elcft_form'
		);

		if ( self::$render_form_id ) {
			// A form cannot be rendered inside another form.
			return '';
		}

		$post = self::resolve_form_post( $atts );

		if ( ! $post ) {
			if ( current_user_can( 'edit_posts' ) ) {
				return '<p class="elcft-form-error">' . esc_html__( 'Form not found.', 'effortless-custom-form-type' ) . '</p>';
			}
			return '';
		}

		wp_enqueue_style( 'effortless-custom-form-type' );
		wp_enqueue_script( 'effortless-custom-form-type' );

		$form_id     = (int) $post->ID;
		$uid         = 'elcft-form-' . $form_id . '-' . wp_rand( 1000, 999999 );
		$popup       = filter_var( $atts['popup'], FILTER_VALIDATE_BOOLEAN );
		$close_after = max( 0, min( 60, absint( $atts['close_after'] ) ) );

		$trigger = trim( (string) $atts['trigger'] );
		if ( '' === $trigger ) {
			$trigger = trim( (string) $post->post_excerpt );
		}
		if ( '' === $trigger ) {
			$trigger = __( 'Open form', 'effortless-custom-form-type' );
		}

		$classes = 'elcft-form-instance elcft-form-' . $form_id;
		if ( $atts['class'] ) {
			$classes .= ' ' . sanitize_html_class( $atts['class'] );
		}

		self::$render_form_id = $form_id;
		ELCFT_Fields::reset_keys();
		$content              = apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter, intentionally applied.
		self::$render_form_id = 0;

		$nonce = wp_create_nonce( self::NONCE . $form_id );

		ob_start();

		echo '<div class="' . esc_attr( $classes ) . '" data-elcft-form-instance data-close-after="' . esc_attr( $close_after ) . '">';

		if ( $popup ) {
			echo '<button type="button" class="elcft-popup-trigger" data-elcft-open>' . esc_html( $trigger ) . '<span aria-hidden="true"> →</span></button>';
			echo '<div class="elcft-popup" aria-hidden="true">';
			echo '<div class="elcft-popup-backdrop" data-elcft-close></div>';
			echo '<div class="elcft-popup-dialog" role="dialog" aria-modal="true" aria-labelledby="' . esc_attr( $uid . '-title' ) . '">';
			echo '<button type="button" class="elcft-popup-close" data-elcft-close aria-label="' . esc_attr__( 'Close', 'effortless-custom-form-type' ) . '">×</button>';
			echo '<div class="elcft-popup-content">';
		}

		echo '<form class="elcft-form" method="post" novalidate>';
		echo '<input type="hidden" name="action" value="elcft_submit">';
		echo '<input type="hidden" name="form_id" value="' . esc_attr( $form_id ) . '">';
		echo '<input type="hidden" name="nonce" value="' . esc_attr( $nonce ) . '">';
		echo '<input type="hidden" name="source_url" value="' . esc_url( self::current_url() ) . '">';

		$columns = false;
		foreach ( ELCFT_Fields::schema( $post ) as $field ) {
			if ( 'half' === $field['width'] ) {
				$columns = true;
			}
		}

		echo '<div class="elcft-form-post-content' . ( $columns ? ' elcft-has-columns' : '' ) . '" id="' . esc_attr( $uid . '-title' ) . '">';
		echo wp_kses( $content, self::allowed_html() );
		echo '</div>';

		echo '<div class="elcft-honeypot" aria-hidden="true">';
		echo '<label>' . esc_html__( 'Website', 'effortless-custom-form-type' );
		echo '<input type="text" name="website" tabindex="-1" autocomplete="off">';
		echo '</label>';
		echo '</div>';

		echo '<div class="elcft-form-message" role="status" aria-live="polite"></div>';
		echo '</form>';

		if ( $popup ) {
			echo '</div></div></div>';
		}

		echo '</div>';

		return wp_kses( ob_get_clean(), self::allowed_html() );
	}

	/**
	 * KSES allowlist for form markup: the "post" set plus form controls and the
	 * data-/aria- attributes the front-end script relies on.
	 *
	 * @return array
	 */
	private static function allowed_html() {
		$allowed = wp_kses_allowed_html( 'post' );
		$extra   = array(
			'form'     => array(
				'method'     => true,
				'novalidate' => true,
			),
			'input'    => array(
				'type'             => true,
				'name'             => true,
				'value'            => true,
				'id'               => true,
				'placeholder'      => true,
				'required'         => true,
				'autocomplete'     => true,
				'tabindex'         => true,
				'inputmode'        => true,
				'min'              => true,
				'max'              => true,
				'step'             => true,
				'maxlength'        => true,
				'disabled'         => true,
				'checked'          => true,
				'aria-label'       => true,
				'aria-describedby' => true,
				'aria-invalid'     => true,
				'aria-required'    => true,
				'accept'           => true,
				'readonly'         => true,
			),
			'button'   => array(
				'type'     => true,
				'disabled' => true,
			),
			'label'    => array(
				'for' => true,
			),
			'textarea' => array(
				'name'        => true,
				'id'          => true,
				'rows'        => true,
				'cols'        => true,
				'placeholder' => true,
				'required'    => true,
				'maxlength'   => true,
				'disabled'    => true,
				'readonly'    => true,
			),
			'select'   => array(
				'name'     => true,
				'id'       => true,
				'required' => true,
				'multiple' => true,
				'disabled' => true,
			),
			'option'   => array(
				'value'    => true,
				'selected' => true,
				'disabled' => true,
			),
			'fieldset' => array(),
			'legend'   => array(),
			'span'     => array(),
			'div'      => array(),
			'p'        => array(),
		);

		foreach ( $extra as $tag => $attributes ) {
			$allowed[ $tag ] = array_merge( isset( $allowed[ $tag ] ) ? (array) $allowed[ $tag ] : array(), $attributes );
		}

		foreach ( array( 'form', 'input', 'button', 'label', 'span', 'div', 'p', 'textarea', 'select', 'fieldset', 'legend' ) as $tag ) {
			$allowed[ $tag ] = array_merge(
				$allowed[ $tag ],
				array(
					'class'           => true,
					'id'              => true,
					'role'            => true,
					'data-*'          => true,
					'aria-modal'      => true,
					'aria-hidden'     => true,
					'aria-labelledby' => true,
					'aria-live'       => true,
					'aria-label'      => true,
					'style'           => true,
				)
			);
		}

		// Valueless data attributes (e.g. data-elcft-open) are covered by data-*.
		return $allowed;
	}

	/**
	 * Resolve form post.
	 *
	 * @param mixed $atts Value.
	 */
	private static function resolve_form_post( $atts ) {
		$post = null;

		if ( ! empty( $atts['id'] ) ) {
			$candidate = get_post( absint( $atts['id'] ) );
			if ( $candidate && self::POST_TYPE === $candidate->post_type && 'publish' === $candidate->post_status ) {
				$post = $candidate;
			}
		}

		if ( ! $post && ! empty( $atts['slug'] ) ) {
			$posts = get_posts(
				array(
					'post_type'        => self::POST_TYPE,
					'post_status'      => 'publish',
					'name'             => sanitize_title( $atts['slug'] ),
					'posts_per_page'   => 1,
					'suppress_filters' => false,
				)
			);
			if ( $posts ) {
				$post = $posts[0];
			}
		}

		/**
		 * Allow multilingual plugins to map the resolved form to a translated post.
		 *
		 * @param WP_Post|null $post Resolved form.
		 * @param array        $atts Shortcode attributes.
		 */
		return apply_filters( 'elcft_resolved_form_post', $post, $atts );
	}

	/**
	 * Email shortcode.
	 *
	 * @param mixed $atts Value.
	 */
	public static function email_shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'label'       => __( 'Email address', 'effortless-custom-form-type' ),
				'placeholder' => 'you@example.com',
				'class'       => '',
			),
			$atts,
			'elcft_email'
		);

		$id = 'elcft-email-' . ( self::$render_form_id ? self::$render_form_id : wp_rand( 100, 999999 ) );

		$class = 'elcft-email-field';
		if ( $atts['class'] ) {
			$class .= ' ' . sanitize_html_class( $atts['class'] );
		}

		ob_start();
		?>
		<div class="<?php echo esc_attr( $class ); ?>">
			<label class="elcft-sr-only" for="<?php echo esc_attr( $id ); ?>">
				<?php echo esc_html( $atts['label'] ); ?>
			</label>
			<input
				id="<?php echo esc_attr( $id ); ?>"
				name="email"
				type="email"
				autocomplete="email"
				placeholder="<?php echo esc_attr( $atts['placeholder'] ); ?>"
				required
			>
		</div>
		<?php
		return wp_kses( ob_get_clean(), self::allowed_html() );
	}


	/**
	 * Render captcha block.
	 *
	 * @param mixed $attributes Value.
	 */
	public static function render_captcha_block( $attributes ) {
		$label = isset( $attributes['label'] )
			? sanitize_text_field( $attributes['label'] )
			: __( 'Security check', 'effortless-custom-form-type' );

		$placeholder = isset( $attributes['placeholder'] )
			? sanitize_text_field( $attributes['placeholder'] )
			: __( 'Answer', 'effortless-custom-form-type' );

		return self::render_captcha(
			array(
				'label'       => $label,
				'placeholder' => $placeholder,
			)
		);
	}

	/**
	 * Captcha shortcode.
	 *
	 * @param mixed $atts Value.
	 */
	public static function captcha_shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'label'       => __( 'Security check', 'effortless-custom-form-type' ),
				'placeholder' => __( 'Answer', 'effortless-custom-form-type' ),
				'class'       => '',
			),
			$atts,
			'elcft_captcha'
		);

		return self::render_captcha( $atts );
	}

	/**
	 * Render captcha.
	 *
	 * @param mixed $args Value.
	 */
	private static function render_captcha( $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'label'       => __( 'Security check', 'effortless-custom-form-type' ),
				'placeholder' => __( 'Answer', 'effortless-custom-form-type' ),
				'class'       => '',
			)
		);

		$form_id = self::$render_form_id ? (int) self::$render_form_id : 0;
		$a       = wp_rand( 2, 9 );
		$b       = wp_rand( 1, 9 );
		$expires = time() + ( 12 * HOUR_IN_SECONDS );
		$token   = self::create_captcha_token( $form_id, $a, $b, $expires );
		$uid     = 'elcft-captcha-' . ( $form_id ? $form_id : 'x' ) . '-' . wp_rand( 1000, 999999 );

		$class = 'elcft-captcha';
		if ( ! empty( $args['class'] ) ) {
			$class .= ' ' . sanitize_html_class( $args['class'] );
		}

		ob_start();
		?>
		<div class="<?php echo esc_attr( $class ); ?>">
			<label class="elcft-captcha-label" for="<?php echo esc_attr( $uid ); ?>">
				<?php if ( '' !== trim( (string) $args['label'] ) ) : ?>
					<span class="elcft-captcha-prefix"><?php echo esc_html( $args['label'] ); ?></span>
				<?php endif; ?>
				<span class="elcft-captcha-question"><?php echo esc_html( $a . ' + ' . $b . ' = ?' ); ?></span>
			</label>

			<input
				id="<?php echo esc_attr( $uid ); ?>"
				class="elcft-captcha-input"
				name="captcha_answer"
				type="number"
				inputmode="numeric"
				autocomplete="off"
				min="0"
				max="99"
				step="1"
				placeholder="<?php echo esc_attr( $args['placeholder'] ); ?>"
				required
			>

			<input
				name="captcha_token"
				type="hidden"
				value="<?php echo esc_attr( $token ); ?>"
			>
		</div>
		<?php
		return wp_kses( ob_get_clean(), self::allowed_html() );
	}

	/**
	 * Create captcha token.
	 *
	 * @param mixed $form_id Value.
	 * @param mixed $a Value.
	 * @param mixed $b Value.
	 * @param mixed $expires Value.
	 */
	private static function create_captcha_token( $form_id, $a, $b, $expires ) {
		$payload = implode(
			'|',
			array(
				(int) $form_id,
				(int) $a,
				(int) $b,
				(int) $expires,
			)
		);

		$encoded   = self::token_encode( $payload );
		$signature = hash_hmac( 'sha256', $encoded, self::get_secret() );

		return $encoded . '.' . $signature;
	}

	/**
	 * Verify captcha token.
	 *
	 * @param mixed $token Value.
	 * @param mixed $answer Value.
	 * @param mixed $expected_form_id Value.
	 */
	private static function verify_captcha_token( $token, $answer, $expected_form_id ) {
		if ( ! is_string( $token ) || '' === $token || ! is_numeric( $answer ) ) {
			return false;
		}

		$parts = explode( '.', $token, 2 );
		if ( 2 !== count( $parts ) ) {
			return false;
		}

		list( $encoded, $signature ) = $parts;

		$expected_signature = hash_hmac( 'sha256', $encoded, self::get_secret() );
		if ( ! hash_equals( $expected_signature, $signature ) ) {
			return false;
		}

		$payload = self::token_decode( $encoded );
		if ( false === $payload ) {
			return false;
		}

		$values = explode( '|', $payload );
		if ( 4 !== count( $values ) ) {
			return false;
		}

		list( $form_id, $a, $b, $expires ) = array_map( 'intval', $values );

		if ( (int) $expected_form_id !== $form_id ) {
			return false;
		}

		if ( time() > $expires ) {
			return false;
		}

		return ( $a + $b ) === (int) $answer;
	}

	/**
	 * Form requires captcha.
	 *
	 * @param mixed $post Value.
	 */
	private static function form_requires_captcha( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return false;
		}

		if ( has_block( 'elcft/captcha', $post->post_content ) ) {
			return true;
		}

		return has_shortcode( $post->post_content, 'elcft_captcha' );
	}

	/**
	 * Standalone HMAC secret for CAPTCHA tokens.
	 *
	 * Stored as a network option on multisite so every site validates the same
	 * tokens, and never derived from WordPress auth salts.
	 *
	 * @return string
	 */
	private static function get_secret() {
		$secret = get_site_option( 'elcft_secret', '' );

		if ( ! is_string( $secret ) || strlen( $secret ) < 32 ) {
			$secret = bin2hex( random_bytes( 32 ) );
			update_site_option( 'elcft_secret', $secret );
		}

		return $secret;
	}

	/**
	 * Token encode.
	 *
	 * @param mixed $value Value.
	 */
	private static function token_encode( $value ) {
		return bin2hex( $value );
	}

	/**
	 * Token decode.
	 *
	 * @param mixed $value Value.
	 */
	private static function token_decode( $value ) {
		if ( '' === $value || 0 !== strlen( $value ) % 2 || ! ctype_xdigit( $value ) ) {
			return false;
		}

		return hex2bin( $value );
	}
	/**
	 * Submit shortcode.
	 *
	 * @param mixed $atts Value.
	 */
	public static function submit_shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'label' => __( 'Submit', 'effortless-custom-form-type' ),
				'class' => '',
			),
			$atts,
			'elcft_submit'
		);

		$class = 'elcft-submit';
		if ( $atts['class'] ) {
			$class .= ' ' . sanitize_html_class( $atts['class'] );
		}

		return wp_kses(
			'<button class="' . esc_attr( $class ) . '" type="submit"><span class="elcft-submit-text">' . esc_html( $atts['label'] ) . '</span><span aria-hidden="true"> →</span></button>',
			self::allowed_html()
		);
	}

	/**
	 * Add meta boxes.
	 */
	public static function add_meta_boxes() {
		add_meta_box( 'elcft_delivery', __( 'Form delivery', 'effortless-custom-form-type' ), array( __CLASS__, 'render_delivery_meta_box' ), self::POST_TYPE, 'side', 'default' );
		add_meta_box( 'elcft_messages', __( 'Messages and auto-reply', 'effortless-custom-form-type' ), array( __CLASS__, 'render_messages_meta_box' ), self::POST_TYPE, 'normal', 'default' );
		add_meta_box( 'elcft_usage', __( 'How to use', 'effortless-custom-form-type' ), array( __CLASS__, 'render_usage_meta_box' ), self::POST_TYPE, 'side', 'default' );
	}

	/**
	 * Per-form setting with a default.
	 *
	 * @param int    $form_id Form ID.
	 * @param string $key     Meta key without prefix.
	 * @param string $fallback Value when the meta does not exist.
	 * @return string
	 */
	public static function setting( $form_id, $key, $fallback = '' ) {
		if ( ! metadata_exists( 'post', $form_id, '_elcft_' . $key ) ) {
			return $fallback;
		}

		return (string) get_post_meta( $form_id, '_elcft_' . $key, true );
	}

	/**
	 * Delivery box: recipients, subject, entry storage.
	 *
	 * @param WP_Post $post Form.
	 */
	public static function render_delivery_meta_box( $post ) {
		wp_nonce_field( 'elcft_save_meta', 'elcft_meta_nonce' );

		$recipient = self::setting( $post->ID, 'recipient' );
		$subject   = self::setting( $post->ID, 'subject' );
		$store     = self::setting( $post->ID, 'store_entries', '1' );
		?>
		<p>
			<label for="elcft-recipient"><strong><?php esc_html_e( 'Recipient email', 'effortless-custom-form-type' ); ?></strong></label>
			<input type="text" class="widefat" id="elcft-recipient" name="elcft_recipient" value="<?php echo esc_attr( $recipient ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>">
		</p>
		<p class="description">
			<?php esc_html_e( 'Separate several addresses with commas. Leave empty to use this site’s administrator email.', 'effortless-custom-form-type' ); ?>
		</p>
		<p>
			<label for="elcft-subject"><strong><?php esc_html_e( 'Email subject', 'effortless-custom-form-type' ); ?></strong></label>
			<input type="text" class="widefat" id="elcft-subject" name="elcft_subject" value="<?php echo esc_attr( $subject ); ?>" placeholder="<?php esc_attr_e( 'New form submission', 'effortless-custom-form-type' ); ?>">
		</p>
		<p class="description">
			<?php esc_html_e( 'Field values can be inserted with {field_name}.', 'effortless-custom-form-type' ); ?>
		</p>
		<p>
			<label>
				<input type="checkbox" name="elcft_store_entries" value="1" <?php checked( '1', $store ); ?>>
				<?php esc_html_e( 'Save submissions in the database (Forms > Entries)', 'effortless-custom-form-type' ); ?>
			</label>
		</p>
		<?php if ( 'auto-draft' !== $post->post_status ) : ?>
			<p>
				<?php
				$entry_count = ELCFT_Entries::count_for_form( $post->ID );
				/* translators: %d: number of saved entries. */
				echo esc_html( sprintf( _n( '%d saved entry.', '%d saved entries.', $entry_count, 'effortless-custom-form-type' ), $entry_count ) );
				?>
				<a href="
				<?php
				echo esc_url(
					add_query_arg(
						array(
							'post_type'     => ELCFT_Entries::POST_TYPE,
							'elcft_form_id' => $post->ID,
						),
						admin_url( 'edit.php' )
					)
				);
				?>
							"><?php esc_html_e( 'View', 'effortless-custom-form-type' ); ?></a>
				|
				<a href="<?php echo esc_url( ELCFT_Entries::export_url( $post->ID ) ); ?>"><?php esc_html_e( 'Export CSV', 'effortless-custom-form-type' ); ?></a>
			</p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Messages box: success text, redirect, auto-reply.
	 *
	 * @param WP_Post $post Form.
	 */
	public static function render_messages_meta_box( $post ) {
		$success   = self::setting( $post->ID, 'success_message' );
		$redirect  = self::setting( $post->ID, 'redirect_url' );
		$reply     = self::setting( $post->ID, 'autoreply', '0' );
		$reply_sub = self::setting( $post->ID, 'autoreply_subject' );
		$reply_msg = self::setting( $post->ID, 'autoreply_body' );
		?>
		<p>
			<label for="elcft-success"><strong><?php esc_html_e( 'Success message', 'effortless-custom-form-type' ); ?></strong></label>
			<input type="text" class="widefat" id="elcft-success" name="elcft_success_message" value="<?php echo esc_attr( $success ); ?>" placeholder="<?php esc_attr_e( 'Thank you. Your submission was received.', 'effortless-custom-form-type' ); ?>">
		</p>
		<p>
			<label for="elcft-redirect"><strong><?php esc_html_e( 'Redirect after success (optional)', 'effortless-custom-form-type' ); ?></strong></label>
			<input type="url" class="widefat" id="elcft-redirect" name="elcft_redirect_url" value="<?php echo esc_attr( $redirect ); ?>" placeholder="https://">
		</p>
		<hr>
		<p>
			<label>
				<input type="checkbox" name="elcft_autoreply" value="1" <?php checked( '1', $reply ); ?>>
				<strong><?php esc_html_e( 'Send an auto-reply to the visitor', 'effortless-custom-form-type' ); ?></strong>
			</label>
		</p>
		<p class="description"><?php esc_html_e( 'Sent to the first Email field of the form, only when the visitor filled it in. Off by default.', 'effortless-custom-form-type' ); ?></p>
		<p>
			<label for="elcft-reply-subject"><strong><?php esc_html_e( 'Auto-reply subject', 'effortless-custom-form-type' ); ?></strong></label>
			<input type="text" class="widefat" id="elcft-reply-subject" name="elcft_autoreply_subject" value="<?php echo esc_attr( $reply_sub ); ?>">
		</p>
		<p>
			<label for="elcft-reply-body"><strong><?php esc_html_e( 'Auto-reply message', 'effortless-custom-form-type' ); ?></strong></label>
			<textarea class="widefat" rows="6" id="elcft-reply-body" name="elcft_autoreply_body"><?php echo esc_textarea( $reply_msg ); ?></textarea>
		</p>
		<p class="description"><?php esc_html_e( 'Placeholders: {field_name} for any field key, {all_fields} for a summary of the submission, {form} and {site}.', 'effortless-custom-form-type' ); ?></p>
		<?php
	}

	/**
	 * Usage help box.
	 *
	 * @param WP_Post $post Form.
	 */
	public static function render_usage_meta_box( $post ) {
		$slug = $post->post_name ? $post->post_name : sanitize_title( $post->post_title );
		?>
		<p><strong><?php esc_html_e( 'Gutenberg:', 'effortless-custom-form-type' ); ?></strong></p>
		<p><?php esc_html_e( 'Insert the “EffortLess Form” block on a page and choose this form.', 'effortless-custom-form-type' ); ?></p>
		<p><?php esc_html_e( 'Inside this form post, add Form Field blocks (text, email, phone, message, choices, file upload and more), then a Submit Button. An Arithmetic CAPTCHA block is optional.', 'effortless-custom-form-type' ); ?></p>
		<hr>
		<p><strong><?php esc_html_e( 'Shortcode fallback:', 'effortless-custom-form-type' ); ?></strong></p>
		<code>[elcft_form slug="<?php echo esc_attr( $slug ); ?>"]</code>
		<?php
	}

	/**
	 * Save the form settings.
	 *
	 * @param int $post_id Form ID.
	 */
	public static function save_form_meta( $post_id ) {
		if ( ! isset( $_POST['elcft_meta_nonce'] ) ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST['elcft_meta_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'elcft_save_meta' ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$recipients = array();
		if ( isset( $_POST['elcft_recipient'] ) ) {
			foreach ( explode( ',', sanitize_text_field( wp_unslash( $_POST['elcft_recipient'] ) ) ) as $address ) {
				$address = sanitize_email( trim( $address ) );
				if ( is_email( $address ) ) {
					$recipients[] = $address;
				}
			}
		}

		update_post_meta( $post_id, '_elcft_recipient', implode( ', ', $recipients ) );
		update_post_meta( $post_id, '_elcft_subject', isset( $_POST['elcft_subject'] ) ? sanitize_text_field( wp_unslash( $_POST['elcft_subject'] ) ) : '' );
		update_post_meta( $post_id, '_elcft_success_message', isset( $_POST['elcft_success_message'] ) ? sanitize_text_field( wp_unslash( $_POST['elcft_success_message'] ) ) : '' );
		update_post_meta( $post_id, '_elcft_redirect_url', isset( $_POST['elcft_redirect_url'] ) ? esc_url_raw( wp_unslash( $_POST['elcft_redirect_url'] ), array( 'http', 'https' ) ) : '' );
		update_post_meta( $post_id, '_elcft_store_entries', isset( $_POST['elcft_store_entries'] ) ? '1' : '0' );
		update_post_meta( $post_id, '_elcft_autoreply', isset( $_POST['elcft_autoreply'] ) ? '1' : '0' );
		update_post_meta( $post_id, '_elcft_autoreply_subject', isset( $_POST['elcft_autoreply_subject'] ) ? sanitize_text_field( wp_unslash( $_POST['elcft_autoreply_subject'] ) ) : '' );
		update_post_meta( $post_id, '_elcft_autoreply_body', isset( $_POST['elcft_autoreply_body'] ) ? sanitize_textarea_field( wp_unslash( $_POST['elcft_autoreply_body'] ) ) : '' );
	}

	/**
	 * Send a JSON error response.
	 *
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 * @param array  $errors  Field errors.
	 */
	private static function fail( $message, $status = 400, $errors = array() ) {
		wp_send_json_error(
			array(
				'message' => $message,
				'errors'  => $errors,
			),
			$status
		);
	}

	/**
	 * Replace {placeholders} with submitted values.
	 *
	 * @param string  $text   Template.
	 * @param array   $values Validated values (key => array( field, value )).
	 * @param WP_Post $form   Form post.
	 * @param string  $summary Plain text summary for {all_fields}.
	 * @return string
	 */
	private static function fill_template( $text, $values, $form, $summary ) {
		$map = array(
			'{form}'       => $form->post_title,
			'{site}'       => get_bloginfo( 'name' ),
			'{all_fields}' => $summary,
		);

		foreach ( $values as $key => $pair ) {
			$map[ '{' . $key . '}' ] = ELCFT_Fields::display( $pair[0], $pair[1] );
		}

		return strtr( $text, $map );
	}

	/**
	 * Handle an AJAX submission.
	 */
	public static function handle_submit() {
		if ( empty( $_POST ) && ! empty( $_SERVER['CONTENT_LENGTH'] ) ) {
			// PHP drops the whole body when it exceeds post_max_size.
			self::fail( __( 'The upload is too large. Please send a smaller file.', 'effortless-custom-form-type' ), 413 );
		}

		$form_id = isset( $_POST['form_id'] ) ? absint( $_POST['form_id'] ) : 0;
		$post    = $form_id ? get_post( $form_id ) : null;

		if ( ! $post || self::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
			self::fail( __( 'Form not found.', 'effortless-custom-form-type' ), 404 );
		}

		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE . $form_id ) ) {
			self::fail( __( 'Security check failed. Please refresh the page.', 'effortless-custom-form-type' ), 403 );
		}

		$success = self::setting( $form_id, 'success_message' );
		if ( '' === $success ) {
			$success = __( 'Thank you. Your submission was received.', 'effortless-custom-form-type' );
		}

		$website = isset( $_POST['website'] ) ? sanitize_text_field( wp_unslash( $_POST['website'] ) ) : '';
		if ( '' !== $website ) {
			wp_send_json_success( array( 'message' => $success ) );
		}

		$captcha_token = '';
		if ( self::form_requires_captcha( $post ) ) {
			$captcha_token  = isset( $_POST['captcha_token'] ) ? sanitize_text_field( wp_unslash( $_POST['captcha_token'] ) ) : '';
			$captcha_answer = isset( $_POST['captcha_answer'] ) ? sanitize_text_field( wp_unslash( $_POST['captcha_answer'] ) ) : '';

			if ( get_transient( 'elcft_cap_' . md5( $captcha_token ) ) || ! self::verify_captcha_token( $captcha_token, $captcha_answer, $form_id ) ) {
				self::fail( __( 'The security answer is incorrect. Please try again.', 'effortless-custom-form-type' ) );
			}
		}

		$schema = ELCFT_Fields::schema( $post );
		if ( ! $schema ) {
			self::fail( __( 'This form has no fields.', 'effortless-custom-form-type' ), 400 );
		}

		$posted = array();
		if ( isset( $_POST['elcft_fields'] ) && is_array( $_POST['elcft_fields'] ) ) {
			$posted = map_deep( wp_unslash( $_POST['elcft_fields'] ), 'sanitize_textarea_field' );
		}
		if ( ! isset( $posted['email'] ) && isset( $_POST['email'] ) ) {
			$posted['email'] = sanitize_email( wp_unslash( $_POST['email'] ) );
		}

		// Uploads, reshaped from $_FILES['elcft_files'] into key => file array. The request nonce was verified above.
		$files = array();
		if ( isset( $_FILES['elcft_files']['name'] ) && is_array( $_FILES['elcft_files']['name'] ) ) {
			$upload = $_FILES['elcft_files']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each member is sanitized or checked below; tmp_name is verified with is_uploaded_file() before use.

			foreach ( array_keys( $upload['name'] ) as $file_key ) {
				$files[ sanitize_key( $file_key ) ] = array(
					'name'     => isset( $upload['name'][ $file_key ] ) ? sanitize_file_name( wp_unslash( $upload['name'][ $file_key ] ) ) : '',
					'type'     => isset( $upload['type'][ $file_key ] ) ? sanitize_mime_type( wp_unslash( $upload['type'][ $file_key ] ) ) : '',
					'tmp_name' => isset( $upload['tmp_name'][ $file_key ] ) ? (string) $upload['tmp_name'][ $file_key ] : '',
					'error'    => isset( $upload['error'][ $file_key ] ) ? (int) $upload['error'][ $file_key ] : UPLOAD_ERR_NO_FILE,
					'size'     => isset( $upload['size'][ $file_key ] ) ? (int) $upload['size'][ $file_key ] : 0,
				);
			}
		}

		list( $values, $errors ) = ELCFT_Fields::validate( $schema, $posted, $files );

		if ( $errors ) {
			self::fail( reset( $errors ), 400, $errors );
		}

		// Rate limits: identical resubmission and bursts from one address.
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		/**
		 * Filters the address used for rate limiting. Sites behind a reverse proxy can return the real visitor address.
		 *
		 * @param string $ip Address from REMOTE_ADDR.
		 */
		$ip       = (string) apply_filters( 'elcft_client_ip', $ip );
		$rate_key = 'elcft_' . md5( $form_id . '|' . $ip . '|' . wp_json_encode( $posted ) );
		$burst    = 'elcft_b_' . md5( $form_id . '|' . $ip );
		$count    = (int) get_transient( $burst );

		/**
		 * Filters how many submissions one IP address may send to a form in 10 minutes.
		 *
		 * @param int $limit Default 10.
		 */
		if ( get_transient( $rate_key ) || $count >= (int) apply_filters( 'elcft_burst_limit', 10 ) ) {
			self::fail( __( 'Please wait a moment before submitting again.', 'effortless-custom-form-type' ), 429 );
		}

		set_transient( $rate_key, 1, MINUTE_IN_SECONDS );
		set_transient( $burst, $count + 1, 10 * MINUTE_IN_SECONDS );

		// Move uploads only after everything else validated.
		$stored_files = array();
		foreach ( $values as $key => $pair ) {
			if ( 'file' !== $pair[0]['type'] ) {
				continue;
			}

			$stored = ELCFT_Fields::store_file( $pair[1] );

			if ( is_wp_error( $stored ) ) {
				foreach ( $stored_files as $done ) {
					wp_delete_file( $done['file'] );
				}
				delete_transient( $rate_key );
				self::fail( $stored->get_error_message(), 400, array( $key => $stored->get_error_message() ) );
			}

			$values[ $key ][1] = $stored;
			$stored_files[]    = $stored;
		}

		$rows      = array();
		$summary   = '';
		$submitter = '';
		$reply_to  = '';
		foreach ( $values as $key => $pair ) {
			list( $field, $value ) = $pair;

			$text  = ELCFT_Fields::display( $field, $value );
			$label = ELCFT_Fields::label( $field );
			$row   = array(
				'key'   => $key,
				'label' => $label,
				'type'  => $field['type'],
				'value' => $text,
			);

			if ( 'file' === $field['type'] ) {
				$row['filename'] = $value['name'];
				$row['path']     = $value['file'];
			}

			if ( 'email' === $field['type'] && '' === $submitter ) {
				$submitter = $text;
				$reply_to  = $text;
			}

			$rows[]   = $row;
			$summary .= $label . ': ' . str_replace( "\n", "\n  ", $text ) . "\n";
		}

		$source_url = isset( $_POST['source_url'] ) ? esc_url_raw( wp_unslash( $_POST['source_url'] ) ) : '';

		$recipients = array();
		foreach ( explode( ',', self::setting( $form_id, 'recipient' ) ) as $address ) {
			$address = sanitize_email( trim( $address ) );
			if ( is_email( $address ) ) {
				$recipients[] = $address;
			}
		}
		if ( ! $recipients ) {
			$recipients[] = sanitize_email( get_option( 'admin_email' ) );
		}

		$subject = trim( self::setting( $form_id, 'subject' ) );
		if ( '' === $subject ) {
			/* translators: %s: form title */
			$subject = sprintf( __( 'New form submission: %s', 'effortless-custom-form-type' ), $post->post_title );
		}
		$subject = trim( preg_replace( '/\s+/', ' ', self::fill_template( $subject, $values, $post, $summary ) ) );

		/* translators: %s: site name. */
		$body = sprintf( __( "New submission from %s\n\n", 'effortless-custom-form-type' ), get_bloginfo( 'name' ) );
		/* translators: %s: form title. */
		$body .= sprintf( __( "Form: %s\n\n", 'effortless-custom-form-type' ), $post->post_title );
		$body .= $summary . "\n";
		/* translators: %s: locale code. */
		$body .= sprintf( __( "Language: %s\n", 'effortless-custom-form-type' ), determine_locale() );
		/* translators: %d: site ID. */
		$body .= sprintf( __( "Site ID: %d\n", 'effortless-custom-form-type' ), get_current_blog_id() );
		/* translators: %s: site URL. */
		$body .= sprintf( __( "Site: %s\n", 'effortless-custom-form-type' ), home_url( '/' ) );
		if ( $source_url ) {
			/* translators: %s: page URL. */
			$body .= sprintf( __( "Source: %s\n", 'effortless-custom-form-type' ), $source_url );
		}
		/* translators: %s: date and time. */
		$body .= sprintf( __( "Date: %s\n", 'effortless-custom-form-type' ), current_time( 'mysql' ) );

		$headers = array( 'Content-Type: text/plain; charset=UTF-8' );
		if ( is_email( $reply_to ) ) {
			$headers[] = 'Reply-To: ' . $reply_to;
		}

		/**
		 * Filters the outgoing form email before wp_mail().
		 *
		 * @param array   $mail  to, subject, body, headers.
		 * @param WP_Post $post  Form post.
		 * @param string  $email First email field value (may be empty).
		 */
		$mail = apply_filters(
			'elcft_mail',
			array(
				'to'      => $recipients,
				'subject' => $subject,
				'body'    => $body,
				'headers' => $headers,
			),
			$post,
			$submitter
		);

		$entry_id = 0;
		if ( '1' === self::setting( $form_id, 'store_entries', '1' ) ) {
			$entry_id = ELCFT_Entries::create( $post, $rows, $submitter, $source_url );
		}

		$sent = wp_mail( $mail['to'], $mail['subject'], $mail['body'], $mail['headers'] );

		if ( ! $sent ) {
			if ( $entry_id ) {
				update_post_meta( $entry_id, '_elcft_mail_failed', '1' );
			} else {
				foreach ( $stored_files as $done ) {
					wp_delete_file( $done['file'] );
				}
				delete_transient( $rate_key );
				self::fail( __( 'The message could not be sent. Please try again.', 'effortless-custom-form-type' ), 500 );
			}
		}

		if ( '1' === self::setting( $form_id, 'autoreply', '0' ) && is_email( $submitter ) ) {
			$reply_subject = trim( self::setting( $form_id, 'autoreply_subject' ) );
			$reply_body    = self::setting( $form_id, 'autoreply_body' );

			if ( '' !== $reply_body ) {
				if ( '' === $reply_subject ) {
					/* translators: %s: form title. */
					$reply_subject = sprintf( __( 'We received your message: %s', 'effortless-custom-form-type' ), $post->post_title );
				}

				wp_mail(
					$submitter,
					trim( preg_replace( '/\s+/', ' ', self::fill_template( $reply_subject, $values, $post, $summary ) ) ),
					self::fill_template( $reply_body, $values, $post, $summary ),
					array( 'Content-Type: text/plain; charset=UTF-8' )
				);
			}
		}

		if ( isset( $captcha_token ) && '' !== $captcha_token ) {
			// A solved CAPTCHA works once, so one answer cannot be replayed for many submissions.
			set_transient( 'elcft_cap_' . md5( $captcha_token ), 1, 12 * HOUR_IN_SECONDS );
		}

		do_action( 'elcft_submission_sent', $post, $submitter, $rows, $entry_id );

		$response = array( 'message' => $success );
		$redirect = self::setting( $form_id, 'redirect_url' );
		if ( '' !== $redirect ) {
			$response['redirect'] = esc_url_raw( $redirect, array( 'http', 'https' ) );
		}

		wp_send_json_success( $response );
	}

	/**
	 * Columns.
	 *
	 * @param mixed $columns Value.
	 */
	public static function columns( $columns ) {
		$columns['elcft_shortcode'] = __( 'Fallback shortcode', 'effortless-custom-form-type' );
		return $columns;
	}

	/**
	 * Column content.
	 *
	 * @param mixed $column Value.
	 * @param mixed $post_id Value.
	 */
	public static function column_content( $column, $post_id ) {
		if ( 'elcft_shortcode' !== $column ) {
			return;
		}

		$post = get_post( $post_id );
		if ( ! $post ) {
			return;
		}

		echo '<code>[elcft_form slug="' . esc_html( $post->post_name ) . '"]</code>';
	}

	/**
	 * Maybe upgrade.
	 */
	public static function maybe_upgrade() {
		$installed = (string) get_option( 'elcft_version', '0.1.0' );

		if ( version_compare( $installed, self::VERSION, '>=' ) ) {
			return;
		}

		if ( version_compare( $installed, '0.2.0', '<' ) ) {
			$post = get_page_by_path( 'early-access-form', OBJECT, self::POST_TYPE );

			if ( $post && false !== strpos( $post->post_content, '[elcft_email' ) ) {
				$old = <<<'HTML'
<!-- wp:shortcode -->
[elcft_email label="Email address" placeholder="you@example.com"]
<!-- /wp:shortcode -->

<!-- wp:shortcode -->
[elcft_submit label="SUBMIT"]
<!-- /wp:shortcode -->
HTML;

				$new = <<<'HTML'
<!-- wp:elcft/field-row -->
<div class="wp-block-elcft-field-row elcft-email-row">
<!-- wp:elcft/email-field -->
<div class="wp-block-elcft-email-field elcft-email-field"><input name="email" type="email" autocomplete="email" placeholder="you@example.com" aria-label="Email address" required></div>
<!-- /wp:elcft/email-field -->

<!-- wp:elcft/submit-button -->
<div class="wp-block-elcft-submit-button elcft-submit-wrap"><button class="elcft-submit" type="submit"><span class="elcft-submit-text">SUBMIT</span><span aria-hidden="true"> →</span></button></div>
<!-- /wp:elcft/submit-button -->
</div>
<!-- /wp:elcft/field-row -->
HTML;

				$updated = str_replace( $old, $new, $post->post_content );

				if ( $updated !== $post->post_content ) {
					wp_update_post(
						array(
							'ID'           => $post->ID,
							'post_content' => $updated,
						)
					);
				}
			}
		}

		if ( version_compare( $installed, '0.3.0', '<' ) ) {
			$post = get_page_by_path( 'early-access-form', OBJECT, self::POST_TYPE );

			if ( $post
				&& ! has_block( 'elcft/captcha', $post->post_content )
				&& ! has_shortcode( $post->post_content, 'elcft_captcha' )
			) {
				$captcha = <<<'HTML'

<!-- wp:elcft/captcha {"label":"Security check","placeholder":"Answer"} /-->
HTML;

				$needle = '<!-- wp:paragraph {"className":"elcft-privacy"} -->';

				if ( false !== strpos( $post->post_content, $needle ) ) {
					$updated = str_replace( $needle, $captcha . "\n\n" . $needle, $post->post_content );
				} else {
					$updated = $post->post_content . $captcha;
				}

				wp_update_post(
					array(
						'ID'           => $post->ID,
						'post_content' => $updated,
					)
				);
			}
		}

		if ( version_compare( $installed, '0.5.2', '<' ) ) {
			self::migrate_prefixes();
		}

		if ( version_compare( $installed, '0.5.8', '<' ) ) {
			delete_post_meta_by_key( '_elcft_custom_css' );
		}

		update_option( 'elcft_version', self::VERSION, true );
	}

	/**
	 * Rename the pre-0.5.2 unprefixed shortcodes, block names and CSS classes in stored content.
	 *
	 * Runs once per site. Content is rewritten directly in the database so the
	 * modified date, revisions and KSES filters of the current visitor do not
	 * interfere with a data rename.
	 */
	private static function migrate_prefixes() {
		$post_types = array_values( array_diff( get_post_types(), array( 'revision', 'nav_menu_item', 'customize_changeset', 'oembed_cache', 'user_request' ) ) );

		// Forms first, found by post type so that the result never depends on a text search.
		$form_ids = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'suppress_filters' => false,
			)
		);

		foreach ( $form_ids as $form_id ) {
			self::rename_in_post( (int) $form_id );
		}

		// Every other post that mentions an old name. IDs are collected first: renaming changes
		// which posts match, so paging while rewriting would skip posts.
		$found = array();

		foreach ( array( 'effortless', 'honeyedge' ) as $term ) {
			for ( $round = 0; $round < 200; $round++ ) {
				$query = new WP_Query(
					array(
						'post_type'              => $post_types,
						'post_status'            => array( 'publish', 'future', 'draft', 'pending', 'private', 'trash' ),
						's'                      => $term,
						'posts_per_page'         => 50,
						'paged'                  => $round + 1,
						'orderby'                => 'ID',
						'order'                  => 'ASC',
						'fields'                 => 'ids',
						'no_found_rows'          => true,
						'update_post_meta_cache' => false,
						'update_post_term_cache' => false,
					)
				);

				$found = array_merge( $found, $query->posts );

				if ( count( $query->posts ) < 50 ) {
					break;
				}
			}
		}

		foreach ( array_unique( array_map( 'intval', $found ) ) as $post_id ) {
			self::rename_in_post( $post_id );
		}
	}

	/**
	 * Rewrite the old shortcode, block and class names in one post.
	 *
	 * @param int $post_id Post ID.
	 */
	private static function rename_in_post( $post_id ) {
		global $wpdb;

		clean_post_cache( $post_id );
		$post = get_post( $post_id );

		if ( ! $post ) {
			return;
		}

		$content = strtr(
			$post->post_content,
			array(
				'wp:effortless/'       => 'wp:elcft/',
				'wp-block-effortless-' => 'wp-block-elcft-',
				'[effortless_'         => '[elcft_',
				'[/effortless_'        => '[/elcft_',
				'[honeyedge_'          => '[elcft_',
				'[/honeyedge_'         => '[/elcft_',
			)
		);

		if ( self::POST_TYPE === $post->post_type ) {
			$content = preg_replace( '/(?<![\w-])he-(?=[a-z])/', 'elcft-', $content );
		}

		if ( $content !== $post->post_content ) {
			$wpdb->update( $wpdb->posts, array( 'post_content' => $content ), array( 'ID' => $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time rename of stored content.
			clean_post_cache( $post_id );
		}
	}

	/**
	 * Activate.
	 *
	 * @param mixed $network_wide Value.
	 */
	public static function activate( $network_wide ) {
		if ( is_multisite() && $network_wide ) {
			$sites = get_sites( array( 'fields' => 'ids' ) );
			foreach ( $sites as $site_id ) {
				switch_to_blog( $site_id );
				self::register_post_type();
				self::maybe_create_default_form();
				update_option( 'elcft_version', self::VERSION, true );
				restore_current_blog();
			}
			return;
		}

		self::register_post_type();
		self::maybe_create_default_form();
		update_option( 'elcft_version', self::VERSION, true );
	}

	/**
	 * Maybe create default form.
	 */
	private static function maybe_create_default_form() {
		$existing = get_page_by_path( 'early-access-form', OBJECT, self::POST_TYPE );
		if ( $existing ) {
			return;
		}

		$content = <<<'HTML'
<!-- wp:paragraph {"className":"elcft-popup-label"} -->
<p class="elcft-popup-label">EARLY ACCESS</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":2} -->
<h2 class="wp-block-heading">Stay informed.<br><span>Join the list.</span></h2>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"elcft-popup-intro"} -->
<p class="elcft-popup-intro">Be the first to receive important updates.</p>
<!-- /wp:paragraph -->

<!-- wp:elcft/field-row -->
<div class="wp-block-elcft-field-row elcft-email-row">
<!-- wp:elcft/email-field -->
<div class="wp-block-elcft-email-field elcft-email-field"><input name="email" type="email" autocomplete="email" placeholder="you@example.com" aria-label="Email address" required></div>
<!-- /wp:elcft/email-field -->

<!-- wp:elcft/submit-button -->
<div class="wp-block-elcft-submit-button elcft-submit-wrap"><button class="elcft-submit" type="submit"><span class="elcft-submit-text">SUBMIT</span><span aria-hidden="true"> →</span></button></div>
<!-- /wp:elcft/submit-button -->
</div>
<!-- /wp:elcft/field-row -->

<!-- wp:elcft/captcha {"label":"Security check","placeholder":"Answer"} /-->

<!-- wp:paragraph {"className":"elcft-privacy"} -->
<p class="elcft-privacy">No spam. Unsubscribe anytime.</p>
<!-- /wp:paragraph -->
HTML;

		wp_insert_post(
			array(
				'post_type'    => self::POST_TYPE,
				'post_status'  => 'publish',
				'post_title'   => 'Early Access Form',
				'post_name'    => 'early-access-form',
				'post_excerpt' => 'SUBMIT',
				'post_content' => $content,
			)
		);
	}

	/**
	 * Current url.
	 */
	private static function current_url() {
		$scheme = is_ssl() ? 'https://' : 'http://';
		$host   = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
		$uri    = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		return $host ? $scheme . $host . $uri : home_url( '/' );
	}
}
