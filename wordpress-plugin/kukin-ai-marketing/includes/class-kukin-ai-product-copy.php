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
	add_meta_box( 'kukin-product-copy-source', __( 'Product images, SEO and review notes', 'kukin-ai-marketing' ), static function ( $post ) {
		wp_nonce_field( 'kukin_save_product_copy_editorial', 'kukin_product_copy_editorial_nonce' );
		$product_id = absint( get_post_meta( $post->ID, '_kukin_source_product_id', true ) );
		$images = get_post_meta( $post->ID, '_kukin_product_images', true );
		$images = is_array( $images ) ? $images : array();
		$notes = get_post_meta( $post->ID, '_kukin_ai_review_notes', true );
		$notes = is_array( $notes ) ? $notes : array();
		echo '<p><strong>' . esc_html__( 'Source WooCommerce product:', 'kukin-ai-marketing' ) . '</strong> ' . esc_html( '#' . $product_id ) . '</p>';
		if ( $images ) {
			echo '<h3>' . esc_html__( 'Source product images', 'kukin-ai-marketing' ) . '</h3><div style="display:flex;flex-wrap:wrap;gap:12px">';
			foreach ( $images as $image ) {
				$url = isset( $image['url'] ) ? esc_url( $image['url'] ) : '';
				if ( ! $url ) { continue; }
				$alt = isset( $image['alt'] ) ? $image['alt'] : '';
				echo '<div style="width:150px"><img src="' . $url . '" alt="' . esc_attr( $alt ) . '" style="width:100%;height:auto" /><p class="description">' . esc_html( $alt ) . '</p></div>';
			}
			echo '</div>';
		}
		foreach ( array( 'en' => 'English', 'es' => 'Español' ) as $lang => $label ) {
			$data = get_post_meta( $post->ID, '_kukin_product_seo_' . $lang, true );
			$data = is_array( $data ) ? $data : array();
			echo '<hr /><h3>' . esc_html( $label . ' SEO' ) . '</h3>';
			$fields = array( 'title' => __( 'SEO title', 'kukin-ai-marketing' ), 'description' => __( 'SEO description', 'kukin-ai-marketing' ), 'keywords' => __( 'SEO keywords', 'kukin-ai-marketing' ), 'image_alt' => __( 'Image ALT suggestion', 'kukin-ai-marketing' ) );
			foreach ( $fields as $field => $field_label ) {
				$value = isset( $data[ $field ] ) ? $data[ $field ] : '';
				$name = '_kukin_product_seo_' . $lang . '[' . $field . ']';
				if ( 'description' === $field ) {
					echo '<p><label><strong>' . esc_html( $field_label ) . '</strong></label><textarea class="large-text" rows="2" name="' . esc_attr( $name ) . '">' . esc_textarea( $value ) . '</textarea></p>';
				} else {
					echo '<p><label><strong>' . esc_html( $field_label ) . '</strong></label><input class="large-text" type="text" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" /></p>';
				}
			}
		}
		if ( $notes ) {
			echo '<hr /><h3>' . esc_html__( 'AI suggestions requiring review', 'kukin-ai-marketing' ) . '</h3><ul>';
			foreach ( $notes as $note ) {
				$claim = isset( $note['claim'] ) ? $note['claim'] : '';
				$reason = isset( $note['reason'] ) ? $note['reason'] : '';
				echo '<li><strong>' . esc_html( $claim ) . '</strong> — ' . esc_html( $reason ) . '</li>';
			}
			echo '</ul>';
		}
		echo '<p class="description">' . esc_html__( 'The main editor contains readable English and Spanish content. Raw JSON and program field names are not inserted into the article. WooCommerce and ACF product data are never overwritten.', 'kukin-ai-marketing' ) . '</p>';
	}, 'kukin_product_copy', 'normal', 'high' );

	add_action( 'save_post_kukin_product_copy', static function ( $post_id ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) { return; }
		if ( ! isset( $_POST['kukin_product_copy_editorial_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kukin_product_copy_editorial_nonce'] ) ), 'kukin_save_product_copy_editorial' ) ) { return; }
		if ( ! current_user_can( 'edit_post', $post_id ) ) { return; }
		foreach ( array( 'en', 'es' ) as $lang ) {
			$key = '_kukin_product_seo_' . $lang;
			if ( isset( $_POST[ $key ] ) && is_array( $_POST[ $key ] ) ) {
				$input = wp_unslash( $_POST[ $key ] );
				$data = array(
					'title' => isset( $input['title'] ) ? sanitize_text_field( $input['title'] ) : '',
					'description' => isset( $input['description'] ) ? sanitize_textarea_field( $input['description'] ) : '',
					'keywords' => isset( $input['keywords'] ) ? sanitize_text_field( $input['keywords'] ) : '',
					'image_alt' => isset( $input['image_alt'] ) ? sanitize_text_field( $input['image_alt'] ) : '',
				);
				update_post_meta( $post_id, $key, $data );
			}
		}
	}, 10, 1 );
} );
