<?php
/**
 * Quick start: one screen that creates a default collection and two draft pages.
 *
 * Nothing goes live until the owner clicks "Publish both". Review data is untouched;
 * the only stored values are the quick start state option and a per-site dismissal.
 *
 * @package Ashbi_Testimonials
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ASHBTE_Quick_Start {

	const OPTION    = 'ashbte_quick_start';
	const PAGE      = 'ashbte-quick-start';
	const DISMISSED = '_ashbte_qs_dismissed_';

	/** @var ASHBTE_Quick_Start|null */
	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_post_ashbte_quick_start', array( $this, 'handle_create' ) );
		add_action( 'admin_post_ashbte_quick_start_publish', array( $this, 'handle_publish' ) );
		add_action( 'admin_post_ashbte_qs_dismiss', array( $this, 'handle_dismiss' ) );
		add_action( 'admin_menu', array( $this, 'register_menu' ), 20 );
		add_action( 'admin_notices', array( $this, 'notice' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/** @var string Hook suffix of the quick start screen. */
	private $hook = '';

	public function register_menu() {
		$this->hook = (string) add_submenu_page(
			ASHBTE_Admin::SLUG,
			__( 'Start collecting reviews', 'ashbi-testimonials' ),
			__( 'Quick start', 'ashbi-testimonials' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render_page' )
		);
	}

	public function enqueue( $hook ) {
		if ( '' === $this->hook || $hook !== $this->hook ) {
			return;
		}
		wp_enqueue_style( 'ashbte-admin', ASHBTE_PLUGIN_URL . 'assets/css/admin.css', array(), ASHBTE_VERSION );
		wp_enqueue_script( 'ashbte-qrcode', ASHBTE_PLUGIN_URL . 'assets/js/vendor/qrcode.js', array(), '1.4.4', true );
		wp_enqueue_script( 'ashbte-quick-start', ASHBTE_PLUGIN_URL . 'assets/js/quick-start.js', array( 'ashbte-qrcode' ), ASHBTE_VERSION, true );
		wp_localize_script( 'ashbte-quick-start', 'ashbteQuickStart', array( 'copied' => __( 'Copied', 'ashbi-testimonials' ) ) );
	}

	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to set up reviews.', 'ashbi-testimonials' ) );
		}
		$ashbte_state = self::state();
		$ashbte_ready = self::is_ready();
		$ashbte_form  = $ashbte_ready ? self::live_page( $ashbte_state['form_page'] ) : 0;
		$ashbte_wall  = $ashbte_ready ? self::live_page( $ashbte_state['wall_page'] ) : 0;
		include ASHBTE_PLUGIN_DIR . 'admin/views/quick-start.php';
	}

	/** One dismissible notice, only for site owners on a site with no collections. */
	public function notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ( $screen && $screen->id === $this->hook ) || ! self::should_show_notice( get_current_user_id() ) ) {
			return;
		}
		?>
		<div class="notice notice-info ashbte-qs-notice">
			<p><strong><?php esc_html_e( 'Start collecting reviews', 'ashbi-testimonials' ); ?></strong> &mdash; <?php esc_html_e( 'one step creates your review page, reviews page and a shareable link.', 'ashbi-testimonials' ); ?></p>
			<div style="display:flex;gap:12px;align-items:center;margin:0 0 10px">
				<a class="button button-primary" href="<?php echo esc_url( add_query_arg( 'page', self::PAGE, admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Start collecting reviews', 'ashbi-testimonials' ); ?></a>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0">
					<input type="hidden" name="action" value="ashbte_qs_dismiss" />
					<?php wp_nonce_field( 'ashbte_qs_dismiss' ); ?>
					<button type="submit" class="button-link"><?php esc_html_e( 'Not now', 'ashbi-testimonials' ); ?></button>
				</form>
			</div>
		</div>
		<?php
	}

	/** User meta key for this site's dismissal. */
	public static function dismissed_key() {
		return self::DISMISSED . get_current_blog_id();
	}

	/**
	 * Stored quick start state.
	 *
	 * @return array{collection: int, form_page: int, wall_page: int}
	 */
	public static function state() {
		$state = get_option( self::OPTION, array() );
		$state = is_array( $state ) ? $state : array();
		return array(
			'collection' => (int) ( $state['collection'] ?? 0 ),
			'form_page'  => (int) ( $state['form_page'] ?? 0 ),
			'wall_page'  => (int) ( $state['wall_page'] ?? 0 ),
		);
	}

	/** Show the setup notice only to site owners on a site with no collections yet. */
	public static function should_show_notice( $user_id ) {
		$user_id = (int) $user_id;
		if ( ! $user_id || ! user_can( $user_id, 'manage_options' ) || ! user_can( $user_id, 'publish_pages' ) ) {
			return false;
		}
		if ( get_user_meta( $user_id, self::dismissed_key(), true ) ) {
			return false;
		}
		return 0 === (int) wp_count_terms( array( 'taxonomy' => ASHBTE_Data::TAXONOMY, 'hide_empty' => false ) );
	}

	/**
	 * Create (or repair) the default collection and the two draft pages.
	 *
	 * @param string $business_name Name for the collection.
	 * @return array{collection: int, form_page: int, wall_page: int}|WP_Error
	 */
	public static function run( $business_name ) {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_pages' ) ) {
			return new WP_Error( 'ashbte_quick_start', __( 'You do not have permission to set up reviews.', 'ashbi-testimonials' ) );
		}

		$state      = self::state();
		$collection = $state['collection'] && get_term( $state['collection'], ASHBTE_Data::TAXONOMY ) instanceof WP_Term ? $state['collection'] : 0;
		if ( ! $collection ) {
			$existing   = get_term_by( 'slug', 'testimonials', ASHBTE_Data::TAXONOMY );
			$collection = $existing instanceof WP_Term ? (int) $existing->term_id : 0;
		}
		if ( ! $collection ) {
			$saved = ASHBTE_Data::instance()->save_collection(
				array(
					'name' => self::clean_name( $business_name ),
					'slug' => 'testimonials',
					'type' => 'general',
				)
			);
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			$collection = (int) $saved['id'];
		}

		// Pages made for another collection no longer fit.
		$same      = $collection === $state['collection'];
		$form_page = $same ? self::live_page( $state['form_page'] ) : 0;
		$wall_page = $same ? self::live_page( $state['wall_page'] ) : 0;
		// Page titles are visitor-facing, so use the site language, not the admin's profile language.
		$switched = switch_to_locale( get_locale() );
		if ( ! $form_page ) {
			$form_page = self::create_page( __( 'Leave a review', 'ashbi-testimonials' ), 'review-form', 'ashbte_form', $collection );
		}
		if ( ! is_wp_error( $form_page ) && ! $wall_page ) {
			$wall_page = self::create_page( __( 'Reviews', 'ashbi-testimonials' ), 'testimonials', 'ashbte_testimonials', $collection );
		}
		if ( $switched ) {
			restore_previous_locale();
		}
		if ( is_wp_error( $form_page ) ) {
			return $form_page;
		}
		if ( is_wp_error( $wall_page ) ) {
			return $wall_page;
		}

		$state = array(
			'collection' => (int) $collection,
			'form_page'  => (int) $form_page,
			'wall_page'  => (int) $wall_page,
		);
		update_option( self::OPTION, $state, false );
		return $state;
	}

	/**
	 * Publish both quick start pages.
	 *
	 * @return true|WP_Error
	 */
	public static function publish() {
		if ( ! current_user_can( 'publish_pages' ) ) {
			return new WP_Error( 'ashbte_quick_start', __( 'You do not have permission to publish pages.', 'ashbi-testimonials' ) );
		}
		$state = self::state();
		$pages = array_filter( array( self::live_page( $state['form_page'] ), self::live_page( $state['wall_page'] ) ) );
		if ( ! $pages ) {
			return new WP_Error( 'ashbte_quick_start', __( 'Create the pages first.', 'ashbi-testimonials' ) );
		}
		foreach ( $pages as $page_id ) {
			if ( 'publish' !== get_post_status( $page_id ) ) {
				$result = wp_update_post( array( 'ID' => $page_id, 'post_status' => 'publish' ), true );
				if ( is_wp_error( $result ) ) {
					return $result;
				}
			}
		}
		return true;
	}

	public function handle_create() {
		check_admin_referer( 'ashbte_quick_start' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to set up reviews.', 'ashbi-testimonials' ), 403 );
		}
		$name   = isset( $_POST['business_name'] ) ? sanitize_text_field( wp_unslash( $_POST['business_name'] ) ) : '';
		$result = self::run( $name );
		self::back( is_wp_error( $result ) ? array( 'ashbte_qs_error' => '1' ) : array() );
	}

	public function handle_publish() {
		check_admin_referer( 'ashbte_quick_start_publish' );
		if ( ! current_user_can( 'publish_pages' ) ) {
			wp_die( esc_html__( 'You do not have permission to publish pages.', 'ashbi-testimonials' ), 403 );
		}
		$result = self::publish();
		self::back( is_wp_error( $result ) ? array( 'ashbte_qs_error' => '1' ) : array( 'ashbte_qs_published' => '1' ) );
	}

	public function handle_dismiss() {
		check_admin_referer( 'ashbte_qs_dismiss' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'ashbi-testimonials' ), 403 );
		}
		update_user_meta( get_current_user_id(), self::dismissed_key(), '1' );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/** Plain-text collection name: the business name, else the site title, else "Testimonials". */
	private static function clean_name( $name ) {
		$name = trim( sanitize_text_field( (string) $name ) );
		if ( '' === $name ) {
			$name = trim( sanitize_text_field( (string) get_bloginfo( 'name' ) ) );
		}
		return '' === $name ? __( 'Testimonials', 'ashbi-testimonials' ) : $name;
	}

	/** True when the collection and both pages from the last run still exist. */
	public static function is_ready() {
		$state = self::state();
		return $state['collection']
			&& get_term( $state['collection'], ASHBTE_Data::TAXONOMY ) instanceof WP_Term
			&& self::live_page( $state['form_page'] )
			&& self::live_page( $state['wall_page'] );
	}

	/** A page ID that still exists and is not in the trash, else 0. */
	private static function live_page( $id ) {
		$post = $id ? get_post( (int) $id ) : null;
		return $post && 'page' === $post->post_type && 'trash' !== $post->post_status ? (int) $post->ID : 0;
	}

	/** @return int|WP_Error */
	private static function create_page( $title, $block, $shortcode, $collection ) {
		if ( use_block_editor_for_post_type( 'page' ) ) {
			$content = serialize_block(
				array(
					'blockName'    => 'ashbte/' . $block,
					'attrs'        => array( 'collection' => (string) $collection ),
					'innerBlocks'  => array(),
					'innerContent' => array(),
				)
			);
		} else {
			$content = '[' . $shortcode . ' collection="' . (int) $collection . '"]';
		}
		return wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_title'   => $title,
				'post_content' => $content,
			),
			true
		);
	}

	private static function back( array $args ) {
		wp_safe_redirect( add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'admin.php' ) ) );
		exit;
	}
}
