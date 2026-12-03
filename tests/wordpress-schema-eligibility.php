<?php
/** Schema provenance/visibility regressions on disposable WordPress. */
if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$check = static function ( $ok, $message ) { if ( ! $ok ) { throw new RuntimeException( 'Schema eligibility: ' . $message ); } };
$data = ASHBTE_Data::instance();
$col = $data->save_collection( array( 'name' => 'Eligible product', 'type' => 'product' ) );
$product = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'Eligible product', 'post_status' => 'publish' ) );
$id = $data->save( array( 'author' => 'Direct reviewer', 'content' => 'Original direct review.', 'rating' => 5, 'origin' => 'direct', 'source' => 'Website', 'product_id' => $product, 'collections' => array( $col['id'] ) ) );
$render_schema = static function ( $extra = '' ) use ( $col, $product ) {
	$prop = new ReflectionProperty( 'ASHBTE_Render', 'schema' );
	$prop->setValue( ASHBTE_Render::instance(), array() );
	do_shortcode( '[ashbte_testimonials collection="' . $col['id'] . '" product="' . $product . '" summary="1" ' . $extra . ']' );
	ob_start(); ASHBTE_Render::instance()->print_schema(); return ob_get_clean();
};
$check( false !== strpos( $render_schema(), 'AggregateRating' ), 'direct originals with visible summary have product markup' );
foreach ( array( 'summary="0"', 'featured="1"', 'verified="1"', 'min_rating="4"', 'ids="' . $id . '"', 'orderby="random"' ) as $curated ) {
	$check( '' === $render_schema( $curated ), 'hidden/curated aggregates are excluded: ' . $curated );
}
foreach ( array( 'manual', 'imported', '' ) as $origin ) {
	$other = $data->save( array( 'author' => 'Unknown origin', 'rating' => 1, 'origin' => $origin, 'product_id' => $product, 'collections' => array( $col['id'] ) ) );
	$check( '' === $render_schema(), 'mixed provenance does not become an aggregate: ' . $origin );
	wp_delete_post( $other, true );
}
foreach ( array( array( 'source' => 'Google' ), array( 'source_url' => 'https://reviews.example.test/external' ) ) as $external ) {
	$other = $data->save( array_merge( array( 'author' => 'External origin', 'rating' => 1, 'origin' => 'direct', 'product_id' => $product, 'collections' => array( $col['id'] ) ), $external ) );
	$check( '' === $render_schema(), 'external source cannot be disguised by direct flag' );
	wp_delete_post( $other, true );
}

// Shortcode-agnostic helpers: render any shortcode on a fresh page view and collect its JSON-LD.
$schema_for = static function ( $shortcode ) {
	$prop = new ReflectionProperty( 'ASHBTE_Render', 'schema' );
	$prop->setValue( ASHBTE_Render::instance(), array() );
	do_shortcode( $shortcode );
	ob_start(); ASHBTE_Render::instance()->print_schema(); return ob_get_clean();
};
$schema_nodes = static function ( $html ) {
	preg_match_all( '#<script type="application/ld\+json">(.*?)</script>#s', $html, $found );
	return array_map( static fn( $json ) => json_decode( $json, true ), $found[1] );
};

// [ashbte_rating] follows the same curated and provenance rules as [ashbte_testimonials].
$rating_tag = '[ashbte_rating collection="' . $col['id'] . '" product="' . $product . '"';
$check( false !== strpos( $schema_for( $rating_tag . ']' ), 'AggregateRating' ), 'rating shortcode emits an eligible aggregate' );
$check( '' === $schema_for( $rating_tag . ' schema="0"]' ), 'rating shortcode honours schema="0"' );
foreach ( array( 'featured="1"', 'verified="1"', 'min_rating="4"', 'ids="' . $id . '"', 'orderby="random"' ) as $curated ) {
	$check( '' === $schema_for( $rating_tag . ' ' . $curated . ']' ), 'rating shortcode excludes curated aggregate: ' . $curated );
}
foreach ( array( array( 'origin' => 'imported' ), array( 'origin' => 'manual' ), array( 'origin' => 'direct', 'source' => 'Google' ), array( 'origin' => 'direct', 'source_url' => 'https://reviews.example.test/x' ) ) as $ineligible ) {
	$other = $data->save( array_merge( array( 'author' => 'Ineligible rating', 'rating' => 2, 'product_id' => $product, 'collections' => array( $col['id'] ) ), $ineligible ) );
	$check( '' === $schema_for( $rating_tag . ']' ), 'rating shortcode excludes mixed provenance: ' . wp_json_encode( $ineligible ) );
	wp_delete_post( $other, true );
}

// A collection-filtered view must not publish a subset as the whole product's aggregate.
$col2 = $data->save_collection( array( 'name' => 'Second product collection', 'type' => 'product' ) );
$elsewhere_fields = array( 'author' => 'Reviewer elsewhere', 'content' => 'Reviewed via another collection.', 'rating' => 1, 'origin' => 'direct', 'source' => 'Website', 'product_id' => $product, 'collections' => array( $col2['id'] ) );
$elsewhere = $data->save( $elsewhere_fields );
$check( '' === $render_schema(), 'collection subset of a product with reviews in other collections emits no aggregate' );
$check( '' === $schema_for( $rating_tag . ']' ), 'rating subset of a product with reviews in other collections emits no aggregate' );
$whole = $schema_nodes( $schema_for( '[ashbte_testimonials product="' . $product . '" summary="1"]' ) );
$check( 1 === count( $whole ) && 2 === (int) $whole[0]['aggregateRating']['reviewCount'] && 3.0 === (float) $whole[0]['aggregateRating']['ratingValue'], 'the unfiltered product view still describes all of its reviews' );
$both = $schema_nodes( $schema_for( '[ashbte_testimonials collection="' . $col['id'] . ',' . $col2['id'] . '" product="' . $product . '" summary="1"]' ) );
$check( 1 === count( $both ) && 2 === (int) $both[0]['aggregateRating']['reviewCount'], 'collections that together cover every product review keep their aggregate' );
wp_update_post( array( 'ID' => $elsewhere, 'post_status' => 'pending' ) );
$check( false !== strpos( $render_schema(), 'AggregateRating' ), 'unpublished reviews elsewhere do not block the aggregate' );
$data->save( array_merge( $elsewhere_fields, array( 'status' => 'publish', 'origin' => 'imported', 'source' => 'Google' ) ), $elsewhere );
$check( 'imported' === $data->get( $elsewhere )['origin'] && 'publish' === get_post_status( $elsewhere ), 'fixture: the other review is now a published imported review' );
$check( '' === $render_schema(), 'an ineligible review in another collection makes the product aggregate mixed' );
wp_delete_post( $elsewhere, true );
$check( false !== strpos( $render_schema(), 'AggregateRating' ), 'the collection view regains its aggregate once it covers every product review' );


// Store, service and general collections describe the site's own business: never any review markup,
// even when a shortcode scopes them to a page or names the item.
$own_page = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'Own business page', 'post_status' => 'publish' ) );
foreach ( array( 'store', 'service', 'general' ) as $type ) {
	$own = $data->save_collection( array( 'name' => 'Own business ' . $type, 'type' => $type ) );
	$data->save( array( 'author' => ucfirst( $type ) . ' reviewer', 'content' => 'Direct feedback.', 'rating' => 5, 'origin' => 'direct', 'source' => 'Website', 'product_id' => $own_page, 'collections' => array( $own['id'] ) ) );
	$shortcodes = array();
	foreach ( array( 'ashbte_testimonials summary="1"', 'ashbte_rating' ) as $tag ) {
		foreach ( array( '', ' schema_name="Our shop"', ' product="' . $own_page . '"', ' product="' . $own_page . '" schema_name="Our shop"' ) as $extra ) {
			$shortcodes[] = '[' . $tag . ' collection="' . $own['id'] . '"' . $extra . ']';
		}
	}
	foreach ( $shortcodes as $shortcode ) {
		$check( '' === $schema_for( $shortcode ), $type . ' collection emits no schema: ' . $shortcode );
	}
}

$data->save( array( 'author' => 'Updated direct reviewer', 'content' => 'Still original.', 'rating' => 5, 'source' => 'Website', 'product_id' => $product, 'collections' => array( $col['id'] ) ), $id );
$check( 'direct' === $data->get( $id )['origin'], 'ordinary editing preserves existing provenance' );
$csv_id = ASHBTE_Admin::instance()->import_row( array( 'author' => 'CSV reviewer', 'rating' => 5, 'origin' => 'direct' ) );
$check( 'imported' === $data->get( $csv_id )['origin'], 'CSV cannot self-assert direct collection' );
fwrite( STDOUT, "OK: provenance, product scope, own-business and visible aggregate schema checks passed\n" );
