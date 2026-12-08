<?php
/**
 * Plugin Name:       Kitgenix Image Optimizer
 * Plugin URI:        https://wordpress.org/plugins/kitgenix-image-optimizer/
 * Author Plugin URI: https://kitgenix.com/
 * Documentation URI: https://kitgenix.com/plugins/kitgenix-image-optimizer/
 * Support URI:       https://kitgenix.com/support/plugin/kitgenix-image-optimizer/
 * Author Support URI: https://kitgenix.com/support/plugin/kitgenix-image-optimizer/
 * Feature Request URI: https://kitgenix.com/support/plugin/kitgenix-image-optimizer/
 * Description:       Optimize, compress, and resize images in your WordPress media library with automatic on-upload processing and bulk optimization tools.
 * Version:           2.3.0
 * Requires at least: 6.0
 * Requires PHP:      8.2
 * Author:            Kitgenix
 * Author URI:        https://kitgenix.com/
 * Donate link:       https://www.paypal.com/donate/?hosted_button_id=KALF36K6JJ9B2
 * License:           GPLv3 or later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       kitgenix-image-optimizer
 * Domain Path:       /languages
 */

declare(strict_types=1);

if ( ! function_exists( 'kitgenix_image_optimizer_register_admin_ui_style' ) ) {
	function kitgenix_image_optimizer_register_admin_ui_style(): void {
		if ( ! is_admin() ) {
			return;
		}

		if ( function_exists( 'wp_style_is' ) && wp_style_is( 'kitgenix-image-optimizer-admin-ui', 'registered' ) ) {
			return;
		}

		$ver      = defined( 'KITGENIX_IMAGE_OPTIMIZER_VERSION' ) ? (string) KITGENIX_IMAGE_OPTIMIZER_VERSION : null;
		$css_file = plugin_dir_path( __FILE__ ) . 'assets/css/kitgenix-admin-ui.css';
		$css_ver  = file_exists( $css_file ) ? (string) filemtime( $css_file ) : $ver;

		wp_register_style( 'kitgenix-image-optimizer-admin-ui', plugins_url( 'assets/css/kitgenix-admin-ui.css', __FILE__ ), [], $css_ver );
	}
}

add_action( 'admin_enqueue_scripts', 'kitgenix_image_optimizer_register_admin_ui_style', 5 );

defined( 'ABSPATH' ) || exit;

use KitgenixImageOptimizer\Plugin;

if ( ! defined( 'KITGENIX_IMAGE_OPTIMIZER_VERSION' ) ) {
	define( 'KITGENIX_IMAGE_OPTIMIZER_VERSION', '2.3.0' );
}
if ( ! defined( 'KITGENIX_IMAGE_OPTIMIZER_FILE' ) ) {
	define( 'KITGENIX_IMAGE_OPTIMIZER_FILE', __FILE__ );
}
if ( ! defined( 'KITGENIX_IMAGE_OPTIMIZER_DIR' ) ) {
	define( 'KITGENIX_IMAGE_OPTIMIZER_DIR', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'KITGENIX_IMAGE_OPTIMIZER_URL' ) ) {
	define( 'KITGENIX_IMAGE_OPTIMIZER_URL', plugin_dir_url( __FILE__ ) );
}

// Shared Kitgenix admin: the Kitgenix menu, the hub page and the shared admin UI
// strings. The newest copy among active Kitgenix plugins is the one that loads.
require_once __DIR__ . '/includes/kitgenix-hub.php';

// If another Kitgenix plugin already registered the hub renderer, do not redeclare.

// Activation hook.
register_activation_hook(
	__FILE__,
	static function (): void {
		set_transient( 'kitgenix_image_optimizer_do_activation_redirect', 1, 30 );
	}
);

add_action(
	'admin_init',
	static function (): void {
		if ( ! get_transient( 'kitgenix_image_optimizer_do_activation_redirect' ) ) {
			return;
		}
		delete_transient( 'kitgenix_image_optimizer_do_activation_redirect' );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['activate-multi'] ) ) {
			return;
		}

		$target = admin_url( 'admin.php?page=kitgenix-image-optimizer' );
		wp_safe_redirect( esc_url_raw( $target ) );
		exit;
	}
);

register_deactivation_hook(
	__FILE__,
	static function (): void {
		delete_transient( 'kitgenix_image_optimizer_do_activation_redirect' );
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	static function ( array $links ): array {
		$url     = admin_url( 'admin.php?page=kitgenix-image-optimizer' );
		$links[] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'kitgenix-image-optimizer' ) . '</a>';
		return $links;
	}
);

/**
 * Autoloader (simple PSR-4 style).
 */
spl_autoload_register(
	static function ( string $class ): void {
		$prefix = 'KitgenixImageOptimizer\\';
		if ( strpos( $class, $prefix ) !== 0 ) {
			return;
		}

		$relative = str_replace( $prefix, '', $class );
		$relative = str_replace( '\\', DIRECTORY_SEPARATOR, $relative );
		$file     = trailingslashit( KITGENIX_IMAGE_OPTIMIZER_DIR ) . 'includes/' . $relative . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

/**
 * Bootstrap plugin on plugins_loaded.
 */
add_action(
	'plugins_loaded',
	static function (): void {
		Plugin::init();
	}
);
