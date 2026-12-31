<?php
/**
 * Private bilingual Insights content type and editorial fields.
 *
 * @package KUKIN_AI_Marketing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class KUKIN_AI_Marketing_Insights {

	const POST_TYPE = 'kukin_insight';
	const NONCE_NAME = 'kukin_insight_fields_nonce';
	const NONCE_ACTION = 'kukin_save_insight_fields';

	/**
	 * Register the content type and editorial interface.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_boxes' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( __CLASS__, 'save_fields' ), 10, 2 );
		add_action( 'transition_post_status', array( __CLASS__, 'sync_published_stage' ), 10, 3 );
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'require_approval_before_publish' ), 10, 2 );
		add_action( 'admin_notices', array( __CLASS__, 'render_approval_notice' ) );
	}

	/**
	 * Register a WordPress-managed content type that is not exposed as a
	 * WordPress front-end page. show_in_rest allows a later Hugo integration.
	 *
	 * @return void
	 */
	public static function register_post_type() {
		$labels = array(
			'name'               => __( 'Insights', 'kukin-ai-marketing' ),
			'singular_name'      => __( 'Insight', 'kukin-ai-marketing' ),
			'add_new_item'       => __( 'Add Insight', 'kukin-ai-marketing' ),
			'edit_item'          => __( 'Edit Insight', 'kukin-ai-marketing' ),
			'new_item'           => __( 'New Insight', 'kukin-ai-marketing' ),
			'view_item'          => __( 'View Insight', 'kukin-ai-marketing' ),
			'search_items'       => __( 'Search Insights', 'kukin-ai-marketing' ),
			'not_found'          => __( 'No Insights found.', 'kukin-ai-marketing' ),
			'not_found_in_trash' => __( 'No Insights found in Trash.', 'kukin-ai-marketing' ),
			'menu_name'          => __( 'Insights', 'kukin-ai-marketing' ),
		);

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => $labels,
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => 'kukin-ai-marketing',
				'show_in_rest'        => true,
				'has_archive'         => false,
				'rewrite'             => false,
				'menu_icon'           => 'dashicons-media-text',
				'supports'            => array( 'title', 'editor', 'revisions' ),
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
			)
		);
	}

	/**
	 * Add the bilingual editorial fields.
	 *
	 * @return void
	 */
	public static function add_meta_boxes() {
		add_meta_box(
			'kukin-insight-bilingual',
			__( 'Bilingual content and SEO', 'kukin-ai-marketing' ),
			array( __CLASS__, 'render_editorial_box' ),
			self::POST_TYPE,
			'normal',
			'high'
		);

		add_meta_box(
			'kukin-insight-original',
			__( 'Preserved AI originals', 'kukin-ai-marketing' ),
			array( __CLASS__, 'render_original_box' ),
			self::POST_TYPE,
			'normal',
			'default'
		);
	}

	/**
	 * Render editable bilingual fields.
	 *
	 * @param WP_Post $post Current post.
	 * @return void
	 */
	public static function render_editorial_box( $post ) {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );

		$fields = array(
			'title_en'           => array( 'label' => __( 'English title', 'kukin-ai-marketing' ), 'type' => 'text' ),
			'content_en'         => array( 'label' => __( 'English content', 'kukin-ai-marketing' ), 'type' => 'textarea' ),
			'meta_title_en'      => array( 'label' => __( 'English SEO title', 'kukin-ai-marketing' ), 'type' => 'text' ),
			'meta_description_en'=> array( 'label' => __( 'English SEO description', 'kukin-ai-marketing' ), 'type' => 'textarea' ),
			'title_es'           => array( 'label' => __( 'Spanish title', 'kukin-ai-marketing' ), 'type' => 'text' ),
			'content_es'         => array( 'label' => __( 'Spanish content', 'kukin-ai-marketing' ), 'type' => 'textarea' ),
			'meta_title_es'      => array( 'label' => __( 'Spanish SEO title', 'kukin-ai-marketing' ), 'type' => 'text' ),
			'meta_description_es'=> array( 'label' => __( 'Spanish SEO description', 'kukin-ai-marketing' ), 'type' => 'textarea' ),
		);

		echo '<p>' . esc_html__( 'The fields below are independent of WooCommerce products and ACF product fields. English and Spanish content are stored together in this Insight record.', 'kukin-ai-marketing' ) . '</p>';

		foreach ( $fields as $key => $field ) {
			$meta_key = '_kukin_insight_' . $key;
			$value    = get_post_meta( $post->ID, $meta_key, true );
			$id       = 'kukin-insight-' . $key;

			echo '<p><label for="' . esc_attr( $id ) . '"><strong>' . esc_html( $field['label'] ) . '</strong></label><br />';

			if ( 'textarea' === $field['type'] ) {
				echo '<textarea class="large-text" rows="5" id="' . esc_attr( $id ) . '" name="' . esc_attr( $meta_key ) . '">' . esc_textarea( $value ) . '</textarea>';
			} else {
				echo '<input class="large-text" type="text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $meta_key ) . '" value="' . esc_attr( $value ) . '" />';
			}

			echo '</p>';
		}

		$stage = get_post_meta( $post->ID, '_kukin_insight_stage', true );
		if ( ! $stage ) {
			$stage = 'draft';
		}

		$stages = array(
			'generated' => __( 'Generated', 'kukin-ai-marketing' ),
			'draft'     => __( 'Draft', 'kukin-ai-marketing' ),
			'edited'    => __( 'Edited', 'kukin-ai-marketing' ),
			'reviewed'  => __( 'Reviewed', 'kukin-ai-marketing' ),
			'approved'  => __( 'Approved', 'kukin-ai-marketing' ),
			'published' => __( 'Published', 'kukin-ai-marketing' ),
		);

		echo '<p><label for="kukin-insight-stage"><strong>' . esc_html__( 'Editorial stage', 'kukin-ai-marketing' ) . '</strong></label><br />';
		echo '<select id="kukin-insight-stage" name="_kukin_insight_stage">';
		foreach ( $stages as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '" ' . selected( $stage, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p>';
		echo '<p class="description">' . esc_html__( 'The Published stage is synchronized when this Insight is actually published in WordPress. Publishing remains a separate, deliberate WordPress action.', 'kukin-ai-marketing' ) . '</p>';
	}

	/**
	 * Display immutable original-output snapshots.
	 *
	 * @param WP_Post $post Current post.
	 * @return void
	 */
	public static function render_original_box( $post ) {
		$originals = array(
			'_kukin_ai_original_en' => __( 'Original AI output — English', 'kukin-ai-marketing' ),
			'_kukin_ai_original_es' => __( 'Original AI output — Spanish', 'kukin-ai-marketing' ),
		);

		echo '<p>' . esc_html__( 'Original AI responses are kept separately from edited content. They will be populated by the AI generation module in a later stage and are not editable here.', 'kukin-ai-marketing' ) . '</p>';

		foreach ( $originals as $meta_key => $label ) {
			$value = get_post_meta( $post->ID, $meta_key, true );
			echo '<p><strong>' . esc_html( $label ) . '</strong><br />';
			echo '<textarea class="large-text" rows="4" readonly="readonly">' . esc_textarea( $value ) . '</textarea></p>';
		}
	}

	/**
	 * Save editable fields with capability, nonce and autosave checks.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 * @return void
	 */
	public static function save_fields( $post_id, $post ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		if ( ! isset( $_POST[ self::NONCE_NAME ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) ), self::NONCE_ACTION ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$text_fields = array( 'title_en', 'meta_title_en', 'title_es', 'meta_title_es' );
		$html_fields = array( 'content_en', 'meta_description_en', 'content_es', 'meta_description_es' );

		foreach ( $text_fields as $field ) {
			$key = '_kukin_insight_' . $field;
			if ( isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ) {
				update_post_meta( $post_id, $key, sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) );
			}
		}

		foreach ( $html_fields as $field ) {
			$key = '_kukin_insight_' . $field;
			if ( isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ) {
				update_post_meta( $post_id, $key, wp_kses_post( wp_unslash( $_POST[ $key ] ) ) );
			}
		}

		$allowed_stages = array( 'generated', 'draft', 'edited', 'reviewed', 'approved' );
		if ( 'publish' === $post->post_status ) {
			update_post_meta( $post_id, '_kukin_insight_stage', 'published' );
		} elseif ( isset( $_POST['_kukin_insight_stage'] ) ) {
			$stage = sanitize_key( wp_unslash( $_POST['_kukin_insight_stage'] ) );
			if ( in_array( $stage, $allowed_stages, true ) ) {
				update_post_meta( $post_id, '_kukin_insight_stage', $stage );
			}
		}
	}

	/**
	 * Prevent first-time publication unless the Insight has been approved.
	 *
	 * Existing published Insights may still be updated normally.
	 *
	 * @param array $data    Sanitized post data.
	 * @param array $postarr Original post array.
	 * @return array
	 */
	public static function require_approval_before_publish( $data, $postarr ) {
		if ( self::POST_TYPE !== $data['post_type'] || 'publish' !== $data['post_status'] ) {
			return $data;
		}

		$post_id = isset( $postarr['ID'] ) ? absint( $postarr['ID'] ) : 0;
		if ( $post_id && 'publish' === get_post_status( $post_id ) ) {
			return $data;
		}

		$stage = $post_id ? get_post_meta( $post_id, '_kukin_insight_stage', true ) : '';

		$can_edit = $post_id ? current_user_can( 'edit_post', $post_id ) : current_user_can( 'edit_posts' );

		if (
			isset( $_POST[ self::NONCE_NAME ], $_POST['_kukin_insight_stage'] ) &&
			is_scalar( $_POST[ self::NONCE_NAME ] ) &&
			is_scalar( $_POST['_kukin_insight_stage'] ) &&
			wp_verify_nonce(
				sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) ),
				self::NONCE_ACTION
			) &&
			$can_edit
		) {
			$stage = sanitize_key( wp_unslash( $_POST['_kukin_insight_stage'] ) );
		}

		if ( 'approved' !== $stage ) {
			$data['post_status'] = 'draft';

			$user_id = get_current_user_id();
			if ( $user_id ) {
				set_transient( 'kukin_insight_approval_required_' . $user_id, 1, MINUTE_IN_SECONDS );
			}
		}

		return $data;
	}

	/**
	 * Explain why WordPress kept an Insight in Draft status.
	 *
	 * @return void
	 */
	public static function render_approval_notice() {
		$user_id = get_current_user_id();
		if ( ! $user_id || ! get_transient( 'kukin_insight_approval_required_' . $user_id ) ) {
			return;
		}

		delete_transient( 'kukin_insight_approval_required_' . $user_id );
		echo '<div class="notice notice-warning is-dismissible"><p>' .
		esc_html__( 'This Insight was kept as a draft. Move its editorial stage to Approved before publishing it.', 'kukin-ai-marketing' ) .
		'</p></div>';
	}

	/**
	 * Keep the editorial stage aligned with the native Publish action.
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Previous status.
	 * @param WP_Post $post       Post object.
	 * @return void
	 */
	public static function sync_published_stage( $new_status, $old_status, $post ) {
		if ( self::POST_TYPE !== $post->post_type || 'publish' !== $new_status ) {
			return;
		}

		update_post_meta( $post->ID, '_kukin_insight_stage', 'published' );
	}
}

KUKIN_AI_Marketing_Insights::init();
