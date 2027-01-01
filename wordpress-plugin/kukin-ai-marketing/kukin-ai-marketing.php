<?php
/**
 * Plugin Name: KUKIN AI Marketing Lite
 * Description: A controlled bilingual AI content workspace for KUKIN Insights.
 * Version: 0.5.0
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: KUKIN
 * Text Domain: kukin-ai-marketing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'KUKIN_AI_MARKETING_VERSION', '0.5.0' );
define( 'KUKIN_AI_MARKETING_FILE', __FILE__ );
define( 'KUKIN_AI_MARKETING_PATH', plugin_dir_path( __FILE__ ) );

require_once KUKIN_AI_MARKETING_PATH . 'includes/class-kukin-ai-admin.php';
require_once KUKIN_AI_MARKETING_PATH . 'includes/class-kukin-ai-insights.php';
require_once KUKIN_AI_MARKETING_PATH . 'includes/class-kukin-ai-provider.php';
require_once KUKIN_AI_MARKETING_PATH . 'includes/class-kukin-ai-product-copy.php';
require_once KUKIN_AI_MARKETING_PATH . 'includes/class-kukin-ai-article-workflow.php';

add_action(
	'plugins_loaded',
	static function () {
		KUKIN_AI_Marketing_Admin::instance();
	}
);
