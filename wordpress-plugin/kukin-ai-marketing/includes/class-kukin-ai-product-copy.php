<?php
/**
 * Separate draft storage for generated product marketing copy.
 *
 * @package KUKIN_AI_Marketing
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

add_action( 'init', static function () {
	register_post_type( 'kukin_product_copy', array(
		'labels' => array(
			'name' => __( 'Product Copy Drafts', 'kukin-ai-marketing' ),
			'singular_name' => __( 'Product Copy Draft', 'kukin-ai-marketing' ),
			'menu_name' => __( 'Product Copy Drafts', 'kukin-ai-marketing' ),
		),
		'public' => false,
		'show_ui' => true,
		'show_in_menu' => 'kukin-ai-marketing',
		'show_in_rest' => false,
		'supports' => array( 'title', 'editor', 'revisions' ),
		'capability_type' => 'post',
		'map_meta_cap' => true,
	) );
} );

add_action( 'add_meta_boxes_kukin_product_copy', static function () {
	add_meta_box( 'kukin-product-copy-source', __( 'Source product and generated fields', 'kukin-ai-marketing' ), static function ( $post ) {
		$product_id = absint( get_post_meta( $post->ID, '_kukin_source_product_id', true ) );
		$data = get_post_meta( $post->ID, '_kukin_ai_original_product_copy', true );
		echo '<p><strong>' . esc_html__( 'Source WooCommerce product ID:', 'kukin-ai-marketing' ) . '</strong> ' . esc_html( $product_id ) . '</p>';
		if ( is_array( $data ) ) {
			foreach ( $data as $key => $value ) {
				echo '<p><strong>' . esc_html( ucwords( str_replace( '_', ' ', $key ) ) ) . '</strong><br /><textarea class="large-text" rows="3" readonly="readonly">' . esc_textarea( $value ) . '</textarea></p>';
			}
		}
		echo '<p>' . esc_html__( 'These are preserved original AI results. Edit the main draft content above; the source product and its WooCommerce/ACF fields are unchanged.', 'kukin-ai-marketing' ) . '</p>';
	}, 'kukin_product_copy', 'normal', 'high' );
} );
