<?php
/**
 * Admin: collection dashboard, testimonial editor, import/export and settings.
 *
 * @package Ashbi_Testimonials
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ASHBTE_Admin {

	const SLUG = 'ashbi-testimonials';

	/** CSV columns, in export order. */
	const CSV_COLUMNS = array( 'author', 'content', 'rating', 'headline', 'role', 'company', 'location', 'email', 'avatar_url', 'product_id', 'subject', 'source', 'source_url', 'verified', 'featured', 'status', 'date', 'collections', 'origin', 'custom_fields' );

	/**
	 * @var ASHBTE_Admin|null
	 */
	private static $instance = null;

	/**
	 * @return ASHBTE_Admin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'load-post-new.php', array( $this, 'prepare_review_form_page' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ASHBTE_PLUGIN_FILE ), array( $this, 'action_links' ) );

		foreach ( array( 'list', 'get', 'save', 'delete', 'bulk', 'collection_save', 'collection_delete', 'search_posts', 'import', 'preview' ) as $action ) {
			add_action( 'wp_ajax_ashbte_' . $action, array( $this, 'ajax_' . $action ) );
		}
		add_action( 'admin_post_ashbte_export', array( $this, 'export' ) );
		add_action( 'admin_post_ashbte_save_settings', array( $this, 'save_settings' ) );
	}

	/** Preselect a collection in the editor for a new page. */
	public function prepare_review_form_page() {
		if ( ! current_user_can( ashbte_capability() ) || ! current_user_can( 'edit_pages' ) ) {
			return;
		}

		$collection_id = absint( self::nav_arg( 'ashbte_review_form_collection' ) );
		if ( ! $collection_id || ! ASHBTE_Data::instance()->find_collection( $collection_id ) ) {
			return;
		}

		add_filter(
			'default_content',
			static function ( $content, $post ) use ( $collection_id ) {
				if ( '' !== $content || 'page' !== $post->post_type ) {
					return $content;
				}
				if ( ! use_block_editor_for_post( $post ) ) {
					return '[ashbte_form collection="' . $collection_id . '"]';
				}
				return serialize_block(
					array(
						'blockName'    => 'ashbte/review-form',
						'attrs'        => array( 'collection' => (string) $collection_id ),
						'innerBlocks'  => array(),
						'innerContent' => array(),
					)
				);
			},
			10,
			2
		);
	}

	/** Record explicit collection references when a page is saved. */
	public static function index_review_form_page( $post_id, $post ) {
		if ( 'auto-draft' === $post->post_status || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		$ids = self::review_form_collections( $post->post_content );
		if ( $ids ) {
			update_post_meta( $post_id, '_ashbte_review_form_collections', ',' . implode( ',', $ids ) . ',' );
		} else {
			delete_post_meta( $post_id, '_ashbte_review_form_collections' );
		}
	}

	/** Find forms directly embedded in a page, including forms inside nested blocks. */
	private static function review_form_collections( $content ) {
		return array_values( array_unique( array_column( self::review_forms( $content ), 'collection' ) ) );
	}

	/**
	 * Every review form directly embedded in content, with whether it shows stars.
	 *
	 * @param string $content Post content.
	 * @return array<int, array{collection: int, stars: bool}>
	 */
	public static function review_forms( $content ) {
		if ( ! is_string( $content ) || ( ! str_contains( $content, 'ashbte/review-form' ) && ! str_contains( $content, 'ashbte_form' ) ) ) {
			return array();
		}
		$refs = array();
		$walk = static function ( $blocks ) use ( &$walk, &$refs ) {
			foreach ( $blocks as $block ) {
				if ( 'ashbte/review-form' === $block['blockName'] ) {
					// The block always shows stars.
					$refs[] = array( $block['attrs']['collection'] ?? '', true );
				} elseif ( in_array( $block['blockName'], array( null, 'core/freeform', 'core/shortcode' ), true ) ) {
					preg_match_all( '/' . get_shortcode_regex( array( 'ashbte_form' ) ) . '/s', $block['innerHTML'], $matches, PREG_SET_ORDER );
					foreach ( $matches as $match ) {
						if ( '[' !== $match[1] || ']' !== $match[6] ) {
							$attrs  = shortcode_parse_atts( $match[3] );
							$attrs  = is_array( $attrs ) ? $attrs : array();
							$refs[] = array( $attrs['collection'] ?? '', '0' !== (string) ( $attrs['rating'] ?? '1' ) );
						}
					}
				}
				$walk( $block['innerBlocks'] );
			}
		};
		$walk( parse_blocks( $content ) );

		$forms = array();
		foreach ( $refs as $ref ) {
			if ( is_string( $ref[0] ) && '' !== $ref[0] ) {
				$term = ASHBTE_Data::instance()->find_collection( $ref[0] );
				if ( $term ) {
					$forms[] = array( 'collection' => (int) $term->term_id, 'stars' => $ref[1] );
				}
			}
		}
		return $forms;
	}

	/** Return a public page that still contains this collection's form. */
	public function review_form_page_url( $collection_id ) {
		$pages = get_posts(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'has_password' => false,
				'numberposts'  => 10,
				'orderby'      => 'modified ID',
				'meta_query'   => array(
					array(
						'key'     => '_ashbte_review_form_collections',
						'value'   => ',' . (int) $collection_id . ',',
						'compare' => 'LIKE',
					),
				),
			)
		);
		foreach ( $pages as $page ) {
			if ( in_array( (int) $collection_id, self::review_form_collections( $page->post_content ), true ) ) {
				return get_permalink( $page ) ?: '';
			}
		}
		return '';
	}

	public function register_menu() {
		$pending = $this->pending_total();
		$badge   = $pending ? ' <span class="awaiting-mod">' . number_format_i18n( $pending ) . '</span>' : '';

		add_menu_page(
			__( 'Ashbi Testimonials', 'ashbi-testimonials' ),
			__( 'Testimonials', 'ashbi-testimonials' ) . $badge,
			ashbte_capability(),
			self::SLUG,
			array( $this, 'render_page' ),
			'dashicons-format-quote',
			26
		);
	}

	private function pending_total() {
		$counts = wp_count_posts( ASHBTE_Data::POST_TYPE );
		return isset( $counts->pending ) ? (int) $counts->pending : 0;
	}

	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Manage', 'ashbi-testimonials' ) . '</a>' );
		return $links;
	}

	public function enqueue( $hook ) {
		if ( 'toplevel_page_' . self::SLUG !== $hook ) {
			return;
		}

		wp_enqueue_media();
		wp_enqueue_style( 'ashbte-admin', ASHBTE_PLUGIN_URL . 'assets/css/admin.css', array(), ASHBTE_VERSION );
		ASHBTE_Render::instance()->register_assets();
		wp_enqueue_style( 'ashbte-frontend' );
		wp_enqueue_script( 'ashbte-frontend' );
		wp_enqueue_script( 'ashbte-admin', ASHBTE_PLUGIN_URL . 'assets/js/admin.js', array( 'wp-i18n', 'ashbte-frontend' ), ASHBTE_VERSION, true );
		wp_set_script_translations( 'ashbte-admin', 'ashbi-testimonials', ASHBTE_PLUGIN_DIR . 'languages' );

		$types = array();
		foreach ( ASHBTE_Data::types() as $key => $type ) {
			$types[ $key ] = array( 'label' => $type['label'], 'icon' => $type['icon'] );
		}

		// "Match my site": what the theme gave, and what each screen says after filling it in.
		$match = ashbte_kit_site_match();

		wp_localize_script(
			'ashbte-admin',
			'ashbteAdmin',
			array(
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'nonce'       => wp_create_nonce( 'ashbte_admin' ),
				'pageUrl'     => admin_url( 'admin.php?page=' . self::SLUG ),
				'siteDate'    => wp_date( 'Y-m-d' ),
				'collection'  => $this->current_collection_id(),
				'collections' => array_map(
					static fn( $c ) => array( 'id' => $c['id'], 'name' => $c['name'], 'slug' => $c['slug'], 'fields' => $c['fields'] ),
					ASHBTE_Data::instance()->collections()
				),
				'types'       => $types,
				'layouts'     => ASHBTE_Data::layouts(),
				'parts'       => ASHBTE_Render::PARTS,
				'defaultShow' => ASHBTE_Render::DEFAULT_PARTS,
				'csvColumns'  => self::CSV_COLUMNS,
				'woo'         => ASHBTE_WooCommerce::active(),
				'match'       => array(
					'values'        => array_intersect_key( $match, array_flip( $match['found'] ) ),
					'presetNotice'  => ashbte_kit_site_match_notice( $match, array( 'accent', 'corners', 'theme' ) ),
					'builderNotice' => ashbte_kit_site_match_notice( $match, array( 'corners', 'theme' ), 'copy' ),
				),
			)
		);
	}

	/** Nonce action and query argument that sign the plugin's own admin navigation links. */
	const NAV_NONCE = 'ashbte_nav';

	/**
	 * URL of a plugin admin screen. Links with arguments carry a navigation nonce so the
	 * screen only honours arguments that came from the plugin's own links.
	 *
	 * @param array  $args  Query arguments.
	 * @param string $base  Admin file, admin.php by default.
	 * @return string Raw URL; escape it when printing.
	 */
	public static function url( array $args = array(), $base = 'admin.php' ) {
		if ( 'admin.php' === $base ) {
			$args = array( 'page' => self::SLUG ) + $args;
		}
		if ( $args && array( 'page' ) !== array_keys( $args ) ) {
			$args['_ashbte_nav'] = wp_create_nonce( self::NAV_NONCE );
		}
		return add_query_arg( $args, admin_url( $base ) );
	}

	/**
	 * Read a navigation argument only when the request carries a valid navigation nonce
	 * and the current user may manage testimonials. Returns '' otherwise.
	 *
	 * @param string $key Query argument.
	 * @return string Sanitized key.
	 */
	public static function nav_arg( $key ) {
		if ( ! isset( $_GET['_ashbte_nav'] ) || ! is_string( $_GET['_ashbte_nav'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_ashbte_nav'] ) ), self::NAV_NONCE ) ) {
			return '';
		}
		if ( ! current_user_can( ashbte_capability() ) || ! isset( $_GET[ $key ] ) || ! is_string( $_GET[ $key ] ) ) {
			return '';
		}
		return sanitize_key( wp_unslash( $_GET[ $key ] ) );
	}

	/** -1 = all testimonials, 0 = dashboard, otherwise a collection term ID. */
	private function current_collection_id() {
		$ref = self::nav_arg( 'collection' );
		if ( '' === $ref ) {
			return 0;
		}
		if ( 'all' === $ref ) {
			return -1;
		}
		$term = ASHBTE_Data::instance()->find_collection( $ref );
		return $term ? (int) $term->term_id : 0;
	}

	public function render_page() {
		if ( ! current_user_can( ashbte_capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to manage testimonials.', 'ashbi-testimonials' ) );
		}

		$data          = ASHBTE_Data::instance();
		$collection_id = $this->current_collection_id();

		if ( 0 === $collection_id ) {
			$collections = $data->collections();
			$all_stats   = $data->stats( array() );
			$pending     = $this->pending_total();
			$settings    = ashbte_settings();
			include ASHBTE_PLUGIN_DIR . 'admin/views/dashboard.php';
			return;
		}

		$collection = -1 === $collection_id
			? array( 'id' => -1, 'name' => __( 'All testimonials', 'ashbi-testimonials' ), 'slug' => '', 'type' => 'general', 'layout' => 'grid', 'accent' => '' )
			: $data->collection_to_array( get_term( $collection_id, ASHBTE_Data::TAXONOMY ) );
		include ASHBTE_PLUGIN_DIR . 'admin/views/collection.php';
	}

	/* ==================================================================
	   AJAX
	   ================================================================== */

	private function guard() {
		check_ajax_referer( 'ashbte_admin', 'nonce' );
		if ( ! current_user_can( ashbte_capability() ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to manage testimonials.', 'ashbi-testimonials' ) ), 403 );
		}
	}

	/**
	 * Bulk import and export move reviewer emails and private answers in and out of the
	 * site, so they need site administration (manage_options) as well as testimonial
	 * management. On multisite this is the administrator of the current site.
	 */
	public static function can_transfer_data() {
		return current_user_can( ashbte_capability() ) && current_user_can( 'manage_options' );
	}

	/**
	 * Read a POST field. Values are sanitised by the caller or ASHBTE_Data::sanitize().
	 *
	 * @param string $key     Field.
	 * @param mixed  $default Default.
	 * @return mixed
	 */
	private function post( $key, $default = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce checked in guard(); sanitised at use.
		return isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : $default;
	}

	private function json_field( $key ) {
		$decoded = json_decode( (string) $this->post( $key, '' ), true );
		return is_array( $decoded ) ? $decoded : array();
	}

	public function ajax_list() {
		$this->guard();
		$collection = (int) $this->post( 'collection', 0 );
		$filters    = array(
			'collection' => $collection > 0 ? $collection : 0,
			'status'     => sanitize_key( (string) $this->post( 'status', 'any' ) ) ?: 'any',
			'search'     => sanitize_text_field( (string) $this->post( 'search', '' ) ),
			'rating'     => absint( $this->post( 'rating', 0 ) ),
			'product_id' => absint( $this->post( 'product_id', 0 ) ),
			'subject'    => sanitize_text_field( (string) $this->post( 'subject', '' ) ),
			'orderby'    => in_array( $this->post( 'orderby' ), array( 'date', 'rating', 'featured' ), true ) ? $this->post( 'orderby' ) : 'date',
			'order'      => 'asc' === $this->post( 'order' ) ? 'ASC' : 'DESC',
			'per_page'   => max( 10, min( 100, absint( $this->post( 'per_page', 20 ) ) ) ),
			'page'       => max( 1, absint( $this->post( 'page', 1 ) ) ),
		);
		$result = ASHBTE_Data::instance()->query( $filters );

		$counts = array();
		foreach ( array( 'any', 'publish', 'pending', 'draft', 'trash' ) as $status ) {
			$q                 = new WP_Query( array_merge( ASHBTE_Data::instance()->query_args( array( 'collection' => $filters['collection'], 'status' => $status, 'per_page' => 1 ) ), array( 'fields' => 'ids' ) ) );
			$counts[ $status ] = (int) $q->found_posts;
		}

		$result['counts'] = $counts;
		$result['stats']  = ASHBTE_Data::instance()->stats( array( 'collection' => $filters['collection'] ) );
		wp_send_json_success( $result );
	}

	public function ajax_get() {
		$this->guard();
		$item = ASHBTE_Data::instance()->get( absint( $this->post( 'id', 0 ) ) );
		$item ? wp_send_json_success( $item ) : wp_send_json_error( array( 'message' => __( 'That testimonial no longer exists.', 'ashbi-testimonials' ) ), 404 );
	}

	public function ajax_save() {
		$this->guard();
		$fields = $this->json_field( 'item' );
		$id     = absint( $fields['id'] ?? 0 );
		$saved  = ASHBTE_Data::instance()->save( $fields, $id );
		if ( is_wp_error( $saved ) ) {
			wp_send_json_error( array( 'message' => $saved->get_error_message() ), 400 );
		}
		wp_send_json_success( ASHBTE_Data::instance()->get( $saved ) );
	}

	public function ajax_delete() {
		$this->guard();
		if ( ! EMPTY_TRASH_DAYS ) {
			wp_send_json_error( array( 'message' => __( 'Trash is disabled on this site. No testimonials were moved.', 'ashbi-testimonials' ) ), 409 );
		}
		$ids = array_unique( array_filter( array_map( 'absint', $this->json_field( 'ids' ) ) ) );
		$deleted = 0;
		foreach ( $ids as $id ) {
			if ( ASHBTE_Data::POST_TYPE === get_post_type( $id ) && wp_trash_post( $id ) ) {
				++$deleted;
			}
		}
		wp_send_json_success( array( 'deleted' => $deleted ) );
	}

	/** Bulk status change, feature toggle or collection assignment. */
	public function ajax_bulk() {
		$this->guard();
		$ids    = array_unique( array_filter( array_map( 'absint', $this->json_field( 'ids' ) ) ) );
		$action = sanitize_key( (string) $this->post( 'bulk', '' ) );
		$value  = sanitize_key( (string) $this->post( 'value', '' ) );

		$updated = 0;
		foreach ( $ids as $id ) {
			if ( ASHBTE_Data::POST_TYPE !== get_post_type( $id ) ) {
				continue;
			}
			$result = false;
			if ( 'restore' === $action ) {
				$result = wp_untrash_post( $id );
			} elseif ( 'purge' === $action && 'trash' === get_post_status( $id ) ) {
				$result = wp_delete_post( $id, true );
			} elseif ( 'status' === $action && in_array( $value, ASHBTE_Data::STATUSES, true ) ) {
				$result = wp_update_post( array( 'ID' => $id, 'post_status' => $value ) );
			} elseif ( 'featured' === $action ) {
				$result = update_post_meta( $id, ASHBTE_Data::META['featured'], '1' === $value ? 1 : 0 );
			} elseif ( 'add_collection' === $action && absint( $value ) ) {
				$result = wp_set_object_terms( $id, absint( $value ), ASHBTE_Data::TAXONOMY, true );
			} elseif ( 'remove_collection' === $action && absint( $value ) ) {
				$result = wp_remove_object_terms( $id, absint( $value ), ASHBTE_Data::TAXONOMY );
			}
			if ( $result && ! is_wp_error( $result ) ) {
				++$updated;
			}
		}
		ASHBTE_Data::instance()->flush();
		wp_send_json_success( array( 'updated' => $updated ) );
	}

	public function ajax_collection_save() {
		$this->guard();
		$fields = $this->json_field( 'collection' );
		$result = ASHBTE_Data::instance()->save_collection( $fields, absint( $fields['id'] ?? 0 ) );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}
		$result['url'] = self::url( array( 'collection' => $result['id'] ) );
		wp_send_json_success( $result );
	}

	public function ajax_collection_delete() {
		$this->guard();
		$result = ASHBTE_Data::instance()->delete_collection( absint( $this->post( 'id', 0 ) ), '1' === $this->post( 'trash_items', '0' ) );
		is_wp_error( $result ) ? wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 ) : wp_send_json_success();
	}

	/** Find products, pages or posts to attach a review to. */
	public function ajax_search_posts() {
		$this->guard();
		$types = ASHBTE_WooCommerce::active() ? array( 'product' ) : array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );
		$types = (array) apply_filters( 'ashbte_reviewable_post_types', $types );
		$term  = sanitize_text_field( (string) $this->post( 'q', '' ) );

		$args = array(
			'post_type'      => $types,
			'post_status'    => array( 'publish', 'private', 'draft' ),
			'posts_per_page' => 15,
			'no_found_rows'  => true,
		);
		if ( ctype_digit( $term ) ) {
			$args['post__in'] = array( (int) $term );
		} else {
			$args['s'] = $term;
		}

		$out = array();
		foreach ( get_posts( $args ) as $post ) {
			if ( ! current_user_can( 'edit_post', $post->ID ) && ( ! is_post_publicly_viewable( $post ) || post_password_required( $post ) ) ) {
				continue;
			}
			$type  = get_post_type_object( $post->post_type );
			$out[] = array(
				'id'    => $post->ID,
				'title' => get_the_title( $post ) ?: __( '(no title)', 'ashbi-testimonials' ),
				'type'  => $type ? $type->labels->singular_name : $post->post_type,
			);
		}
		wp_send_json_success( $out );
	}

	/** Import one chunk of CSV rows (the browser splits big files). */
	public function ajax_import() {
		$this->guard();
		if ( ! self::can_transfer_data() ) {
			wp_send_json_error( array( 'message' => __( 'Only site administrators can import testimonials.', 'ashbi-testimonials' ) ), 403 );
		}
		$rows   = $this->json_field( 'rows' );
		$file   = $this->post( 'file', '' );
		$offset = $this->post( 'offset', '' );
		if ( ! is_string( $file ) || ! preg_match( '/\A[0-9a-f]{16}\z/', $file ) || ! is_string( $offset ) || ! preg_match( '/\A[0-9]{1,9}\z/', $offset ) || ! $rows || count( $rows ) > 100 ) {
			wp_send_json_error( array( 'message' => __( 'Invalid import batch. Reload the page and retry the same file.', 'ashbi-testimonials' ) ), 400 );
		}
		$result = $this->import_batch( $rows, absint( $this->post( 'collection', 0 ) ), $file, (int) $offset );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 409 );
		}
		wp_send_json_success( $result );
	}

	/** An atomic receipt prevents replay after a lost response or an interrupted PHP worker. */
	public function import_batch( array $rows, $collection, $file, $offset ) {
		$key = 'ashbte_import_' . hash( 'sha256', wp_json_encode( array( $file, $offset, $collection ) ) );
		$claim = array( 'fingerprint' => hash( 'sha256', wp_json_encode( $rows ) ) );
		if ( ! ASHBTE_Atomic::insert( $key, $claim ) ) {
			$receipt = get_option( $key );
			if ( is_array( $receipt ) && ( $receipt['fingerprint'] ?? '' ) === $claim['fingerprint'] && isset( $receipt['created'], $receipt['rejected'] ) ) {
				return array(
					'created' => $receipt['created'],
					'errors'  => array_map(
						static fn( $row ) => array( 'row' => $row, 'message' => __( 'This row was rejected in the earlier attempt.', 'ashbi-testimonials' ) ),
						$receipt['rejected']
					),
				);
			}
			return new WP_Error( 'ashbte_import_unconfirmed', __( 'This batch is in progress or its outcome is uncertain. If retrying the same file still shows this message, reconcile the saved reviews before importing again.', 'ashbi-testimonials' ) );
		}
		$created    = 0;
		$errors     = array();

		wp_defer_term_counting( true );
		foreach ( $rows as $index => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$result = $this->import_row( $row, $collection );
			if ( is_wp_error( $result ) ) {
				$errors[] = array( 'row' => (int) $index, 'message' => $result->get_error_message() );
			} else {
				++$created;
			}
		}
		wp_defer_term_counting( false );

		$receipt = $claim + array( 'created' => $created, 'rejected' => array_column( $errors, 'row' ) );
		if ( ! ASHBTE_Atomic::replace( $key, $claim, $receipt ) ) {
			return new WP_Error( 'ashbte_import_receipt', __( 'The import result could not be recorded. Reconcile saved reviews before importing again.', 'ashbi-testimonials' ) );
		}
		return array( 'created' => $created, 'errors' => $errors );
	}

	/** Import a single decoded CSV record, restoring collections by slug. */
	public function import_row( array $row, $collection = 0 ) {
		$row = array_change_key_case( $row, CASE_LOWER );
		// Accept common alternative headings.
		foreach ( array( 'name' => 'author', 'review' => 'content', 'text' => 'content', 'testimonial' => 'content', 'title' => 'headline', 'stars' => 'rating', 'product' => 'product_id', 'sku' => 'subject' ) as $alias => $field ) {
			if ( isset( $row[ $alias ] ) && ! isset( $row[ $field ] ) ) {
				$row[ $field ] = $row[ $alias ];
			}
		}
		if ( isset( $row['status'] ) && 'published' === strtolower( (string) $row['status'] ) ) {
			$row['status'] = 'publish';
		}

		if ( isset( $row['custom_fields'] ) && is_string( $row['custom_fields'] ) ) {
			if ( strlen( $row['custom_fields'] ) > 100000 ) { return new WP_Error( 'ashbte_fields', __( 'The custom fields column is too large.', 'ashbi-testimonials' ) ); }
			$row['custom_fields'] = '' === trim( $row['custom_fields'] ) ? array() : json_decode( $row['custom_fields'], true );
			if ( ! is_array( $row['custom_fields'] ) ) {
				return new WP_Error( 'ashbte_fields', __( 'The custom fields column must contain valid JSON fields.', 'ashbi-testimonials' ) );
			}
		}
		$custom = ASHBTE_Fields::snapshots( $row['custom_fields'] ?? array() );
		if ( is_wp_error( $custom ) ) { return $custom; }
		$row['custom_fields'] = $custom;
		$ids = array();
		if ( ! empty( $row['collections'] ) ) {
			$groups = is_string( $row['collections'] ) ? json_decode( $row['collections'], true ) : $row['collections'];
			if ( ! is_array( $groups ) ) {
				return new WP_Error( 'ashbte_csv_collections', __( 'The collections column must contain an exported JSON list.', 'ashbi-testimonials' ) );
			}
			foreach ( $groups as $group ) {
				if ( ! is_array( $group ) || empty( $group['slug'] ) || empty( $group['name'] ) || ! is_string( $group['slug'] ) || ! is_string( $group['name'] ) ) {
					return new WP_Error( 'ashbte_csv_collection', __( 'An exported collection needs a name and slug.', 'ashbi-testimonials' ) );
				}
				$term = get_term_by( 'slug', sanitize_title( (string) $group['slug'] ), ASHBTE_Data::TAXONOMY );
				if ( $term ) {
					$ids[] = (int) $term->term_id;
				} else {
					$settings = array_filter( $group, 'is_scalar' );
					$settings['fields'] = $group['fields'] ?? array();
					$saved = ASHBTE_Data::instance()->save_collection( $settings );
					if ( is_wp_error( $saved ) ) {
						return $saved;
					}
					$ids[] = $saved['id'];
				}
			}
		}
		if ( $collection ) {
			$ids[] = absint( $collection );
		}
		$row['origin'] = 'imported';
		$row['collections'] = array_values( array_unique( $ids ) );
		return ASHBTE_Data::instance()->save( $row );
	}

	/** Build an export record with portable collection metadata and safe cells. */
	public function export_row( array $item ) {
		$groups = array();
		foreach ( $item['collections'] as $id ) {
			$term = get_term( $id, ASHBTE_Data::TAXONOMY );
			if ( $term instanceof WP_Term ) {
				$group = ASHBTE_Data::instance()->collection_to_array( $term );
				unset( $group['id'], $group['count'] );
				$groups[] = $group;
			}
		}
		$item['collections'] = wp_json_encode( $groups );
		$item['custom_fields'] = wp_json_encode( $item['custom_fields'] ?? array(), JSON_UNESCAPED_UNICODE );
		$row = array();
		foreach ( self::CSV_COLUMNS as $column ) {
			$value = 'avatar_url' === $column ? $item['avatar'] : ( $item[ $column ] ?? '' );
			// Neutralise spreadsheet formulas.
			$row[] = is_string( $value ) && preg_match( '/^(?:[\x00-\x20]*[=+\-@＝＋－＠]|[\x00-\x1f])/u', $value ) ? "'" . $value : $value;
		}
		return $row;
	}

	/** Render a shortcode for the builder's live preview. */
	public function ajax_preview() {
		$this->guard();
		$atts = array_map( 'sanitize_text_field', array_filter( $this->json_field( 'atts' ), 'is_scalar' ) );
		$atts['schema'] = '0';
		$html = ASHBTE_Shortcode::instance()->testimonials( $atts );
		wp_send_json_success( array( 'html' => $html ?: '<p class="ashbte-preview-empty">' . esc_html__( 'No published testimonials match these settings yet.', 'ashbi-testimonials' ) . '</p>' ) );
	}

	/* ==================================================================
	   Export and settings
	   ================================================================== */

	/** Stream every review (including reviewer emails) as CSV. Administrators only. */
	public function export() {
		$request    = $this->export_request();
		$collection = $request['collection'];

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=testimonials-' . sanitize_file_name( $request['name'] ) . '-' . gmdate( 'Y-m-d' ) . '.csv' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming download.
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 BOM so spreadsheets read accents.
		fputcsv( $out, self::CSV_COLUMNS, ',', '"', '' );

		$page = 1;
		do {
			$result = ASHBTE_Data::instance()->query( array( 'collection' => $collection, 'status' => 'any', 'per_page' => 200, 'page' => $page ) );
			foreach ( $result['items'] as $item ) {
				fputcsv( $out, $this->export_row( $item ), ',', '"', '' );
			}
			++$page;
		} while ( $page <= $result['pages'] );

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * Authorise and validate an export request before any output. Stops with wp_die()
	 * for users who may not transfer data, bad nonces and unknown collections.
	 *
	 * @return array{collection: int, name: string}
	 */
	public function export_request() {
		if ( ! self::can_transfer_data() ) {
			wp_die( esc_html__( 'You do not have permission to export testimonials. Only site administrators can export reviewer details.', 'ashbi-testimonials' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'ashbte_export' );
		$collection = 0;
		$name       = 'all';
		if ( isset( $_GET['collection'] ) ) {
			$requested_collection = is_string( $_GET['collection'] ) ? sanitize_text_field( wp_unslash( $_GET['collection'] ) ) : '';
			$collection = preg_match( '/\A(?:0|[1-9][0-9]*)\z/', $requested_collection )
				? filter_var( $requested_collection, FILTER_VALIDATE_INT )
				: false;
			if ( false === $collection ) {
				wp_die( esc_html__( 'Invalid collection filter.', 'ashbi-testimonials' ), '', array( 'response' => 400 ) );
			}
			if ( $collection > 0 ) {
				$term = get_term( $collection, ASHBTE_Data::TAXONOMY );
				if ( ! $term instanceof WP_Term ) {
					wp_die( esc_html__( 'Collection not found.', 'ashbi-testimonials' ), '', array( 'response' => 404 ) );
				}
				$name = $term->slug;
			}
		}
		return array( 'collection' => (int) $collection, 'name' => $name );
	}

	/** Minimal administrator-only diagnostics; never include site URLs, paths or review/order data. */
	public static function diagnostics() {
		if ( ! current_user_can( 'manage_options' ) ) { return array(); }
		return array(
			'plugin' => ASHBTE_VERSION,
			'wordpress' => get_bloginfo( 'version' ),
			'php' => PHP_VERSION,
			'woocommerce' => defined( 'WC_VERSION' ) ? WC_VERSION : 'inactive',
			'elementor' => defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : 'inactive',
			'multisite' => is_multisite(),
			'external_object_cache' => wp_using_ext_object_cache(),
			'cron_disabled' => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
			'review_reminders_enabled' => '1' === ashbte_settings()['review_requests'],
			'cleanup_on_uninstall' => '1' === ashbte_settings()['delete_on_uninstall'],
		);
	}

	public function save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to change these settings.', 'ashbi-testimonials' ) );
		}
		check_admin_referer( 'ashbte_save_settings' );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Checked above.
		$settings = array(
			'schema'         => isset( $_POST['schema'] ) ? '1' : '0',
			'woo_tab'        => isset( $_POST['woo_tab'] ) ? '1' : '0',
			'review_requests' => isset( $_POST['review_requests'] ) && '1' === $_POST['review_requests'] ? '1' : '0',
			'woo_collection' => isset( $_POST['woo_collection'] ) ? (string) absint( $_POST['woo_collection'] ) : '0',
			'notify_email'   => isset( $_POST['notify_email'] ) ? sanitize_email( wp_unslash( $_POST['notify_email'] ) ) : '',
			'accent'         => isset( $_POST['accent'] ) ? ( sanitize_hex_color( wp_unslash( $_POST['accent'] ) ) ?: '#2457ff' ) : '#2457ff',
			'date_format'    => isset( $_POST['date_format'] ) ? sanitize_text_field( wp_unslash( $_POST['date_format'] ) ) : '',
			'delete_on_uninstall' => isset( $_POST['delete_on_uninstall'] ) && '1' === $_POST['delete_on_uninstall'] ? '1' : '0',
		);
		// phpcs:enable
		if ( ! ASHBTE_WooCommerce::active() ) {
			// The WooCommerce controls are hidden while WooCommerce is inactive; keep their saved choices.
			$stored = ashbte_settings();
			foreach ( array( 'woo_tab', 'woo_collection', 'review_requests' ) as $key ) {
				$settings[ $key ] = (string) $stored[ $key ];
			}
		}
		update_option( ASHBTE_SETTINGS_OPTION, $settings, false );
		wp_safe_redirect( self::url( array( 'settings-updated' => '1' ) ) );
		exit;
	}
}
