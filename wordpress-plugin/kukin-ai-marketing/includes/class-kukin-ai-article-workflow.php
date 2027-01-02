<?php
/**
 * Article draft workflow, bilingual editor, copy/move actions and public export.
 *
 * @package KUKIN_AI_Marketing
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class KUKIN_AI_Marketing_Article_Workflow {
	const DRAFT_TYPE = 'kukin_product_copy';
	const LIVE_TYPE  = 'kukin_insight';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'remove_native_editor' ), 99 );
		add_action( 'add_meta_boxes', array( __CLASS__, 'register_editor_boxes' ), 99, 2 );
		add_action( 'add_meta_boxes_' . self::DRAFT_TYPE, array( __CLASS__, 'register_editor_boxes_for_post' ), 99, 1 );
		add_action( 'add_meta_boxes_' . self::LIVE_TYPE, array( __CLASS__, 'register_editor_boxes_for_post' ), 99, 1 );
		add_action( 'added_post_meta', array( __CLASS__, 'initialize_generated_draft' ), 10, 4 );
		add_action( 'admin_notices', array( __CLASS__, 'render_workflow_notice' ) );
		add_action( 'admin_init', array( __CLASS__, 'redirect_new_insight_to_drafts' ) );
		add_action( 'admin_footer-post.php', array( __CLASS__, 'render_metabox_hide_controls' ) );
		add_action( 'admin_footer-post-new.php', array( __CLASS__, 'render_metabox_hide_controls' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_editor_assets' ) );
		add_action( 'save_post_' . self::DRAFT_TYPE, array( __CLASS__, 'save_editor_fields' ), 20, 2 );
		add_action( 'save_post_' . self::LIVE_TYPE, array( __CLASS__, 'save_editor_fields' ), 20, 2 );
		add_filter( 'post_row_actions', array( __CLASS__, 'draft_row_actions' ), 10, 2 );
		add_filter( 'post_row_actions', array( __CLASS__, 'insight_row_actions' ), 11, 2 );
		add_action( 'admin_post_kukin_article_copy', array( __CLASS__, 'copy_article' ) );
		add_action( 'admin_post_kukin_article_move', array( __CLASS__, 'move_draft' ) );
		add_action( 'admin_post_kukin_article_unpublish', array( __CLASS__, 'unpublish_article' ) );
		add_action( 'admin_post_kukin_article_move_live', array( __CLASS__, 'move_insight_language' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'filter_admin_lists' ) );
		add_filter( 'views_edit-' . self::DRAFT_TYPE, array( __CLASS__, 'draft_views' ) );
		add_filter( 'views_edit-' . self::LIVE_TYPE, array( __CLASS__, 'insight_views' ) );
		add_filter( 'manage_' . self::LIVE_TYPE . '_posts_columns', array( __CLASS__, 'insight_columns' ) );
		add_action( 'manage_' . self::LIVE_TYPE . '_posts_custom_column', array( __CLASS__, 'render_insight_column' ), 10, 2 );
		add_filter( 'wp_untrash_post_status', array( __CLASS__, 'restore_as_draft' ), 10, 3 );
		add_action( 'untrash_post', array( __CLASS__, 'restore_insight_to_drafts' ) );
		add_filter( 'bulk_actions-edit-' . self::LIVE_TYPE, array( __CLASS__, 'remove_insight_trash_bulk_action' ) );
		add_action( 'transition_post_status', array( __CLASS__, 'capture_publish_action' ), 20, 3 );
		add_action( 'rest_api_init', array( __CLASS__, 'register_export_route' ) );
	}

	public static function redirect_new_insight_to_drafts() {
		global $pagenow;
		if ( 'post-new.php' !== $pagenow || ! isset( $_GET['post_type'] ) || self::LIVE_TYPE !== sanitize_key( wp_unslash( $_GET['post_type'] ) ) ) { return; }
		wp_safe_redirect( admin_url( 'post-new.php?post_type=' . self::DRAFT_TYPE ) );
		exit;
	}

	public static function remove_native_editor() {
		remove_post_type_support( self::DRAFT_TYPE, 'editor' );
		remove_post_type_support( self::LIVE_TYPE, 'editor' );
		remove_post_type_support( self::DRAFT_TYPE, 'title' );
		remove_post_type_support( self::LIVE_TYPE, 'title' );
	}

	public static function initialize_generated_draft( $meta_id, $post_id, $meta_key, $meta_value ) {
		if ( '_kukin_ai_original_product_copy' !== $meta_key || ! is_array( $meta_value ) || self::DRAFT_TYPE !== get_post_type( $post_id ) ) { return; }
		if ( self::language_is_removed( $post_id, 'en' ) ) { /* The user permanently removed this language from this article. */ }
		elseif ( ! empty( $meta_value['title_en'] ) ) {
			update_post_meta( $post_id, '_kukin_article_title_en', sanitize_text_field( $meta_value['title_en'] ) );
			wp_update_post( array( 'ID' => $post_id, 'post_title' => sanitize_text_field( $meta_value['title_en'] ), 'post_name' => sanitize_title( $meta_value['title_en'] ) ) );
		}
		if ( ! self::language_is_removed( $post_id, 'es' ) && ! empty( $meta_value['title_es'] ) ) { update_post_meta( $post_id, '_kukin_article_title_es', sanitize_text_field( $meta_value['title_es'] ) ); }
		foreach ( array( 'en', 'es' ) as $lang ) {
			if ( self::language_is_removed( $post_id, $lang ) ) { continue; }
			$body = '';
			$short = isset( $meta_value['short_copy_' . $lang] ) ? trim( (string) $meta_value['short_copy_' . $lang] ) : '';
			$long = isset( $meta_value['long_copy_' . $lang] ) ? (string) $meta_value['long_copy_' . $lang] : '';
			if ( '' !== $short ) { $body .= '<p>' . esc_html( $short ) . '</p>'; }
			$body .= wp_kses_post( $long );
			update_post_meta( $post_id, '_kukin_article_content_' . $lang, $body );
		}
		if ( ! get_post_meta( $post_id, '_kukin_draft_bucket', true ) ) { update_post_meta( $post_id, '_kukin_draft_bucket', 'en' ); }
	}

	public static function render_workflow_notice() {
		$user_id = get_current_user_id();
		if ( ! $user_id ) { return; }
		$key = 'kukin_article_publish_language_notice_' . $user_id;
		if ( ! get_transient( $key ) ) { return; }
		delete_transient( $key );
		echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'This article was kept as a draft. Before publishing, keep exactly one language: remove the other language content and its SEO fields, then save and publish again.', 'kukin-ai-marketing' ) . '</p></div>';
	}

	public static function enqueue_editor_assets( $hook ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && in_array( $screen->post_type, array( self::DRAFT_TYPE, self::LIVE_TYPE ), true ) && in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			wp_enqueue_editor();
			wp_enqueue_media();
		}
	}

	private static function language_is_removed( $post_id, $lang ) {
		return '1' === (string) get_post_meta( $post_id, '_kukin_language_removed_' . $lang, true );
	}

	private static function language_has_seo( $post_id, $lang ) {
		if ( self::language_is_removed( $post_id, $lang ) ) { return false; }
		$data = get_post_meta( $post_id, '_kukin_product_seo_' . $lang, true );
		if ( ! is_array( $data ) ) { return false; }
		foreach ( array( 'title', 'description', 'keywords', 'image_alt' ) as $field ) {
			if ( isset( $data[ $field ] ) && '' !== trim( (string) $data[ $field ] ) ) { return true; }
		}
		return false;
	}

	private static function language_has_editor_data( $post, $lang ) {
		if ( self::language_is_removed( $post->ID, $lang ) ) { return false; }
		$title = trim( (string) get_post_meta( $post->ID, '_kukin_article_title_' . $lang, true ) );
		$content = trim( (string) self::content_value( $post, $lang ) );
		return '' !== $title || '' !== $content;
	}

	public static function register_editor_boxes_for_post( $post ) {
		if ( ! $post instanceof WP_Post ) { return; }
		self::register_editor_boxes( $post->post_type, $post );
	}

	public static function register_editor_boxes( $post_type = '', $post = null ) {
		// WordPress fires both the generic and post-type-specific meta-box hooks.
		// Accept either callback signature so custom editor panels are never skipped.
		if ( $post_type instanceof WP_Post && null === $post ) {
			$post = $post_type;
			$post_type = $post->post_type;
		}
		if ( ! $post instanceof WP_Post ) { return; }
		foreach ( array( self::DRAFT_TYPE, self::LIVE_TYPE ) as $type ) {
			if ( $type !== $post_type ) { continue; }
			remove_meta_box( 'kukin-product-copy-source', $type, 'normal' );
			remove_meta_box( 'kukin-insight-bilingual', $type, 'normal' );
			remove_meta_box( 'kukin-insight-original', $type, 'normal' );

			$is_new = 'auto-draft' === $post->post_status;
			foreach ( array( 'en', 'es' ) as $lang ) {
				if ( $is_new || self::language_has_editor_data( $post, $lang ) ) {
					$number = 'en' === $lang ? '1' : '2';
					$label = 'en' === $lang ? __( 'English Content Editor', 'kukin-ai-marketing' ) : __( 'Spanish Content Editor', 'kukin-ai-marketing' );
					add_meta_box( 'kukin-article-' . $lang . '-content', $number . '. ' . $label, array( __CLASS__, 'render_content_box' ), $type, 'normal', 'high', array( 'lang' => $lang ) );
				}
				if ( $is_new || self::language_has_editor_data( $post, $lang ) || self::language_has_seo( $post->ID, $lang ) ) {
					$number = 'en' === $lang ? '3' : '4';
					$label = 'en' === $lang ? __( 'English SEO', 'kukin-ai-marketing' ) : __( 'Spanish SEO', 'kukin-ai-marketing' );
					add_meta_box( 'kukin-article-' . $lang . '-seo', $number . '. ' . $label, array( __CLASS__, 'render_seo_box' ), $type, 'normal', 'default', array( 'lang' => $lang ) );
				}
			}
			add_meta_box( 'kukin-article-images', __( '5. Product Images', 'kukin-ai-marketing' ), array( __CLASS__, 'render_images_box' ), $type, 'normal', 'default' );
			add_meta_box( 'kukin-article-suggestions', __( '6. AI Suggestions', 'kukin-ai-marketing' ), array( __CLASS__, 'render_suggestions_box' ), $type, 'normal', 'low' );
		}
	}

	private static function content_value( $post, $lang ) {
		if ( self::language_is_removed( $post->ID, $lang ) ) { return ''; }
		$key = '_kukin_article_content_' . $lang;
		$value = get_post_meta( $post->ID, $key, true );
		// An existing empty meta value is an intentional deletion. Never restore it
		// from the legacy bilingual post_content during a later editor refresh.
		if ( metadata_exists( 'post', $post->ID, $key ) ) { return is_string( $value ) ? $value : ''; }
		// One-time compatibility migration from the bilingual editor body used in v0.4.x.
		$body = (string) $post->post_content;
		$pattern = 'en' === $lang
			? '/<h2[^>]*>\s*English\s*<\/h2>(.*?)(?=<hr\s*\/?\s*>\s*<h2[^>]*>\s*(?:Español|Spanish)\s*<\/h2>|$)/is'
			: '/<h2[^>]*>\s*(?:Español|Spanish)\s*<\/h2>(.*)$/is';
		if ( preg_match( $pattern, $body, $matches ) ) { return trim( $matches[1] ); }
		return '';
	}

	public static function render_content_box( $post, $box ) {
		wp_nonce_field( 'kukin_save_article_editor', 'kukin_article_editor_nonce' );
		$lang = isset( $box['args']['lang'] ) ? $box['args']['lang'] : 'en';
		$value = self::content_value( $post, $lang );
		$editor_id = 'kukin-article-content-' . $lang;
		$title_meta_key = '_kukin_article_title_' . $lang;
		$title = get_post_meta( $post->ID, $title_meta_key, true );
		// Use legacy generated data only when this title meta has never been created.
		// An intentionally cleared title must remain blank so the other language can take precedence.
		if ( ! metadata_exists( 'post', $post->ID, $title_meta_key ) ) {
			$original = get_post_meta( $post->ID, '_kukin_ai_original_product_copy', true );
			if ( is_array( $original ) && ! empty( $original[ 'title_' . $lang ] ) ) { $title = $original[ 'title_' . $lang ]; }
		}
		echo '<p><label><strong>' . esc_html( 'en' === $lang ? __( 'English article title', 'kukin-ai-marketing' ) : __( 'Spanish article title', 'kukin-ai-marketing' ) ) . '</strong></label><input class="large-text" type="text" name="_kukin_article_title_' . esc_attr( $lang ) . '" value="' . esc_attr( $title ) . '" /></p>';
		wp_editor( $value, $editor_id, array(
			'textarea_name' => '_kukin_article_content_' . $lang,
			'textarea_rows' => 14,
			'media_buttons' => false,
			'teeny' => false,
			'quicktags' => true,
		) );
	}

	public static function render_seo_box( $post, $box ) {
		$lang = isset( $box['args']['lang'] ) ? $box['args']['lang'] : 'en';
		$data = get_post_meta( $post->ID, '_kukin_product_seo_' . $lang, true );
		$data = is_array( $data ) ? $data : array();
		$fields = array(
			'title' => __( 'SEO title', 'kukin-ai-marketing' ),
			'description' => __( 'SEO description', 'kukin-ai-marketing' ),
			'keywords' => __( 'SEO keywords', 'kukin-ai-marketing' ),
			'image_alt' => __( 'Shared image ALT for this language', 'kukin-ai-marketing' ),
		);
		foreach ( $fields as $field => $label ) {
			$value = isset( $data[ $field ] ) ? $data[ $field ] : '';
			$name = '_kukin_product_seo_' . $lang . '[' . $field . ']';
			echo '<p><label><strong>' . esc_html( $label ) . '</strong></label>';
			if ( 'description' === $field ) {
				echo '<textarea class="large-text" rows="3" name="' . esc_attr( $name ) . '">' . esc_textarea( $value ) . '</textarea>';
			} else {
				echo '<input class="large-text" type="text" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" />';
			}
			echo '</p>';
		}
	}

	public static function render_images_box( $post ) {
		wp_nonce_field( 'kukin_save_article_editor', 'kukin_article_editor_nonce' );
		$images = get_post_meta( $post->ID, '_kukin_product_images', true );
		$images = is_array( $images ) ? $images : array();
		$ids = array();
		foreach ( $images as $image ) {
			$id = isset( $image['id'] ) ? absint( $image['id'] ) : 0;
			if ( $id && wp_attachment_is_image( $id ) ) { $ids[] = $id; }
		}
		echo '<input type="hidden" name="_kukin_product_image_ids" id="kukin-product-image-ids" value="' . esc_attr( wp_json_encode( array_values( array_unique( $ids ) ) ) ) . '" />';
		echo '<p>' . esc_html__( 'Removing an image here only removes it from this article. It never deletes the original Media Library attachment or changes the WooCommerce product.', 'kukin-ai-marketing' ) . '</p>';
		echo '<div id="kukin-product-image-list" style="display:flex;flex-wrap:wrap;gap:14px;margin:12px 0">';
		foreach ( array_values( array_unique( $ids ) ) as $id ) {
			$url = wp_get_attachment_image_url( $id, 'large' );
			if ( ! $url ) { continue; }
			echo '<div class="kukin-product-image-item" draggable="true" data-id="' . esc_attr( $id ) . '" style="width:190px;padding:8px;border:1px solid #c3c4c7;background:#fff;cursor:move">';
			echo '<img src="' . esc_url( $url ) . '" alt="" style="display:block;width:100%;height:160px;object-fit:contain;background:#f6f7f7" />';
			echo '<p><button type="button" class="button-link-delete kukin-remove-product-image">' . esc_html__( 'Remove from this article', 'kukin-ai-marketing' ) . '</button></p></div>';
		}
		echo '</div><button type="button" class="button" id="kukin-add-product-images">' . esc_html__( 'Add images from Media Library', 'kukin-ai-marketing' ) . '</button>';
		?>
		<script>
		(function(){const list=document.getElementById('kukin-product-image-list'),hidden=document.getElementById('kukin-product-image-ids'),add=document.getElementById('kukin-add-product-images');if(!list||!hidden||!add||list.dataset.ready==='1')return;list.dataset.ready='1';function sync(){hidden.value=JSON.stringify(Array.from(list.querySelectorAll('.kukin-product-image-item')).map(x=>Number(x.dataset.id)).filter(Boolean));}list.addEventListener('click',e=>{const b=e.target.closest('.kukin-remove-product-image');if(b){b.closest('.kukin-product-image-item').remove();sync();}});let drag=null;list.addEventListener('dragstart',e=>{drag=e.target.closest('.kukin-product-image-item');});list.addEventListener('dragover',e=>{e.preventDefault();const t=e.target.closest('.kukin-product-image-item');if(drag&&t&&drag!==t){const r=t.getBoundingClientRect();list.insertBefore(drag,e.clientX>r.left+r.width/2?t.nextSibling:t);}});list.addEventListener('dragend',sync);add.addEventListener('click',()=>{if(!window.wp||!wp.media)return;const frame=wp.media({title:'Select article images',button:{text:'Use selected images'},library:{type:'image'},multiple:true});frame.on('select',()=>{frame.state().get('selection').each(a=>{const d=a.toJSON();if(!d.id||list.querySelector('[data-id="'+d.id+'"]'))return;const item=document.createElement('div');item.className='kukin-product-image-item';item.draggable=true;item.dataset.id=d.id;item.style.cssText='width:190px;padding:8px;border:1px solid #c3c4c7;background:#fff;cursor:move';const img=document.createElement('img');img.src=d.sizes&&d.sizes.large?d.sizes.large.url:d.url;img.style.cssText='display:block;width:100%;height:160px;object-fit:contain;background:#f6f7f7';const p=document.createElement('p'),b=document.createElement('button');b.type='button';b.className='button-link-delete kukin-remove-product-image';b.textContent='Remove from this article';p.appendChild(b);item.appendChild(img);item.appendChild(p);list.appendChild(item);});sync();});frame.open();});sync();})();
		</script>
		<?php
	}

	public static function render_suggestions_box( $post ) {
		$notes = get_post_meta( $post->ID, '_kukin_ai_review_notes', true );
		$notes = is_array( $notes ) ? $notes : array();
		if ( ! $notes ) { echo '<p>' . esc_html__( 'There are no additional AI suggestions requiring review.', 'kukin-ai-marketing' ) . '</p>'; return; }
		echo '<ul>';
		foreach ( $notes as $note ) {
			$claim = isset( $note['claim'] ) ? $note['claim'] : '';
			$reason = isset( $note['reason'] ) ? $note['reason'] : '';
			echo '<li><strong>' . esc_html( $claim ) . '</strong> — ' . esc_html( $reason ) . '</li>';
		}
		echo '</ul>';
	}

	private static function sync_draft_admin_title( $post_id, $lang = '' ) {
		$english = trim( (string) get_post_meta( $post_id, '_kukin_article_title_en', true ) );
		$spanish = trim( (string) get_post_meta( $post_id, '_kukin_article_title_es', true ) );
		$title = '' !== $english ? $english : $spanish;
		if ( '' === $title ) { return; }
		$current = get_the_title( $post_id );
		$suffix = '';
		if ( preg_match( '/( COPY(?: \\d+)?)$/', $current, $match ) ) { $suffix = $match[1]; }
		$display = $title . $suffix;
		if ( $display !== $current ) { wp_update_post( array( 'ID' => $post_id, 'post_title' => $display, 'post_name' => sanitize_title( $display ) ) ); }
	}

	public static function save_editor_fields( $post_id, $post ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) { return; }
		if ( ! isset( $_POST['kukin_article_editor_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kukin_article_editor_nonce'] ) ), 'kukin_save_article_editor' ) ) { return; }
		static $saving = array();
		if ( isset( $saving[ $post_id ] ) ) { return; }
		$saving[ $post_id ] = true;
		$remove_languages = isset( $_POST['_kukin_remove_language'] ) && is_array( $_POST['_kukin_remove_language'] ) ? wp_unslash( $_POST['_kukin_remove_language'] ) : array();
		foreach ( array( 'en', 'es' ) as $removed_lang ) {
			if ( isset( $remove_languages[ $removed_lang ] ) && '1' === (string) $remove_languages[ $removed_lang ] ) {
				delete_post_meta( $post_id, '_kukin_article_title_' . $removed_lang );
				delete_post_meta( $post_id, '_kukin_article_content_' . $removed_lang );
				delete_post_meta( $post_id, '_kukin_product_seo_' . $removed_lang );
				update_post_meta( $post_id, '_kukin_language_removed_' . $removed_lang, '1' );
			}
		}
		if ( isset( $_POST['_kukin_product_image_ids'] ) ) {
			$raw_ids = json_decode( sanitize_text_field( wp_unslash( $_POST['_kukin_product_image_ids'] ) ), true );
			$selected = array();
			if ( is_array( $raw_ids ) ) {
				foreach ( $raw_ids as $raw_id ) {
					$image_id = absint( $raw_id );
					$url = $image_id && wp_attachment_is_image( $image_id ) ? wp_get_attachment_url( $image_id ) : false;
					if ( $url ) { $selected[] = array( 'id' => $image_id, 'url' => esc_url_raw( $url ), 'alt' => get_post_meta( $image_id, '_wp_attachment_image_alt', true ) ); }
				}
			}
			update_post_meta( $post_id, '_kukin_product_images', $selected );
		}
		foreach ( array( 'en', 'es' ) as $lang ) {
			if ( self::language_is_removed( $post_id, $lang ) ) { continue; }
			$title_key = '_kukin_article_title_' . $lang;
			if ( isset( $_POST[ $title_key ] ) ) { update_post_meta( $post_id, $title_key, sanitize_text_field( wp_unslash( $_POST[ $title_key ] ) ) ); }
			$key = '_kukin_article_content_' . $lang;
			if ( isset( $_POST[ $key ] ) ) {
				$content = wp_kses_post( wp_unslash( $_POST[ $key ] ) );
				update_post_meta( $post_id, $key, $content );
			}
			$seo_key = '_kukin_product_seo_' . $lang;
			if ( isset( $_POST[ $seo_key ] ) && is_array( $_POST[ $seo_key ] ) ) {
				$input = wp_unslash( $_POST[ $seo_key ] );
				$seo = array(
					'title' => isset( $input['title'] ) ? sanitize_text_field( $input['title'] ) : '',
					'description' => isset( $input['description'] ) ? sanitize_textarea_field( $input['description'] ) : '',
					'keywords' => isset( $input['keywords'] ) ? sanitize_text_field( $input['keywords'] ) : '',
					'image_alt' => isset( $input['image_alt'] ) ? sanitize_text_field( $input['image_alt'] ) : '',
				);
				$has_values = false;
				foreach ( $seo as $seo_value ) { if ( '' !== trim( (string) $seo_value ) ) { $has_values = true; break; } }
				if ( $has_values ) { update_post_meta( $post_id, $seo_key, $seo ); }
				else { delete_post_meta( $post_id, $seo_key ); }
			}
		}
		$en = get_post_meta( $post_id, '_kukin_article_content_en', true );
		$es = get_post_meta( $post_id, '_kukin_article_content_es', true );
		$body = '';
		if ( '' !== trim( (string) $en ) ) { $body .= '<h2>English</h2>' . wp_kses_post( $en ); }
		if ( '' !== trim( (string) $es ) ) { $body .= '<hr /><h2>Español</h2>' . wp_kses_post( $es ); }
		if ( self::LIVE_TYPE === $post->post_type ) {
			$lang = get_post_meta( $post_id, '_kukin_article_language', true );
			$title = get_post_meta( $post_id, '_kukin_article_title_' . ( 'es' === $lang ? 'es' : 'en' ), true );
			if ( $title ) { wp_update_post( array( 'ID' => $post_id, 'post_title' => $title, 'post_name' => sanitize_title( $title ) ) ); }
			update_post_meta( $post_id, '_kukin_article_sync_state', 'pending' );
		} else {
			self::sync_draft_admin_title( $post_id );
			if ( ! get_post_meta( $post_id, '_kukin_draft_bucket', true ) ) { update_post_meta( $post_id, '_kukin_draft_bucket', 'en' ); }
		}
		if ( $body !== (string) $post->post_content ) {
			wp_update_post( array( 'ID' => $post_id, 'post_content' => $body ) );
		}
		unset( $saving[ $post_id ] );
	}

	public static function draft_row_actions( $actions, $post ) {
		if ( self::DRAFT_TYPE !== $post->post_type || 'draft' !== $post->post_status ) { return $actions; }
		$copy_url = wp_nonce_url( admin_url( 'admin-post.php?action=kukin_article_copy&post=' . $post->ID ), 'kukin_article_copy_' . $post->ID );
		$target = 'es' === get_post_meta( $post->ID, '_kukin_draft_bucket', true ) ? 'en' : 'es';
		$label = 'es' === $target ? __( 'Move to Spanish Drafts', 'kukin-ai-marketing' ) : __( 'Move to English Drafts', 'kukin-ai-marketing' );
		$move_url = wp_nonce_url( admin_url( 'admin-post.php?action=kukin_article_move&post=' . $post->ID . '&bucket=' . $target ), 'kukin_article_move_' . $post->ID );
		$actions['kukin_copy'] = '<a href="' . esc_url( $copy_url ) . '">' . esc_html__( 'Copy', 'kukin-ai-marketing' ) . '</a>';
		$actions['kukin_move'] = '<a href="' . esc_url( $move_url ) . '">' . esc_html( $label ) . '</a>';
		return $actions;
	}

	public static function insight_row_actions( $actions, $post ) {
		if ( self::LIVE_TYPE !== $post->post_type || 'publish' !== $post->post_status ) { return $actions; }
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=kukin_article_unpublish&post=' . $post->ID ), 'kukin_article_unpublish_' . $post->ID );
		$target = 'es' === get_post_meta( $post->ID, '_kukin_article_language', true ) ? 'en' : 'es';
		$move_url = wp_nonce_url( admin_url( 'admin-post.php?action=kukin_article_move_live&post=' . $post->ID . '&language=' . $target ), 'kukin_article_move_live_' . $post->ID );
		$copy_url = wp_nonce_url( admin_url( 'admin-post.php?action=kukin_article_copy&post=' . $post->ID ), 'kukin_article_copy_' . $post->ID );
		$actions['kukin_copy'] = '<a href="' . esc_url( $copy_url ) . '">' . esc_html__( 'Copy to Drafts', 'kukin-ai-marketing' ) . '</a>';
		$actions['kukin_move_language'] = '<a href="' . esc_url( $move_url ) . '">' . esc_html( 'es' === $target ? __( 'Move to Spanish Insights', 'kukin-ai-marketing' ) : __( 'Move to English Insights', 'kukin-ai-marketing' ) ) . '</a>';
		$actions['kukin_unpublish'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Unpublish', 'kukin-ai-marketing' ) . '</a>';
		return $actions;
	}

	private static function redirect_list( $type, $bucket = '' ) {
		$url = admin_url( 'edit.php?post_type=' . $type );
		if ( '' !== $bucket ) { $url = add_query_arg( 'kukin_bucket', $bucket, $url ); }
		wp_safe_redirect( $url );
		exit;
	}

	public static function copy_article() {
		$id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		check_admin_referer( 'kukin_article_copy_' . $id );
		if ( ! $id || ! current_user_can( 'edit_post', $id ) ) { wp_die( esc_html__( 'You cannot copy this article.', 'kukin-ai-marketing' ) ); }
		$source = get_post( $id );
		if ( ! $source || ! in_array( $source->post_type, array( self::DRAFT_TYPE, self::LIVE_TYPE ), true ) || ! in_array( $source->post_status, array( 'draft', 'publish' ), true ) ) { wp_die( esc_html__( 'Only draft or published articles can be copied.', 'kukin-ai-marketing' ) ); }
		$root = preg_replace( '/ COPY(?: \d+)?$/', '', $source->post_title );
		$existing = get_posts( array( 'post_type' => self::DRAFT_TYPE, 'post_status' => array( 'draft', 'publish', 'private', 'pending', 'future' ), 'posts_per_page' => -1, 'fields' => 'ids', 's' => $root ) );
		$used = array();
		foreach ( $existing as $existing_id ) {
			$title = get_the_title( $existing_id );
			if ( $title === $root . ' COPY' ) { $used[1] = true; }
			if ( preg_match( '/^' . preg_quote( $root, '/' ) . ' COPY (\d+)$/', $title, $m ) ) { $used[(int) $m[1]] = true; }
		}
		$number = 1;
		while ( isset( $used[ $number ] ) ) { $number++; }
		$title = $root . ( 1 === $number ? ' COPY' : ' COPY ' . $number );
		$new_id = wp_insert_post( array(
			'post_type' => self::DRAFT_TYPE,
			'post_status' => 'draft',
			'post_title' => $title,
			'post_content' => $source->post_content,
			'post_author' => get_current_user_id(),
		), true );
		if ( is_wp_error( $new_id ) ) { wp_die( esc_html__( 'The article copy could not be created.', 'kukin-ai-marketing' ) ); }
		$all_meta = get_post_meta( $id );
		foreach ( $all_meta as $key => $values ) {
			if ( in_array( $key, array( '_edit_lock', '_edit_last' ), true ) ) { continue; }
			foreach ( $values as $value ) { add_post_meta( $new_id, $key, maybe_unserialize( $value ) ); }
		}
		update_post_meta( $new_id, '_kukin_draft_bucket', 'en' );
		wp_update_post( array( 'ID' => $new_id, 'post_title' => $title, 'post_name' => sanitize_title( $title ) ) );
		delete_post_meta( $new_id, '_kukin_article_language' );
		delete_post_meta( $new_id, '_kukin_article_sync_state' );
		// A copied article is a new independent record; language removals apply
		// only to the source article and must not be inherited by the copy.
		delete_post_meta( $new_id, '_kukin_language_removed_en' );
		delete_post_meta( $new_id, '_kukin_language_removed_es' );
		update_post_meta( $new_id, '_kukin_article_copy_source_id', $id );
		self::redirect_list( self::DRAFT_TYPE, 'en' );
	}

	public static function move_draft() {
		$id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		$bucket = isset( $_GET['bucket'] ) ? sanitize_key( wp_unslash( $_GET['bucket'] ) ) : '';
		check_admin_referer( 'kukin_article_move_' . $id );
		if ( ! $id || ! in_array( $bucket, array( 'en', 'es' ), true ) || ! current_user_can( 'edit_post', $id ) ) { wp_die( esc_html__( 'Invalid article move request.', 'kukin-ai-marketing' ) ); }
		$post = get_post( $id );
		if ( ! $post || self::DRAFT_TYPE !== $post->post_type || 'draft' !== $post->post_status ) { wp_die( esc_html__( 'Only draft articles can be moved between draft lists.', 'kukin-ai-marketing' ) ); }
		// Draft buckets are organizational only. Preserve all content and SEO fields.
		update_post_meta( $id, '_kukin_draft_bucket', $bucket );
		self::sync_draft_admin_title( $id );
		self::redirect_list( self::DRAFT_TYPE, $bucket );
	}

	public static function unpublish_article() {
		$id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		check_admin_referer( 'kukin_article_unpublish_' . $id );
		if ( ! $id || ! current_user_can( 'edit_post', $id ) ) { wp_die( esc_html__( 'You cannot unpublish this article.', 'kukin-ai-marketing' ) ); }
		$post = get_post( $id );
		if ( ! $post || self::LIVE_TYPE !== $post->post_type || 'publish' !== $post->post_status ) { wp_die( esc_html__( 'Only published Insights can be unpublished.', 'kukin-ai-marketing' ) ); }
		$lang = get_post_meta( $id, '_kukin_article_language', true );
		wp_update_post( array( 'ID' => $id, 'post_type' => self::DRAFT_TYPE, 'post_status' => 'draft' ) );
		update_post_meta( $id, '_kukin_draft_bucket', 'es' === $lang ? 'es' : 'en' );
		update_post_meta( $id, '_kukin_article_sync_state', 'pending' );
		self::redirect_list( self::DRAFT_TYPE, 'es' === $lang ? 'es' : 'en' );
	}

	public static function move_insight_language() {
		$id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		$lang = isset( $_GET['language'] ) ? sanitize_key( wp_unslash( $_GET['language'] ) ) : '';
		check_admin_referer( 'kukin_article_move_live_' . $id );
		if ( ! $id || ! in_array( $lang, array( 'en', 'es' ), true ) || ! current_user_can( 'edit_post', $id ) ) { wp_die( esc_html__( 'Invalid Insights language move.', 'kukin-ai-marketing' ) ); }
		$post = get_post( $id );
		if ( ! $post || self::LIVE_TYPE !== $post->post_type || 'publish' !== $post->post_status ) { wp_die( esc_html__( 'Only published Insights can be moved between language sections.', 'kukin-ai-marketing' ) ); }
		// Language sections are editorial buckets only. The user decides whether
		// the article content matches the destination; preserve every language field.
		update_post_meta( $id, '_kukin_article_language', $lang );
		update_post_meta( $id, '_kukin_article_sync_state', 'pending' );
		update_post_meta( $id, '_kukin_article_sync_state', 'pending' );
		self::redirect_list( self::LIVE_TYPE, $lang );
	}

	public static function filter_admin_lists( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() ) { return; }
		$type = $query->get( 'post_type' );
		if ( self::DRAFT_TYPE === $type && 'trash' !== $query->get( 'post_status' ) ) {
			$bucket = isset( $_GET['kukin_bucket'] ) ? sanitize_key( wp_unslash( $_GET['kukin_bucket'] ) ) : 'en';
			if ( in_array( $bucket, array( 'en', 'es' ), true ) ) {
				$meta_query = array( array( 'key' => '_kukin_draft_bucket', 'value' => $bucket ) );
				if ( 'en' === $bucket ) { $meta_query = array( 'relation' => 'OR', $meta_query[0], array( 'key' => '_kukin_draft_bucket', 'compare' => 'NOT EXISTS' ) ); }
				$query->set( 'meta_query', $meta_query );
			}
		}
		if ( self::LIVE_TYPE === $type && 'trash' !== $query->get( 'post_status' ) ) {
			$bucket = isset( $_GET['kukin_bucket'] ) ? sanitize_key( wp_unslash( $_GET['kukin_bucket'] ) ) : 'en';
			if ( in_array( $bucket, array( 'en', 'es' ), true ) ) {
				$query->set( 'meta_query', array( array( 'key' => '_kukin_article_language', 'value' => $bucket ) ) );
			}
		}
	}

	public static function draft_views( $views ) {
		foreach ( array( 'all', 'publish', 'draft', 'pending', 'future', 'private' ) as $key ) { unset( $views[ $key ] ); }
		$base = admin_url( 'edit.php?post_type=' . self::DRAFT_TYPE );
		$current = isset( $_GET['kukin_bucket'] ) ? sanitize_key( wp_unslash( $_GET['kukin_bucket'] ) ) : 'en';
		$views['kukin_english'] = '<a class="' . ( 'en' === $current ? 'current' : '' ) . '" href="' . esc_url( add_query_arg( 'kukin_bucket', 'en', $base ) ) . '">' . esc_html__( 'English Drafts', 'kukin-ai-marketing' ) . '</a>';
		$views['kukin_spanish'] = '<a class="' . ( 'es' === $current ? 'current' : '' ) . '" href="' . esc_url( add_query_arg( 'kukin_bucket', 'es', $base ) ) . '">' . esc_html__( 'Spanish Drafts', 'kukin-ai-marketing' ) . '</a>';
		return $views;
	}

	public static function insight_views( $views ) {
		foreach ( array( 'all', 'publish', 'draft', 'pending', 'future', 'private' ) as $key ) { unset( $views[ $key ] ); }
		$base = admin_url( 'edit.php?post_type=' . self::LIVE_TYPE );
		$current = isset( $_GET['kukin_bucket'] ) ? sanitize_key( wp_unslash( $_GET['kukin_bucket'] ) ) : 'en';
		$views['kukin_english'] = '<a class="' . ( 'en' === $current ? 'current' : '' ) . '" href="' . esc_url( add_query_arg( 'kukin_bucket', 'en', $base ) ) . '">' . esc_html__( 'English Insights', 'kukin-ai-marketing' ) . '</a>';
		$views['kukin_spanish'] = '<a class="' . ( 'es' === $current ? 'current' : '' ) . '" href="' . esc_url( add_query_arg( 'kukin_bucket', 'es', $base ) ) . '">' . esc_html__( 'Spanish Insights', 'kukin-ai-marketing' ) . '</a>';
		return $views;
	}

	public static function render_metabox_hide_controls() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->post_type, array( self::DRAFT_TYPE, self::LIVE_TYPE ), true ) ) { return; }
		?>
		<script>
		(function(){
			var form=document.getElementById('post');
			function removeLanguage(lang){
				if(!window.confirm(lang==='en'?'Permanently remove the English editor and English SEO from this article? This cannot be undone.':'Permanently remove the Spanish editor and Spanish SEO from this article? This cannot be undone.'))return;
				var marker=form.querySelector('input[name="_kukin_remove_language['+lang+']"]');
				if(!marker){marker=document.createElement('input');marker.type='hidden';marker.name='_kukin_remove_language['+lang+']';marker.value='1';form.appendChild(marker);}
				['content','seo'].forEach(function(part){var box=document.getElementById('kukin-article-'+lang+'-'+part);if(box){box.remove();}});
				var save=form.querySelector('#save-post');
				if(save){save.click();}
				else if(form.querySelector('input[name="post_status"][value="publish"]')){var update=form.querySelector('#publish');if(update){update.click();}}
			}
			document.querySelectorAll('#poststuff .postbox').forEach(function(box){
				if(box.querySelector('.kukin-hide-box'))return;
				var header=box.querySelector('.postbox-header');if(!header)return;
				var button=document.createElement('button');button.type='button';button.className='button-link kukin-hide-box';button.textContent='×';button.setAttribute('aria-label','Hide or permanently remove this panel');button.style.cssText='float:right;margin:5px 10px 0 0;font-size:22px;line-height:20px;text-decoration:none';
				button.addEventListener('click',function(){
					var match=box.id.match(/^kukin-article-(en|es)-(content|seo)$/);
					if(match){removeLanguage(match[1]);return;}
					if(window.postboxes&&typeof postboxes.pbhide==='function'){postboxes.pbhide(box.id);}else{box.style.display='none';}
				});header.appendChild(button);
			});
		})();
		</script>
		<?php
	}

	public static function insight_columns( $columns ) {
		unset( $columns['date'] );
		$columns['kukin_last_modified'] = __( 'Last modified', 'kukin-ai-marketing' );
		return $columns;
	}

	public static function render_insight_column( $column, $post_id ) {
		if ( 'kukin_last_modified' === $column ) {
			$post = get_post( $post_id );
			echo esc_html( get_date_from_gmt( $post->post_modified_gmt, 'Y-m-d H:i' ) );
		}
	}

	public static function remove_insight_trash_bulk_action( $actions ) {
		unset( $actions['trash'], $actions['delete'] );
		return $actions;
	}

	public static function restore_insight_to_drafts( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || self::LIVE_TYPE !== $post->post_type ) { return; }
		$lang = get_post_meta( $post_id, '_kukin_article_language', true );
		wp_update_post( array( 'ID' => $post_id, 'post_type' => self::DRAFT_TYPE, 'post_status' => 'draft' ) );
		update_post_meta( $post_id, '_kukin_draft_bucket', 'es' === $lang ? 'es' : 'en' );
	}

	public static function restore_as_draft( $new_status, $post_id, $previous_status ) {
		$post = get_post( $post_id );
		if ( $post && in_array( $post->post_type, array( self::DRAFT_TYPE, self::LIVE_TYPE ), true ) ) { return 'draft'; }
		return $new_status;
	}

	public static function capture_publish_action( $new_status, $old_status, $post ) {
		if ( self::DRAFT_TYPE !== $post->post_type || 'publish' !== $new_status || 'publish' === $old_status ) { return; }
		$en = trim( (string) get_post_meta( $post->ID, '_kukin_article_content_en', true ) );
		$es = trim( (string) get_post_meta( $post->ID, '_kukin_article_content_es', true ) );
		$seo_en = get_post_meta( $post->ID, '_kukin_product_seo_en', true );
		$seo_es = get_post_meta( $post->ID, '_kukin_product_seo_es', true );
		$has_en_seo = is_array( $seo_en ) && ( ! empty( $seo_en['title'] ) || ! empty( $seo_en['description'] ) || ! empty( $seo_en['keywords'] ) || ! empty( $seo_en['image_alt'] ) );
		$has_es_seo = is_array( $seo_es ) && ( ! empty( $seo_es['title'] ) || ! empty( $seo_es['description'] ) || ! empty( $seo_es['keywords'] ) || ! empty( $seo_es['image_alt'] ) );
		// The selected Drafts bucket is the user's language decision.
		// Do not inspect or reject article text or SEO language during publishing.
		$lang = get_post_meta( $post->ID, '_kukin_draft_bucket', true );
		if ( ! in_array( $lang, array( 'en', 'es' ), true ) ) { $lang = 'en'; }
		$title = get_post_meta( $post->ID, '_kukin_article_title_' . $lang, true );
		if ( ! $title ) {
			$other = 'en' === $lang ? 'es' : 'en';
			$title = get_post_meta( $post->ID, '_kukin_article_title_' . $other, true );
		}
		if ( $title ) { wp_update_post( array( 'ID' => $post->ID, 'post_title' => $title, 'post_name' => sanitize_title( $title ) ) ); }
		update_post_meta( $post->ID, '_kukin_article_language', $lang );
		update_post_meta( $post->ID, '_kukin_article_sync_state', 'pending' );
		wp_update_post( array( 'ID' => $post->ID, 'post_type' => self::LIVE_TYPE ) );
	}

	public static function register_export_route() {
		register_rest_route( 'kukin-ai/v1', '/insights', array(
			'methods' => WP_REST_Server::READABLE,
			'permission_callback' => '__return_true',
			'callback' => array( __CLASS__, 'export_published_articles' ),
		) );
	}

	public static function export_published_articles() {
		$posts = get_posts( array( 'post_type' => self::LIVE_TYPE, 'post_status' => 'publish', 'posts_per_page' => -1, 'orderby' => 'modified', 'order' => 'ASC' ) );
		$items = array();
		foreach ( $posts as $post ) {
			$lang = get_post_meta( $post->ID, '_kukin_article_language', true );
			if ( ! in_array( $lang, array( 'en', 'es' ), true ) ) { continue; }
			$seo = get_post_meta( $post->ID, '_kukin_product_seo_' . $lang, true );
			$content = get_post_meta( $post->ID, '_kukin_article_content_' . $lang, true );
			$title_meta = get_post_meta( $post->ID, '_kukin_article_title_' . $lang, true );
			// A manual language move changes the export language, not stored fields.
			// If the target-language field is empty, export the preserved source field.
			if ( '' === trim( (string) $content ) ) {
				$other = 'en' === $lang ? 'es' : 'en';
				$content = get_post_meta( $post->ID, '_kukin_article_content_' . $other, true );
				if ( ! is_array( $seo ) || ! array_filter( $seo ) ) { $seo = get_post_meta( $post->ID, '_kukin_product_seo_' . $other, true ); }
				if ( ! $title_meta ) { $title_meta = get_post_meta( $post->ID, '_kukin_article_title_' . $other, true ); }
			}
			$items[] = array(
				'id' => $post->ID,
				'language' => $lang,
				'title' => $title_meta ? $title_meta : get_the_title( $post ),
				'published_gmt' => $post->post_date_gmt,
				'slug' => $post->post_name,
				'content' => $content,
				'seo_title' => is_array( $seo ) && isset( $seo['title'] ) ? $seo['title'] : '',
				'seo_description' => is_array( $seo ) && isset( $seo['description'] ) ? $seo['description'] : '',
				'seo_keywords' => is_array( $seo ) && isset( $seo['keywords'] ) ? $seo['keywords'] : '',
				'image_alt' => is_array( $seo ) && isset( $seo['image_alt'] ) ? $seo['image_alt'] : '',
				'images' => get_post_meta( $post->ID, '_kukin_product_images', true ),
				'modified_gmt' => $post->post_modified_gmt,
			);
		}
		return rest_ensure_response( array( 'items' => $items ) );
	}
}

KUKIN_AI_Marketing_Article_Workflow::init();
