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
			'name' => __( 'Article Drafts', 'kukin-ai-marketing' ),
			'singular_name' => __( 'Article Draft', 'kukin-ai-marketing' ),
			'menu_name' => __( 'Article Drafts', 'kukin-ai-marketing' ),
			'add_new' => __( 'Add Article', 'kukin-ai-marketing' ),
			'add_new_item' => __( 'Add Article', 'kukin-ai-marketing' ),
			'new_item' => __( 'New Article', 'kukin-ai-marketing' ),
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

add_action( 'admin_enqueue_scripts', static function () {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( $screen && 'kukin_product_copy' === $screen->post_type ) {
		wp_enqueue_media();
	}
} );
