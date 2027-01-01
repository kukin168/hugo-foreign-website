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

add_action( 'admin_enqueue_scripts', static function () {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( $screen && 'kukin_product_copy' === $screen->post_type ) {
		wp_enqueue_media();
	}
} );

add_action( 'add_meta_boxes_kukin_product_copy', static function () {
	add_meta_box( 'kukin-product-copy-source', __( 'Product images, SEO and review notes', 'kukin-ai-marketing' ), 'kukin_ai_render_product_copy_metabox', 'kukin_product_copy', 'normal', 'high' );
} );

/**
 * Render selected marketing images and the shared product-level SEO fields.
 *
 * @param WP_Post $post Current draft.
 * @return void
 */
function kukin_ai_render_product_copy_metabox( $post ) {
	wp_nonce_field( 'kukin_save_product_copy_editorial', 'kukin_product_copy_editorial_nonce' );

	$images = get_post_meta( $post->ID, '_kukin_product_images', true );
	$images = is_array( $images ) ? $images : array();
	$image_ids = array();
	foreach ( $images as $image ) {
		$image_id = isset( $image['id'] ) ? absint( $image['id'] ) : 0;
		if ( ! $image_id && ! empty( $image['url'] ) ) {
			$image_id = attachment_url_to_postid( $image['url'] );
		}
		if ( $image_id && wp_attachment_is_image( $image_id ) ) {
			$image_ids[] = $image_id;
		}
	}
	$image_ids = array_values( array_unique( $image_ids ) );

	$notes = get_post_meta( $post->ID, '_kukin_ai_review_notes', true );
	$notes = is_array( $notes ) ? $notes : array();

	echo '<p><strong>' . esc_html__( 'Source WooCommerce product:', 'kukin-ai-marketing' ) . '</strong> ' . esc_html( '#' . absint( get_post_meta( $post->ID, '_kukin_source_product_id', true ) ) ) . '</p>';
	echo '<h3>' . esc_html__( 'Marketing images', 'kukin-ai-marketing' ) . '</h3>';
	echo '<p class="description">' . esc_html__( 'Choose which product images to use in this marketing draft. Removing an image here does not delete it from the original WooCommerce product or Media Library. Drag images to change their order.', 'kukin-ai-marketing' ) . '</p>';
	echo '<input type="hidden" id="kukin-product-image-ids" name="_kukin_product_image_ids" value="' . esc_attr( wp_json_encode( $image_ids ) ) . '" />';
	echo '<div id="kukin-product-image-list" style="display:flex;flex-wrap:wrap;gap:14px;margin:12px 0">';
	foreach ( $image_ids as $image_id ) {
		$url = wp_get_attachment_image_url( $image_id, 'large' );
		if ( ! $url ) { continue; }
		echo '<div class="kukin-product-image-item" draggable="true" data-id="' . esc_attr( $image_id ) . '" style="width:170px;padding:8px;border:1px solid #c3c4c7;background:#fff;cursor:move">';
		echo '<img src="' . esc_url( $url ) . '" alt="" style="display:block;width:100%;height:150px;object-fit:contain;background:#f6f7f7" />';
		echo '<p style="margin:8px 0 0"><button type="button" class="button-link-delete kukin-remove-product-image">' . esc_html__( 'Remove from this draft', 'kukin-ai-marketing' ) . '</button></p>';
		echo '</div>';
	}
	echo '</div>';
	echo '<button type="button" class="button" id="kukin-add-product-images">' . esc_html__( 'Add images from Media Library', 'kukin-ai-marketing' ) . '</button>';
	echo '<p class="description">' . esc_html__( 'The English and Spanish image ALT fields below are product-level values shared by all selected images, matching the product detail page.', 'kukin-ai-marketing' ) . '</p>';

	?>
	<script>
	(function () {
		const list = document.getElementById('kukin-product-image-list');
		const hidden = document.getElementById('kukin-product-image-ids');
		const addButton = document.getElementById('kukin-add-product-images');
		if (!list || !hidden || !addButton || list.dataset.kukinReady === '1') return;
		list.dataset.kukinReady = '1';

		function ids() {
			return Array.from(list.querySelectorAll('.kukin-product-image-item')).map(function (item) {
				return Number(item.dataset.id);
			}).filter(Boolean);
		}
		function sync() { hidden.value = JSON.stringify(ids()); }

		list.addEventListener('click', function (event) {
			const button = event.target.closest('.kukin-remove-product-image');
			if (!button) return;
			const item = button.closest('.kukin-product-image-item');
			if (item) item.remove();
			sync();
		});

		let dragged = null;
		list.addEventListener('dragstart', function (event) {
			dragged = event.target.closest('.kukin-product-image-item');
			if (dragged && event.dataTransfer) event.dataTransfer.effectAllowed = 'move';
		});
		list.addEventListener('dragover', function (event) {
			event.preventDefault();
			const target = event.target.closest('.kukin-product-image-item');
			if (dragged && target && target !== dragged) {
				const rect = target.getBoundingClientRect();
				const after = (event.clientX - rect.left) > rect.width / 2;
				list.insertBefore(dragged, after ? target.nextSibling : target);
			}
		});
		list.addEventListener('drop', function () { sync(); });
		list.addEventListener('dragend', function () { dragged = null; sync(); });

		addButton.addEventListener('click', function () {
			if (!window.wp || !wp.media) return;
			const frame = wp.media({
				title: 'Select marketing images',
				button: { text: 'Use selected images' },
				library: { type: 'image' },
				multiple: true
			});
			frame.on('select', function () {
				const selection = frame.state().get('selection');
				selection.each(function (attachment) {
					const data = attachment.toJSON();
					if (!data.id || list.querySelector('[data-id="' + data.id + '"]')) return;
					const item = document.createElement('div');
					item.className = 'kukin-product-image-item';
					item.draggable = true;
					item.dataset.id = data.id;
					item.style.cssText = 'width:170px;padding:8px;border:1px solid #c3c4c7;background:#fff;cursor:move';
					const img = document.createElement('img');
					img.src = (data.sizes && data.sizes.large ? data.sizes.large.url : data.url);
					img.alt = '';
					img.style.cssText = 'display:block;width:100%;height:150px;object-fit:contain;background:#f6f7f7';
					const p = document.createElement('p');
					p.style.margin = '8px 0 0';
					const remove = document.createElement('button');
					remove.type = 'button';
					remove.className = 'button-link-delete kukin-remove-product-image';
					remove.textContent = 'Remove from this draft';
					p.appendChild(remove);
					item.appendChild(img);
					item.appendChild(p);
					list.appendChild(item);
				});
				sync();
			});
			frame.open();
		});
		sync();
	})();
	</script>
	<?php

	foreach ( array( 'en' => 'English', 'es' => 'Español' ) as $lang => $label ) {
		$data = get_post_meta( $post->ID, '_kukin_product_seo_' . $lang, true );
		$data = is_array( $data ) ? $data : array();
		echo '<hr /><h3>' . esc_html( $label . ' SEO' ) . '</h3>';
		$fields = array(
			'title' => __( 'SEO title', 'kukin-ai-marketing' ),
			'description' => __( 'SEO description', 'kukin-ai-marketing' ),
			'keywords' => __( 'SEO keywords', 'kukin-ai-marketing' ),
			'image_alt' => __( 'Product image ALT (shared by all selected images)', 'kukin-ai-marketing' ),
		);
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
}

add_action( 'save_post_kukin_product_copy', 'kukin_ai_save_product_copy_metabox', 10, 1 );

/**
 * Save the selected attachment IDs and shared bilingual SEO values.
 *
 * @param int $post_id Draft post ID.
 * @return void
 */
function kukin_ai_save_product_copy_metabox( $post_id ) {
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) { return; }
	if ( ! isset( $_POST['kukin_product_copy_editorial_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kukin_product_copy_editorial_nonce'] ) ), 'kukin_save_product_copy_editorial' ) ) { return; }
	if ( ! current_user_can( 'edit_post', $post_id ) ) { return; }

	if ( isset( $_POST['_kukin_product_image_ids'] ) ) {
		$raw_ids = json_decode( sanitize_text_field( wp_unslash( $_POST['_kukin_product_image_ids'] ) ), true );
		$selected = array();
		if ( is_array( $raw_ids ) ) {
			foreach ( $raw_ids as $raw_id ) {
				$image_id = absint( $raw_id );
				if ( $image_id && wp_attachment_is_image( $image_id ) ) {
					$url = wp_get_attachment_url( $image_id );
					if ( $url ) {
						$selected[] = array(
							'id' => $image_id,
							'url' => esc_url_raw( $url ),
							'alt' => get_post_meta( $image_id, '_wp_attachment_image_alt', true ),
						);
					}
				}
			}
		}
		update_post_meta( $post_id, '_kukin_product_images', $selected );
	}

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
}
