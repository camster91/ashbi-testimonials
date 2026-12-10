<?php
/** Native editing adapters around the canonical shortcode renderers. @package Ashbi_Testimonials */
if ( ! defined( 'ABSPATH' ) ) { exit; }
class ASHBTE_Editors {
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_settings' ) );
		add_action( 'elementor/widgets/register', array( __CLASS__, 'elementor' ) );
	}
	public static function register() {
		ASHBTE_Render::instance()->register_assets();
		wp_register_script( 'ashbte-block-editor', ASHBTE_PLUGIN_URL . 'assets/js/blocks.js', array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render' ), ASHBTE_VERSION, true );
		wp_set_script_translations( 'ashbte-block-editor', 'ashbi-testimonials', ASHBTE_PLUGIN_DIR . 'languages' );
		foreach ( array( 'testimonials', 'rating', 'review-form' ) as $kind ) {
			$path = ASHBTE_PLUGIN_DIR . 'blocks/' . $kind;
			register_block_type( $path, array( 'render_callback' => static function ( $attrs, $content, $block ) use ( $kind ) {
				if ( 'current' === ( $attrs['product'] ?? '' ) && ! empty( $block->context['postId'] ) ) {
					$attrs['product'] = (string) $block->context['postId'];
				}
				$html = self::render( $kind, $attrs );
				return $html ? '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>' : '';
			} ) );
		}
	}
	public static function editor_settings() {
		$blocks = array();
		foreach ( array( 'testimonials', 'rating', 'review-form' ) as $kind ) {
			$path = ASHBTE_PLUGIN_DIR . 'blocks/' . $kind . '/block.json';
			$block = json_decode( file_get_contents( $path ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local bundled metadata only.
			// Core translates block.json titles and descriptions on registration; use those.
			$registered = WP_Block_Type_Registry::get_instance()->get_registered( 'ashbte/' . $kind );
			if ( $registered ) {
				$block['title']       = $registered->title;
				$block['description'] = $registered->description;
			}
			$blocks[] = $block;
		}
		$collections = array();
		if ( current_user_can( ashbte_capability() ) ) {
			$terms = get_terms( array( 'taxonomy' => ASHBTE_Data::TAXONOMY, 'hide_empty' => false, 'orderby' => 'name' ) );
			if ( ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term ) {
					$collections[] = array(
						'label' => $term->name,
						'value' => (string) $term->term_id,
						'slug'  => $term->slug,
					);
				}
			}
		}
		$presets = array();
		foreach ( ASHBTE_Presets::all() as $key => $preset ) { $name = $preset['name']; unset( $preset['name'] ); $presets[] = array( 'label' => $name, 'value' => $key, 'settings' => $preset ); }
		wp_localize_script(
			'ashbte-block-editor',
			'ashbteBlocks',
			array(
				'blocks'      => $blocks,
				'collections' => $collections,
				'presets'     => $presets,
				// The shared kit list, as [ value, label, hint ] rows.
				'looks'       => ashbte_kit_options( 'looks' ),
				'corners'     => ashbte_kit_options( 'corners' ),
				// With the extra "none at all" row, for blocks that use a preset.
				'shadows'     => ashbte_kit_placement_options( 'shadows', __( 'Use the preset', 'ashbi-testimonials' ) ),
				'fonts'       => ashbte_kit_placement_options( 'fonts', __( 'Use the preset', 'ashbi-testimonials' ) ),
			)
		);
	}
	public static function render( $kind, array $attrs ) {
		$attrs = array_map( static fn( $value ) => trim( (string) $value ), array_filter( $attrs, 'is_scalar' ) );
		if ( 'review-form' === $kind && empty( $attrs['collection'] ) ) { return ''; }
		// Only blocks inserted as "All collections" show every review; older empty blocks stay hidden.
		$all = 'testimonials' === $kind && 'all' === ( $attrs['scope'] ?? '' );
		if ( ! $all && empty( $attrs['collection'] ) && empty( $attrs['product'] ) ) { return ''; }
		if ( 'review-form' === $kind ) { return ASHBTE_Form::instance()->shortcode( $attrs ); }
		if ( 'rating' === $kind ) { return ASHBTE_Shortcode::instance()->rating( $attrs ); }
		return ASHBTE_Shortcode::instance()->testimonials( $attrs );
	}
	public static function elementor( $manager ) {
		if ( ! class_exists( '\\Elementor\\Widget_Base' ) ) { return; }
		require_once ASHBTE_PLUGIN_DIR . 'includes/class-ashbte-elementor-widget.php';
		$manager->register( new ASHBTE_Elementor_Widget() );
	}
}
