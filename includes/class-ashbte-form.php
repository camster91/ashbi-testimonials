<?php
/**
 * Public submission form: [ashbte_form collection="store-reviews"].
 * Submissions are always held as pending until approved in the editor.
 *
 * @package Ashbi_Testimonials
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ASHBTE_Form {

	const MAX_PER_HOUR = 5;
	/** Option: collection ID => star modes its forms rendered with ('1' stars shown, '0' hidden). */
	const MODES_OPTION = 'ashbte_form_modes';
	const FIELD_LIMITS = array( 'author' => 120, 'email' => 190, 'role' => 120, 'company' => 120, 'location' => 120, 'headline' => 160, 'content' => 5000, 'rating' => 1, 'consent' => 1, 'ashbte_form' => 100, 'ashbte_target' => 40, 'ashbte_token' => 128, 'ashbte_website' => 200, 'ashbte_nonce' => 64 );

	/**
	 * @var ASHBTE_Form|null
	 */
	private static $instance = null;
	private $form_counts = array();

	/**
	 * @return ASHBTE_Form
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_shortcode( 'ashbte_form', array( $this, 'shortcode' ) );
		add_action( 'admin_post_ashbte_submit', array( $this, 'handle' ) );
		add_action( 'admin_post_nopriv_ashbte_submit', array( $this, 'handle' ) );
	}

	/**
	 * Signed render token, bound to the collection and product. It has no time
	 * expiry because page caches may retain forms indefinitely. It is public
	 * proof of form provenance, not permission to publish or edit a review.
	 */
	private function token( $time, $target ) {
		return $time . '.' . substr( wp_hash( 'ashbte_form|' . ( is_multisite() ? get_current_blog_id() . '|' : '' ) . $time . '|' . $target ), 0, 20 );
	}

	/**
	 * A current token for a cached form's target, or '' when it must not be signed.
	 *
	 * Re-signing never grants more than a rendered form already shows. The target must be
	 * well formed, its collection must exist and have a known review form, and its product
	 * must be a public post. A star target (":1") is only ever signed as itself. No-star
	 * (":0") and legacy targets without a suffix accept a review without a rating, so they
	 * are only signed when the collection has a known form that hides the stars; a
	 * collection whose forms all show stars can never be downgraded through this endpoint.
	 *
	 * @param string $target "collection:product[:stars]" as rendered in the form.
	 * @return string
	 */
	public function sign_target( $target ) {
		if ( ! is_string( $target ) || strlen( $target ) > self::FIELD_LIMITS['ashbte_target'] || ! preg_match( '/^(\d+):(\d+)(?::([01]))?$/D', $target, $parts ) ) {
			return '';
		}
		$term    = get_term( (int) $parts[1], ASHBTE_Data::TAXONOMY );
		$product = (int) $parts[2];
		if ( ! $term instanceof WP_Term || ( $product && ! is_post_publicly_viewable( $product ) ) ) {
			return '';
		}
		$modes = $this->known_modes( (int) $term->term_id );
		if ( ! $modes || ( '1' !== ( $parts[3] ?? '' ) && ! in_array( '0', $modes, true ) ) ) {
			return '';
		}
		return $this->token( time(), $target );
	}

	/** Remember that a collection's form rendered with ('1') or without ('0') stars. */
	private function remember_mode( $term_id, $stars ) {
		$mode  = $stars ? '1' : '0';
		$all   = get_option( self::MODES_OPTION, array() );
		$all   = is_array( $all ) ? $all : array();
		$known = (string) ( $all[ $term_id ] ?? '' );
		if ( ! str_contains( $known, $mode ) ) {
			// Written once per collection and mode. A lost concurrent write is simply recorded on a later render.
			$all[ $term_id ] = $known . $mode;
			update_option( self::MODES_OPTION, $all, false );
		}
	}

	/**
	 * Star modes of the review forms known for a collection: forms rendered on this site,
	 * forms saved in published pages (for pages cached before they rendered again) and the
	 * WooCommerce product tab.
	 *
	 * @return string[] '1' for a form with stars, '0' for a form without.
	 */
	private function known_modes( $term_id ) {
		$all   = get_option( self::MODES_OPTION, array() );
		$modes = array_filter( str_split( is_array( $all ) ? (string) ( $all[ $term_id ] ?? '' ) : '' ), static fn( $mode ) => in_array( $mode, array( '0', '1' ), true ) );
		if ( ! in_array( '0', $modes, true ) ) {
			$pages = get_posts(
				array(
					'post_type'   => 'page',
					'post_status' => 'publish',
					'numberposts' => 10,
					'orderby'     => 'modified ID',
					'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded lookup of the review form page index.
						array(
							'key'     => '_ashbte_review_form_collections',
							'value'   => ',' . (int) $term_id . ',',
							'compare' => 'LIKE',
						),
					),
				)
			);
			foreach ( $pages as $page ) {
				foreach ( ASHBTE_Admin::review_forms( $page->post_content ) as $form ) {
					if ( (int) $term_id === $form['collection'] ) {
						$modes[] = $form['stars'] ? '1' : '0';
					}
				}
			}
			$settings = ashbte_settings();
			if ( ASHBTE_WooCommerce::active() && '1' === $settings['woo_tab'] && (int) $settings['woo_collection'] === (int) $term_id ) {
				$modes[] = '1';
			}
		}
		return array_values( array_unique( $modes ) );
	}

	/**
	 * @param array $atts collection, product, rating, title, button.
	 * @return string
	 */
	public function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'collection' => '',
				'product'    => '',
				'rating'     => '1',
				'fields'     => 'headline,role,company',
				'title'      => __( 'Leave a review', 'ashbi-testimonials' ),
				'button'     => __( 'Submit review', 'ashbi-testimonials' ),
			),
			$atts,
			'ashbte_form'
		);

		$term = ASHBTE_Data::instance()->find_collection( (string) $atts['collection'] );
		if ( ! $term ) {
			return current_user_can( ashbte_capability() ) ? '<p class="ashbte-notice">' . esc_html__( 'Ashbi Testimonials: add a valid collection to the form shortcode.', 'ashbi-testimonials' ) . '</p>' : '';
		}

		$product_id = 'current' === $atts['product'] ? (int) get_the_ID() : absint( $atts['product'] );
		$stars      = '0' !== (string) $atts['rating'];
		// The signed target records whether stars are shown, so the server knows a rating is required.
		$target     = $term->term_id . ':' . $product_id . ':' . ( $stars ? '1' : '0' );
		$this->remember_mode( (int) $term->term_id, $stars );
		$fields     = array_map( 'trim', explode( ',', (string) $atts['fields'] ) );
		$form_id    = 'ashbte-form-' . $term->term_id . ( $product_id ? '-' . $product_id : '' );
		$this->form_counts[ $form_id ] = ( $this->form_counts[ $form_id ] ?? 0 ) + 1;
		$form_id .= $this->form_counts[ $form_id ] > 1 ? '-instance-' . $this->form_counts[ $form_id ] : '';
		ASHBTE_Render::instance()->enqueue();

		$status = '';
		if (
			isset( $_GET['ashbte_notice'], $_GET['ashbte_status'], $_GET['ashbte_form'] )
			&& is_string( $_GET['ashbte_notice'] )
			&& is_string( $_GET['ashbte_status'] )
			&& is_string( $_GET['ashbte_form'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['ashbte_notice'] ) ), 'ashbte_form_status' )
			&& $form_id === sanitize_key( wp_unslash( $_GET['ashbte_form'] ) )
		) {
			$requested_status = sanitize_key( wp_unslash( $_GET['ashbte_status'] ) );
			if ( 'thanks' === $requested_status || '' !== $this->message( $requested_status ) ) {
				$status = $requested_status;
			}
		}

		ob_start();
		?>
		<div class="ashbte ashbte-form-wrap" id="<?php echo esc_attr( $form_id ); ?>">
			<?php if ( 'thanks' === $status ) : ?>
				<p class="ashbte-form__notice ashbte-form__notice--ok" role="status"><?php esc_html_e( 'Thank you! Your review was received and will appear once approved.', 'ashbi-testimonials' ); ?></p>
			<?php elseif ( $status ) : ?>
				<p class="ashbte-form__notice ashbte-form__notice--error" id="<?php echo esc_attr( $form_id . '-notice' ); ?>" role="alert"><?php echo esc_html( $this->message( $status ) ); ?></p>
			<?php endif; ?>
			<form class="ashbte-form" data-ashbte-product="<?php echo class_exists( 'WooCommerce' ) ? (int) $product_id : 0; ?>" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php if ( '' !== $atts['title'] ) : ?>
					<h3 class="ashbte-form__title"><?php echo esc_html( $atts['title'] ); ?></h3>
				<?php endif; ?>
				<input type="hidden" name="action" value="ashbte_submit" />
				<input type="hidden" name="ashbte_nonce" value="<?php echo esc_attr( wp_create_nonce( ASHBTE_Render::NONCE ) ); ?>" /><?php // No id: a page can hold several forms. ?>
				<input type="hidden" name="ashbte_target" value="<?php echo esc_attr( $target ); ?>" />
				<input type="hidden" name="ashbte_form" value="<?php echo esc_attr( $form_id ); ?>" />
				<input type="hidden" name="ashbte_token" value="<?php echo esc_attr( $this->token( time(), $target ) ); ?>" />
				<div class="ashbte-form__hp" aria-hidden="true"><label><?php esc_html_e( 'Website', 'ashbi-testimonials' ); ?> <input type="text" name="ashbte_website" tabindex="-1" autocomplete="off" /></label></div>

				<?php if ( $stars ) : ?>
					<?php $rating_invalid = 'rating' === $status; ?>
					<fieldset class="ashbte-form__rating" role="radiogroup" aria-labelledby="<?php echo esc_attr( $form_id . '-rating-label' ); ?>" aria-required="true" aria-describedby="<?php echo esc_attr( $form_id . '-rating-error' ); ?>">
						<legend id="<?php echo esc_attr( $form_id . '-rating-label' ); ?>"><?php esc_html_e( 'Your rating', 'ashbi-testimonials' ); ?> <span aria-hidden="true">*</span></legend>
						<?php for ( $i = 1; $i <= 5; $i++ ) : ?>
							<input type="radio" id="<?php echo esc_attr( $form_id . '-r' . $i ); ?>" name="rating" value="<?php echo (int) $i; ?>" required<?php echo $rating_invalid ? ' aria-invalid="true"' : ''; ?> />
							<label for="<?php echo esc_attr( $form_id . '-r' . $i ); ?>" title="<?php echo esc_attr( sprintf( /* translators: %d: stars */ _n( '%d star', '%d stars', $i, 'ashbi-testimonials' ), $i ) ); ?>"><span class="screen-reader-text"><?php echo esc_html( sprintf( /* translators: %d: stars */ _n( '%d star', '%d stars', $i, 'ashbi-testimonials' ), $i ) ); ?></span></label>
						<?php endfor; ?>
					</fieldset>
					<p class="ashbte-form__field-error" id="<?php echo esc_attr( $form_id . '-rating-error' ); ?>" role="alert"<?php echo $rating_invalid ? '' : ' hidden'; ?>><?php echo $rating_invalid ? esc_html( $this->message( 'rating' ) ) : ''; ?></p>
				<?php endif; ?>

				<div class="ashbte-form__row">
					<p><label><?php esc_html_e( 'Name', 'ashbi-testimonials' ); ?> <span aria-hidden="true">*</span><input type="text" name="author" required maxlength="120" autocomplete="name" /></label></p>
					<p><label><?php esc_html_e( 'Email (not published)', 'ashbi-testimonials' ); ?> <span aria-hidden="true">*</span><input type="email" name="email" required maxlength="190" autocomplete="email" /></label></p>
				</div>
				<?php if ( in_array( 'role', $fields, true ) || in_array( 'company', $fields, true ) ) : ?>
					<div class="ashbte-form__row">
						<?php if ( in_array( 'role', $fields, true ) ) : ?>
							<p><label><?php esc_html_e( 'Job title', 'ashbi-testimonials' ); ?><input type="text" name="role" maxlength="120" autocomplete="organization-title" /></label></p>
						<?php endif; ?>
						<?php if ( in_array( 'company', $fields, true ) ) : ?>
							<p><label><?php esc_html_e( 'Company', 'ashbi-testimonials' ); ?><input type="text" name="company" maxlength="120" autocomplete="organization" /></label></p>
						<?php endif; ?>
					</div>
				<?php endif; ?>
				<?php if ( in_array( 'location', $fields, true ) ) : ?>
					<p><label><?php esc_html_e( 'Location', 'ashbi-testimonials' ); ?><input type="text" name="location" maxlength="120" /></label></p>
				<?php endif; ?>
				<?php if ( in_array( 'headline', $fields, true ) ) : ?>
					<p><label><?php esc_html_e( 'Headline', 'ashbi-testimonials' ); ?><input type="text" name="headline" maxlength="160" /></label></p>
				<?php endif; ?>
				<p><label><?php esc_html_e( 'Your review', 'ashbi-testimonials' ); ?> <span aria-hidden="true">*</span><textarea name="content" rows="5" required maxlength="5000"></textarea></label></p>
				<?php echo ASHBTE_Fields::form( $term->term_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Provider escapes every definition. ?>
				<p class="ashbte-form__consent"><label><input type="checkbox" name="consent" value="1" required /> <?php esc_html_e( 'I agree that my name, review, profile details and fields marked public may be published on this site.', 'ashbi-testimonials' ); ?></label></p>
				<p><button type="submit" class="ashbte-form__submit"><?php echo esc_html( $atts['button'] ); ?></button></p>
			</form>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	private function message( $code ) {
		$messages = array(
			'invalid' => __( 'Please fill in your name, email and review, and accept the consent box.', 'ashbi-testimonials' ),
			'rating'  => __( 'Choose a star rating from 1 to 5.', 'ashbi-testimonials' ),
			'custom_invalid' => __( 'Check the additional questions on the review form and try again.', 'ashbi-testimonials' ),
			'custom_url' => __( 'Enter a complete website address starting with https:// or http://.', 'ashbi-testimonials' ),
			'expired' => __( 'The form expired. Please reload the page and try again.', 'ashbi-testimonials' ),
			'limit'   => __( 'Too many reviews were sent from your connection. Please try again later.', 'ashbi-testimonials' ),
			'busy'    => __( 'Another review is being processed from your connection. Please try again in a moment.', 'ashbi-testimonials' ),
			'error'   => __( 'Your review could not be saved. Please try again.', 'ashbi-testimonials' ),
		);
		return $messages[ $code ] ?? '';
	}

	/** Remove only our own lease, including when another worker has replaced an expired lease. */
	private function release( $key, $owner ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $key, $owner ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic compare-and-delete for a cross-worker lease.
		wp_cache_delete( $key, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}

	/** Serialize rate check, exact retries and save across PHP workers using a unique option key. */
	private function persist( array $fields, $ip_key ) {
		$key = 'ashbte_submit_lock_' . substr( $ip_key, -16 );
		$owner = ( time() + 30 ) . ':' . wp_generate_uuid4();
		$acquired = ASHBTE_Atomic::insert( $key, $owner );
		if ( ! $acquired ) {
			$previous = get_option( $key );
			if ( is_string( $previous ) && (int) $previous < time() ) {
				$this->release( $key, $previous );
				$acquired = ASHBTE_Atomic::insert( $key, $owner );
			}
		}
		if ( ! $acquired ) {
			return new WP_Error( 'busy' );
		}
		try {
			$retry_key = 'ashbte_retry_' . wp_hash( $ip_key . wp_json_encode( $fields ) );
			$existing = (int) get_transient( $retry_key );
			if ( $existing && ASHBTE_Data::POST_TYPE === get_post_type( $existing ) ) {
				return array( 'id' => $existing, 'duplicate' => true );
			}
			// Transients may have been cached before obtaining the lease in this worker.
			wp_cache_delete( '_transient_' . $ip_key, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			$sent = (int) get_transient( $ip_key );
			if ( $sent >= self::MAX_PER_HOUR ) {
				return new WP_Error( 'limit' );
			}
			$id = ASHBTE_Data::instance()->save( $fields );
			if ( is_wp_error( $id ) ) {
				return $id;
			}
			set_transient( $ip_key, $sent + 1, HOUR_IN_SECONDS );
			set_transient( $retry_key, $id, HOUR_IN_SECONDS );
			return array( 'id' => $id, 'duplicate' => false );
		} finally {
			$this->release( $key, $owner );
		}
	}

	/** Process a submission and redirect back to the form. */
	public function handle() {
		// Verify the request origin before reading any other input.
		$nonce   = isset( $_POST['ashbte_nonce'] ) && is_string( $_POST['ashbte_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['ashbte_nonce'] ) ) : '';
		$valid   = (bool) wp_verify_nonce( $nonce, ASHBTE_Render::NONCE );
		$form_id = $valid && isset( $_POST['ashbte_form'] ) && is_string( $_POST['ashbte_form'] ) ? sanitize_key( wp_unslash( $_POST['ashbte_form'] ) ) : '';
		$back    = wp_get_referer() ?: home_url( '/' );
		$back    = remove_query_arg( array( 'ashbte_status', 'ashbte_form', 'ashbte_field', 'ashbte_notice' ), $back );
		$go      = static function ( $status, $field = '' ) use ( $back, $form_id ) {
			$args = array( 'ashbte_status' => $status, 'ashbte_form' => $form_id, 'ashbte_notice' => wp_create_nonce( 'ashbte_form_status' ) );
			if ( '' !== $field ) {
				$args['ashbte_field'] = sanitize_key( $field );
			}
			wp_safe_redirect( add_query_arg( $args, $back ) . '#' . $form_id );
			exit;
		};

		if ( ! $valid ) {
			$go( 'expired' );
		}

		// Browser maxlength is advisory; validate type and character limits on the server.
		foreach ( self::FIELD_LIMITS as $field => $limit ) {
			if ( ! isset( $_POST[ $field ] ) ) {
				continue;
			}
			$value = $_POST[ $field ]; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Raw type/byte bounds checked first; unslashed below and sanitized by ASHBTE_Data before save.
			if ( ! is_string( $value ) || strlen( $value ) > $limit * 4 || wp_check_invalid_utf8( $value ) !== $value ) {
				$go( 'invalid' );
			}
			$value = wp_unslash( $value );
			$length = function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : preg_match_all( '/./us', $value );
			if ( $length > $limit ) {
				$go( 'invalid' );
			}
		}

		// Bots fill the hidden field; pretend success so they learn nothing.
		if ( ! empty( $_POST['ashbte_website'] ) ) {
			$go( 'thanks' );
		}

		$target = isset( $_POST['ashbte_target'] ) ? sanitize_text_field( wp_unslash( $_POST['ashbte_target'] ) ) : '';
		$token  = isset( $_POST['ashbte_token'] ) ? sanitize_text_field( wp_unslash( $_POST['ashbte_token'] ) ) : '';
		$time   = (int) strtok( $token, '.' );
		// Targets end in :1 (stars shown) or :0 (no stars). Forms cached before this was signed have no suffix.
		if ( ! preg_match( '/^\d+:\d+(?::[01])?$/', $target ) || ! hash_equals( $this->token( $time, $target ), $token ) ) {
			$go( 'expired' );
		}

		$ip_address = isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] )
			? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) )
			: '';
		if ( false === filter_var( $ip_address, FILTER_VALIDATE_IP ) ) {
			// Preserve the shared rate-limit bucket when no valid address is available.
			$ip_address = '';
		}
		$ip_key = 'ashbte_rate_' . substr( wp_hash( $ip_address ), 0, 16 );

		$parts       = explode( ':', $target );
		$term_id     = (int) $parts[0];
		$product_id  = (int) $parts[1];
		$rating_mode = $parts[2] ?? 'legacy';
		$term = get_term( $term_id, ASHBTE_Data::TAXONOMY );
		if ( ! $term instanceof WP_Term ) {
			$go( 'error' );
		}

		$fields = array();
		foreach ( array( 'author', 'email', 'role', 'company', 'location', 'headline', 'content', 'rating' ) as $key ) {
			$fields[ $key ] = isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitised by ASHBTE_Data::sanitize().
		}
		// Legacy cached forms keep their original rule: an optional rating from 1 to 5.
		$legacy_rating_ok = 'legacy' !== $rating_mode || preg_match( '/^[0-5]?$/', $fields['rating'] );
		if ( '1' !== sanitize_text_field( wp_unslash( $_POST['consent'] ?? '' ) ) || ! $legacy_rating_ok || '' === trim( (string) $fields['author'] ) || ! is_email( (string) $fields['email'] ) || '' === trim( (string) $fields['content'] ) ) {
			$go( 'invalid' );
		}
		if ( '1' === $rating_mode && ! preg_match( '/^[1-5]$/', $fields['rating'] ) ) {
			$go( 'rating', 'rating' );
		}
		if ( '0' === $rating_mode ) {
			// The form showed no stars, so never store a rating posted outside it.
			$fields['rating'] = '';
		}

		$custom = ASHBTE_Fields::submission( $term_id, isset( $_POST['ashbte_custom'] ) ? wp_unslash( $_POST['ashbte_custom'] ) : array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated against server field definitions.
		if ( is_wp_error( $custom ) ) {
			$error = $custom->get_error_data();
			$go( 'url' === ( $error['type'] ?? '' ) ? 'custom_url' : 'custom_invalid', $error['field'] ?? '' );
		}
		$fields['custom_fields'] = $custom;
		$fields['content']     = wp_strip_all_tags( (string) $fields['content'] );
		$fields['status']      = 'pending';
		$fields['product_id']  = $product_id;
		$fields['collections'] = array( $term_id );
		$fields['source']      = 'Website';
		$fields['origin']      = 'direct';

		$result = $this->persist( $fields, $ip_key );
		if ( is_wp_error( $result ) ) {
			$go( in_array( $result->get_error_code(), array( 'limit', 'busy' ), true ) ? $result->get_error_code() : 'error' );
		}
		if ( $result['duplicate'] ) {
			$go( 'thanks' );
		}
		$id = $result['id'];

		$notify = ashbte_settings()['notify_email'];
		if ( $notify && is_email( $notify ) ) {
			wp_mail(
				$notify,
				/* translators: %s: collection name */
				sprintf( __( 'New review waiting for approval: %s', 'ashbi-testimonials' ), $term->name ),
				sprintf(
					"%s\n\n%s\n\n%s",
					sanitize_text_field( (string) $fields['author'] ),
					$fields['content'],
					admin_url( 'admin.php?page=ashbi-testimonials' )
				)
			);
		}

		do_action( 'ashbte_submitted', $id, $term_id );
		$go( 'thanks' );
	}
}

