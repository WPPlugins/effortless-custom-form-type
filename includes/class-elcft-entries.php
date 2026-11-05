<?php
/**
 * Stored submissions: post type, admin screens, CSV export and privacy tools.
 *
 * @package ELCFT_Custom_Form_Type
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Entries (submissions saved in the database).
 */
final class ELCFT_Entries {

	const POST_TYPE = 'elcft_entry';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_post_type' ), 10 );
		add_action( 'add_meta_boxes_' . self::POST_TYPE, array( __CLASS__, 'add_meta_boxes' ) );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( __CLASS__, 'column_content' ), 10, 2 );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_filter( 'bulk_actions-edit-' . self::POST_TYPE, array( __CLASS__, 'bulk_actions' ) );
		add_action( 'restrict_manage_posts', array( __CLASS__, 'filter_dropdown' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'filter_query' ) );
		add_action( 'admin_post_elcft_export', array( __CLASS__, 'export_csv' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'delete_files' ), 10, 2 );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
	}

	/**
	 * Remove uploaded files when an entry is deleted.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public static function delete_files( $post_id, $post ) {
		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return;
		}

		foreach ( (array) get_post_meta( $post_id, '_elcft_data', true ) as $row ) {
			if ( ! empty( $row['path'] ) && is_string( $row['path'] ) ) {
				wp_delete_file( $row['path'] );
			}
		}
	}

	/**
	 * Register the entry post type. Only administrators can see it.
	 */
	public static function register_post_type() {
		$cap = 'manage_options';

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Entries', 'effortless-custom-form-type' ),
					'singular_name' => __( 'Entry', 'effortless-custom-form-type' ),
					'edit_item'     => __( 'Entry', 'effortless-custom-form-type' ),
					'search_items'  => __( 'Search entries', 'effortless-custom-form-type' ),
					'not_found'     => __( 'No entries found.', 'effortless-custom-form-type' ),
					'menu_name'     => __( 'Entries', 'effortless-custom-form-type' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => 'edit.php?post_type=' . ELCFT_Custom_Form_Type::POST_TYPE,
				'show_in_rest'        => false,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'title' ),
				'capability_type'     => array( 'elcft_entry', 'elcft_entries' ),
				'capabilities'        => array(
					'edit_post'              => $cap,
					'read_post'              => $cap,
					'delete_post'            => $cap,
					'edit_posts'             => $cap,
					'edit_others_posts'      => $cap,
					'delete_posts'           => $cap,
					'delete_others_posts'    => $cap,
					'delete_private_posts'   => $cap,
					'delete_published_posts' => $cap,
					'publish_posts'          => $cap,
					'read_private_posts'     => $cap,
					'create_posts'           => 'do_not_allow',
				),
				'map_meta_cap'        => false,
			)
		);
	}

	/**
	 * Save a submission.
	 *
	 * @param WP_Post $form    Form post.
	 * @param array   $rows    List of array( key, label, type, value ).
	 * @param string  $email   Submitter email (first email field), may be empty.
	 * @param string  $source  Page the form was sent from.
	 * @return int Entry ID or 0.
	 */
	public static function create( $form, $rows, $email, $source ) {
		$id = wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => sprintf( '%s — %s', $form->post_title, current_time( 'Y-m-d H:i' ) ),
			),
			true
		);

		if ( is_wp_error( $id ) || ! $id ) {
			return 0;
		}

		update_post_meta( $id, '_elcft_form_id', (int) $form->ID );
		update_post_meta( $id, '_elcft_data', wp_slash( $rows ) );
		update_post_meta( $id, '_elcft_email', strtolower( $email ) );
		update_post_meta( $id, '_elcft_source', esc_url_raw( $source ) );
		update_post_meta( $id, '_elcft_locale', determine_locale() );

		return (int) $id;
	}

	/**
	 * Meta boxes of the entry screen.
	 */
	public static function add_meta_boxes() {
		remove_meta_box( 'submitdiv', self::POST_TYPE, 'side' );
		add_meta_box( 'elcft_entry_data', __( 'Submission', 'effortless-custom-form-type' ), array( __CLASS__, 'render_entry' ), self::POST_TYPE, 'normal', 'high' );
		add_meta_box( 'elcft_entry_actions', __( 'Actions', 'effortless-custom-form-type' ), array( __CLASS__, 'render_actions' ), self::POST_TYPE, 'side', 'high' );
	}

	/**
	 * Delete link box.
	 *
	 * @param WP_Post $post Entry.
	 */
	public static function render_actions( $post ) {
		if ( current_user_can( 'delete_post', $post->ID ) ) {
			printf(
				'<a class="submitdelete deletion" href="%s">%s</a>',
				esc_url( get_delete_post_link( $post->ID, '', true ) ),
				esc_html__( 'Delete permanently', 'effortless-custom-form-type' )
			);
		}
	}

	/**
	 * Show the submitted values.
	 *
	 * @param WP_Post $post Entry.
	 */
	public static function render_entry( $post ) {
		$rows = get_post_meta( $post->ID, '_elcft_data', true );
		$form = get_post( (int) get_post_meta( $post->ID, '_elcft_form_id', true ) );

		echo '<table class="widefat striped"><tbody>';
		printf( '<tr><th scope="row">%s</th><td>%s</td></tr>', esc_html__( 'Form', 'effortless-custom-form-type' ), esc_html( $form ? $form->post_title : '—' ) );
		printf( '<tr><th scope="row">%s</th><td>%s</td></tr>', esc_html__( 'Date', 'effortless-custom-form-type' ), esc_html( get_the_date( 'Y-m-d H:i', $post ) ) );

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$value = isset( $row['value'] ) ? (string) $row['value'] : '';
			$cell  = ( isset( $row['type'] ) && 'file' === $row['type'] && '' !== $value )
				? '<a href="' . esc_url( $value ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( isset( $row['filename'] ) ? $row['filename'] : $value ) . '</a>'
				: nl2br( esc_html( $value ) );

			echo '<tr><th scope="row">' . esc_html( isset( $row['label'] ) ? $row['label'] : '' ) . '</th><td>' . wp_kses(
				$cell,
				array(
					'a'  => array(
						'href'   => true,
						'target' => true,
						'rel'    => true,
					),
					'br' => array(),
				)
			) . '</td></tr>';
		}

		$source = (string) get_post_meta( $post->ID, '_elcft_source', true );

		if ( '' !== $source ) {
			printf( '<tr><th scope="row">%s</th><td>%s</td></tr>', esc_html__( 'Sent from', 'effortless-custom-form-type' ), esc_html( $source ) );
		}

		if ( get_post_meta( $post->ID, '_elcft_mail_failed', true ) ) {
			printf( '<tr><th scope="row">%s</th><td>%s</td></tr>', esc_html__( 'Notification email', 'effortless-custom-form-type' ), esc_html__( 'Could not be sent. The entry was saved.', 'effortless-custom-form-type' ) );
		}

		echo '</tbody></table>';
	}

	/**
	 * List table columns.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function columns( $columns ) {
		return array(
			'cb'          => isset( $columns['cb'] ) ? $columns['cb'] : '',
			'title'       => __( 'Entry', 'effortless-custom-form-type' ),
			'elcft_form'  => __( 'Form', 'effortless-custom-form-type' ),
			'elcft_email' => __( 'Email', 'effortless-custom-form-type' ),
			'date'        => __( 'Date', 'effortless-custom-form-type' ),
		);
	}

	/**
	 * List table cells.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Entry ID.
	 */
	public static function column_content( $column, $post_id ) {
		if ( 'elcft_form' === $column ) {
			$form = get_post( (int) get_post_meta( $post_id, '_elcft_form_id', true ) );
			echo esc_html( $form ? $form->post_title : '—' );
		} elseif ( 'elcft_email' === $column ) {
			echo esc_html( (string) get_post_meta( $post_id, '_elcft_email', true ) );
		}
	}

	/**
	 * Remove quick edit and view row actions.
	 *
	 * @param array   $actions Actions.
	 * @param WP_Post $post    Post.
	 * @return array
	 */
	public static function row_actions( $actions, $post ) {
		if ( self::POST_TYPE === $post->post_type ) {
			unset( $actions['inline hide-if-no-js'], $actions['view'] );
		}

		return $actions;
	}

	/**
	 * Only deleting makes sense in bulk.
	 *
	 * @param array $actions Bulk actions.
	 * @return array
	 */
	public static function bulk_actions( $actions ) {
		unset( $actions['edit'] );
		return $actions;
	}

	/**
	 * Form filter above the list, plus the export link.
	 *
	 * @param string $post_type Current post type.
	 */
	public static function filter_dropdown( $post_type ) {
		if ( self::POST_TYPE !== $post_type ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
		$current = isset( $_GET['elcft_form_id'] ) ? absint( $_GET['elcft_form_id'] ) : 0;
		$forms   = get_posts(
			array(
				'post_type'        => ELCFT_Custom_Form_Type::POST_TYPE,
				'post_status'      => array( 'publish', 'draft', 'private', 'pending' ),
				'posts_per_page'   => 100,
				'orderby'          => 'title',
				'order'            => 'ASC',
				'suppress_filters' => false,
			)
		);

		echo '<label class="screen-reader-text" for="elcft_form_id">' . esc_html__( 'Filter by form', 'effortless-custom-form-type' ) . '</label>';
		echo '<select name="elcft_form_id" id="elcft_form_id"><option value="0">' . esc_html__( 'All forms', 'effortless-custom-form-type' ) . '</option>';

		foreach ( $forms as $form ) {
			printf( '<option value="%d"%s>%s</option>', (int) $form->ID, selected( $current, $form->ID, false ), esc_html( $form->post_title ) );
		}

		echo '</select>';

		if ( $current ) {
			printf( ' <a class="button" href="%s">%s</a>', esc_url( self::export_url( $current ) ), esc_html__( 'Export CSV', 'effortless-custom-form-type' ) );
		}
	}

	/**
	 * Apply the form filter.
	 *
	 * @param WP_Query $query Query.
	 */
	public static function filter_query( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() || self::POST_TYPE !== $query->get( 'post_type' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
		$form_id = isset( $_GET['elcft_form_id'] ) ? absint( $_GET['elcft_form_id'] ) : 0;

		if ( $form_id ) {
			$query->set(
				'meta_query', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin-only filter on one meta key.
				array(
					array(
						'key'   => '_elcft_form_id',
						'value' => $form_id,
					),
				)
			);
		}
	}

	/**
	 * URL of the CSV export for a form.
	 *
	 * @param int $form_id Form ID.
	 * @return string
	 */
	public static function export_url( $form_id ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action'  => 'elcft_export',
					'form_id' => (int) $form_id,
				),
				admin_url( 'admin-post.php' )
			),
			'elcft_export_' . (int) $form_id
		);
	}

	/**
	 * Number of entries of a form.
	 *
	 * @param int $form_id Form ID.
	 * @return int
	 */
	public static function count_for_form( $form_id ) {
		$query = new WP_Query(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => '_elcft_form_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Count of one form's entries.
				'meta_value'     => (int) $form_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Count of one form's entries.
			)
		);

		return (int) $query->found_posts;
	}

	/**
	 * Stream the entries of a form as CSV.
	 */
	public static function export_csv() {
		$form_id = isset( $_GET['form_id'] ) ? absint( $_GET['form_id'] ) : 0;

		check_admin_referer( 'elcft_export_' . $form_id );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to export entries.', 'effortless-custom-form-type' ), '', array( 'response' => 403 ) );
		}

		$page    = 1;
		$columns = array();
		$rows    = array();

		do {
			$query = new WP_Query(
				array(
					'post_type'      => self::POST_TYPE,
					'post_status'    => 'publish',
					'posts_per_page' => 100,
					'paged'          => $page,
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'meta_key'       => '_elcft_form_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Export of one form's entries.
					'meta_value'     => $form_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Export of one form's entries.
				)
			);

			$fetched = count( $query->posts );

			foreach ( $query->posts as $entry_id ) {
				$data = get_post_meta( $entry_id, '_elcft_data', true );
				$row  = array(
					'Date' => get_the_date( 'Y-m-d H:i:s', $entry_id ),
				);

				foreach ( is_array( $data ) ? $data : array() as $item ) {
					$label         = isset( $item['label'] ) ? (string) $item['label'] : '';
					$row[ $label ] = isset( $item['value'] ) ? (string) $item['value'] : '';
				}

				foreach ( array_keys( $row ) as $label ) {
					$columns[ $label ] = true;
				}

				$rows[] = $row;
			}

			++$page;
		} while ( 100 === $fetched && $page < 1000 );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="entries-' . $form_id . '-' . gmdate( 'Ymd-His' ) . '.csv"' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming the download, no filesystem file.
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 BOM so spreadsheets read accents.
		fputcsv( $out, array_keys( $columns ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv -- Streaming the download.

		foreach ( $rows as $row ) {
			$line = array();

			foreach ( array_keys( $columns ) as $label ) {
				$cell   = isset( $row[ $label ] ) ? $row[ $label ] : '';
				$line[] = ( '' !== $cell && false !== strpos( "=+-@\t\r", $cell[0] ) ) ? "'" . $cell : $cell; // Prevent spreadsheet formula injection.
			}

			fputcsv( $out, $line ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv -- Streaming the download.
		}

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Streaming the download.
		exit;
	}

	/**
	 * Entry IDs for an email address.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page of 50.
	 * @return int[]
	 */
	private static function ids_for_email( $email, $page = 1 ) {
		$query = new WP_Query(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => array( 'publish', 'trash' ),
				'posts_per_page' => 50,
				'paged'          => max( 1, (int) $page ),
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_key'       => '_elcft_email', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Privacy tools look entries up by email.
				'meta_value'     => strtolower( $email ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Privacy tools look entries up by email.
			)
		);

		return array_map( 'intval', $query->posts );
	}

	/**
	 * Register the personal data exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters['effortless-custom-form-type'] = array(
			'exporter_friendly_name' => __( 'Form entries', 'effortless-custom-form-type' ),
			'callback'               => array( __CLASS__, 'export_personal_data' ),
		);

		return $exporters;
	}

	/**
	 * Export entries of an email address.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return array
	 */
	public static function export_personal_data( $email, $page = 1 ) {
		$items = array();
		$ids   = self::ids_for_email( $email, $page );

		foreach ( $ids as $id ) {
			$data = array();

			foreach ( (array) get_post_meta( $id, '_elcft_data', true ) as $row ) {
				$data[] = array(
					'name'  => isset( $row['label'] ) ? $row['label'] : '',
					'value' => isset( $row['value'] ) ? $row['value'] : '',
				);
			}

			$items[] = array(
				'group_id'    => 'elcft-entries',
				'group_label' => __( 'Form entries', 'effortless-custom-form-type' ),
				'item_id'     => 'elcft-entry-' . $id,
				'data'        => $data,
			);
		}

		return array(
			'data' => $items,
			'done' => count( $ids ) < 50,
		);
	}

	/**
	 * Register the personal data eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers['effortless-custom-form-type'] = array(
			'eraser_friendly_name' => __( 'Form entries', 'effortless-custom-form-type' ),
			'callback'             => array( __CLASS__, 'erase_personal_data' ),
		);

		return $erasers;
	}

	/**
	 * Delete entries of an email address, with their uploaded files.
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function erase_personal_data( $email ) {
		$removed = false;
		$ids     = self::ids_for_email( $email );

		foreach ( $ids as $id ) {
			foreach ( (array) get_post_meta( $id, '_elcft_data', true ) as $row ) {
				if ( ! empty( $row['path'] ) && is_string( $row['path'] ) ) {
					wp_delete_file( $row['path'] );
				}
			}

			wp_delete_post( $id, true );
			$removed = true;
		}

		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => count( $ids ) < 50,
		);
	}
}
