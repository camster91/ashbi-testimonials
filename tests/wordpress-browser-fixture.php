<?php
/** Fictional local/CI browser fixture only. */
if ( ! defined( 'ABSPATH' ) || '1' !== getenv( 'ASHBTE_DISPOSABLE_TEST' ) ) { exit( 1 ); }
$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0];
wp_set_password( 'ashbte-ci-only-password', $admin->ID );
$data = ASHBTE_Data::instance();
$col = $data->save_collection( array( 'name' => 'Fictional browser demo', 'fields' => array( array( 'key' => 'project', 'label' => 'Project', 'type' => 'text', 'required' => true, 'public' => true ), array( 'key' => 'private_note', 'label' => 'Private note', 'type' => 'textarea', 'required' => false, 'public' => false ) ) ) );
foreach ( range( 1, 8 ) as $i ) {
	$data->save( array( 'author' => 'Demo reviewer ' . $i, 'headline' => 'Demo headline', 'content' => 'Fictional demonstration feedback. ' . str_repeat( 'Readable review content for testing layouts. ', 15 ), 'company' => 'Example Studio', 'date' => '2025-01-01', 'rating' => $i % 2 ? 5 : 4, 'origin' => 'direct', 'collections' => array( $col['id'] ) ) );
}
$content = '<!-- wp:paragraph --><p>Fictional demonstration reviews for automated testing.</p><!-- /wp:paragraph -->';
foreach ( ASHBTE_Data::layouts() as $layout => $label ) {
	$content .= '<!-- wp:heading --><h2>' . esc_html( $label ) . '</h2><!-- /wp:heading -->';
	if ( 'grid' === $layout ) {
		$content .= sprintf( '<!-- wp:shortcode -->[ashbte_testimonials collection="%d" layout="grid" limit="3" summary="1" load_more="1" schema="0" words="9"]<!-- /wp:shortcode -->', $col['id'] );
		continue;
	}
	$content .= serialize_block( array( 'blockName' => 'ashbte/testimonials', 'attrs' => array( 'collection' => (string) $col['id'], 'layout' => $layout, 'limit' => 'slider' === $layout ? '8' : '3', 'summary' => '1', 'load_more' => '1', 'schema' => '0' ), 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ) );
}
foreach ( range( 1, 2 ) as $form ) {
	$content .= serialize_block( array( 'blockName' => 'ashbte/review-form', 'attrs' => array( 'collection' => (string) $col['id'] ), 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ) );
}
// Every look in every theme, plus Bold with a light accent. Dark sits on a dark page; Auto does when the system is dark.
$looks = '<!-- wp:html --><style>h2,h3,blockquote,button{font-family:Papyrus}.ashbte-case{padding:16px}.ashbte-case--dark{background:#0f1218;color:#e5e7eb}@media (prefers-color-scheme: dark){.ashbte-case--auto{background:#0f1218;color:#e5e7eb}}</style><!-- /wp:html -->';
$cases = array();
foreach ( ASHBTE_Shortcode::looks() as $look ) {
	foreach ( array( 'light', 'dark', 'auto' ) as $theme ) {
		$cases[] = array( $look, $theme, '' );
	}
}
$cases[] = array( 'bold', 'light', '#ffd400', 'grid' );
$cases[] = array( 'bold', 'dark', '#ffd400', 'grid' );
$cases[] = array( 'bold', 'light', '', 'slider' );
// Kit 1.1.0: the new looks with a very light accent, and both corner extremes.
foreach ( array( 'glow', 'brutal', 'aura' ) as $look ) {
	$cases[] = array( $look, 'light', '#ffd400', 'grid' );
	$cases[] = array( $look, 'dark', '#ffd400', 'grid' );
}
$cases[] = array( 'brutal', 'light', '', 'grid', 'round' );
$cases[] = array( 'aura', 'light', '', 'grid', 'sharp' );
// Kit 1.2.0: every Shadow and every Font on every look.
foreach ( ASHBTE_Shortcode::looks() as $look ) {
	foreach ( array( 'light', 'dark' ) as $theme ) {
		foreach ( array( 'none' => 'serif', 'soft' => 'grotesk', 'hard' => 'mono' ) as $shadow => $font ) {
			$cases[] = array( $look, $theme, '', 'grid', '', $shadow, $font );
		}
	}
}
foreach ( $cases as $case ) {
	list( $look, $theme, $accent ) = $case;
	$layout  = $case[3] ?? 'grid';
	$corners = $case[4] ?? '';
	$shadow  = $case[5] ?? '';
	$font    = $case[6] ?? '';
	$name    = $look . '-' . $theme . ( $accent ? '-light-accent' : '' ) . ( 'grid' === $layout ? '' : '-' . $layout ) . ( $corners ? '-corners-' . $corners : '' ) . ( $shadow ? '-style-' . $shadow : '' );
	$looks  .= sprintf( '<!-- wp:html --><div class="ashbte-case ashbte-case--%1$s" data-case="%2$s">[ashbte_testimonials collection="%3$d" layout="%6$s" limit="%7$d" order="asc" summary="1" schema="0" words="9" look="%4$s" theme="%1$s"%5$s corners="%8$s" shadow="%9$s" font="%10$s"]</div><!-- /wp:html -->', $theme, $name, $col['id'], $look, $accent ? ' accent="' . $accent . '"' : '', $layout, 'slider' === $layout ? 8 : 2, $corners, $shadow, $font );
}
kses_remove_filters(); // Fictional CI page: keep the small <style> block above.
$looks_page = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'Ashbi looks fixture', 'post_status' => 'publish', 'post_content' => $looks ) );
$page = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'Ashbi review browser fixture', 'post_status' => 'publish', 'post_content' => $content ) );
update_option( ASHBTE_SETTINGS_OPTION, array( 'notify_email' => '' ), false );
fwrite( STDOUT, 'ASHBTE_BROWSER_FIXTURE=' . wp_json_encode( array( 'url' => get_permalink( $page ), 'looks' => get_permalink( $looks_page ), 'login' => wp_login_url(), 'admin' => admin_url( 'admin.php?page=ashbi-testimonials&collection=' . $col['id'] ), 'username' => $admin->user_login ) ) . "\n" );
