<?php
/**
 * Quick start screen: one field, then the link, QR code and Publish both.
 *
 * @package Ashbi_Testimonials
 *
 * @var array{collection: int, form_page: int, wall_page: int} $ashbte_state
 * @var int                                                     $ashbte_form
 * @var int                                                     $ashbte_wall
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap ashbte-wrap ashbte-qs">
	<h1><?php esc_html_e( 'Start collecting reviews', 'ashbi-testimonials' ); ?></h1>
	<?php if ( isset( $_GET['ashbte_qs_error'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display flag only. ?>
		<div class="notice notice-error"><p><?php esc_html_e( 'That did not work. Please try again.', 'ashbi-testimonials' ); ?></p></div>
	<?php endif; ?>

	<?php if ( ! $ashbte_form ) : ?>
		<form class="ashbte-qs__card" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ashbte_quick_start" />
			<?php wp_nonce_field( 'ashbte_quick_start' ); ?>
			<p>
				<label for="ashbte-qs-name"><strong><?php esc_html_e( 'Business name', 'ashbi-testimonials' ); ?></strong></label><br />
				<input type="text" id="ashbte-qs-name" name="business_name" class="regular-text" value="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" />
			</p>
			<p><?php esc_html_e( 'We will create:', 'ashbi-testimonials' ); ?></p>
			<ul class="ashbte-qs__list">
				<li><?php esc_html_e( 'A "Leave a review" page', 'ashbi-testimonials' ); ?></li>
				<li><?php esc_html_e( 'A "Reviews" page that shows approved reviews', 'ashbi-testimonials' ); ?></li>
			</ul>
			<p class="description"><?php esc_html_e( 'Both start as drafts. Nothing goes live until you publish.', 'ashbi-testimonials' ); ?></p>
			<p><button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Create my pages', 'ashbi-testimonials' ); ?></button></p>
		</form>
	<?php else : ?>
		<?php
		$ashbte_link    = (string) get_permalink( $ashbte_form );
		$ashbte_drafts  = 'publish' !== get_post_status( $ashbte_form ) || ( $ashbte_wall && 'publish' !== get_post_status( $ashbte_wall ) );
		$ashbte_preview = get_preview_post_link( $ashbte_form );
		?>
		<div class="ashbte-qs__card">
			<h2><?php esc_html_e( 'You are ready', 'ashbi-testimonials' ); ?></h2>
			<p>
				<label for="ashbte-qs-link"><strong><?php esc_html_e( 'Share this link', 'ashbi-testimonials' ); ?></strong></label><br />
				<input type="text" id="ashbte-qs-link" class="large-text code" readonly value="<?php echo esc_attr( $ashbte_link ); ?>" />
				<button type="button" class="button" data-ashbte-copy="#ashbte-qs-link"><?php esc_html_e( 'Copy', 'ashbi-testimonials' ); ?></button>
				<span class="ashbte-qs__copied" role="status" aria-live="polite"></span>
			</p>
			<?php if ( $ashbte_drafts ) : ?>
				<p class="description"><?php esc_html_e( 'The pages are drafts, so this link works once you publish them.', 'ashbi-testimonials' ); ?></p>
			<?php endif; ?>
			<div class="ashbte-qs__qrbox">
				<svg class="ashbte-qs__qr" xmlns="http://www.w3.org/2000/svg" width="240" height="240" role="img" aria-label="<?php esc_attr_e( 'QR code for the review link', 'ashbi-testimonials' ); ?>" data-ashbte-qr-url="<?php echo esc_attr( $ashbte_link ); ?>"></svg>
				<p><button type="button" class="button" data-ashbte-qr-download hidden><?php esc_html_e( 'Download QR code', 'ashbi-testimonials' ); ?></button></p>
			</div>
			<div class="ashbte-qs__actions">
				<?php if ( $ashbte_drafts && current_user_can( 'publish_pages' ) ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="ashbte_quick_start_publish" />
						<?php wp_nonce_field( 'ashbte_quick_start_publish' ); ?>
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Publish both', 'ashbi-testimonials' ); ?></button>
					</form>
					<?php if ( $ashbte_preview ) : ?>
						<a class="button" href="<?php echo esc_url( $ashbte_preview ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Preview', 'ashbi-testimonials' ); ?></a>
					<?php endif; ?>
				<?php elseif ( $ashbte_wall ) : ?>
					<a class="button" href="<?php echo esc_url( (string) get_permalink( $ashbte_wall ) ); ?>"><?php esc_html_e( 'View your reviews page', 'ashbi-testimonials' ); ?></a>
				<?php endif; ?>
			</div>
			<p><?php esc_html_e( 'New reviews wait for you in Pending until you approve them.', 'ashbi-testimonials' ); ?>
				<a href="<?php echo esc_url( ASHBTE_Admin::url( array( 'collection' => $ashbte_state['collection'] ) ) ); ?>"><?php esc_html_e( 'Open the collection', 'ashbi-testimonials' ); ?></a></p>
		</div>
	<?php endif; ?>
</div>
