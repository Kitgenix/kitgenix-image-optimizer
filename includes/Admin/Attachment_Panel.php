<?php

declare(strict_types=1);

namespace KitgenixImageOptimizer\Admin;

defined( 'ABSPATH' ) || exit;

use KitgenixImageOptimizer\Core\Compression_Preview;
use KitgenixImageOptimizer\Core\Optimizer;
use KitgenixImageOptimizer\Core\Settings;

/**
 * Adds an "Image Optimizer" meta box to the attachment edit screen.
 *
 * Shows optimization status, savings statistics, and Optimize / Re-optimize /
 * Restore Original action buttons for the current attachment, plus a
 * "Compare Compression" modal that previews each preset side by side with
 * the current file before anything is committed.
 */
final class Attachment_Panel {

	public static function init(): void {
		add_action( 'add_meta_boxes', [ self::class, 'register_meta_box' ] );
		add_action( 'admin_enqueue_scripts', [ self::class, 'enqueue_scripts' ] );
	}

	// -------------------------------------------------------------------------
	// Meta box registration
	// -------------------------------------------------------------------------

	public static function register_meta_box(): void {
		add_meta_box(
			'kitgenix-image-optimizer-attachment-panel',
			__( 'Image Optimizer', 'kitgenix-image-optimizer' ),
			[ self::class, 'render_meta_box' ],
			'attachment',
			'side',
			'default'
		);
	}

	// -------------------------------------------------------------------------
	// Meta box render
	// -------------------------------------------------------------------------

	public static function render_meta_box( \WP_Post $post ): void {
		$attachment_id = (int) $post->ID;
		$mime          = (string) get_post_mime_type( $attachment_id );

		// Only for supported image types.
		if ( ! in_array( $mime, [ 'image/jpeg', 'image/png', 'image/webp', 'image/gif' ], true ) ) {
			echo '<p class="description">' . esc_html__( 'Optimization is not available for this file type.', 'kitgenix-image-optimizer' ) . '</p>';
			return;
		}

		$opt_meta     = get_post_meta( $attachment_id, Optimizer::META_KEY, true );
		$is_optimized = is_array( $opt_meta ) && ! empty( $opt_meta['optimized_at'] );
		$is_error     = is_array( $opt_meta ) && isset( $opt_meta['status'] ) && 'error' === $opt_meta['status'];

		// Backup check.
		$file_path   = (string) get_attached_file( $attachment_id );
		$backup_path = $file_path ? Optimizer::backup_path_for( $file_path ) : '';
		$has_backup  = $backup_path && file_exists( $backup_path );

		$nonce     = wp_create_nonce( 'kitgenix_image_optimizer_nonce' );
		$status_id = 'kitgenix-attachment-panel-status-' . $attachment_id;

		echo '<div class="kitgenix-attachment-panel">';

		if ( $is_error ) {
			// ---- Error state ----
			$err_msg = isset( $opt_meta['error_message'] ) ? (string) $opt_meta['error_message'] : __( 'Optimization failed.', 'kitgenix-image-optimizer' );
			echo '<p><span class="kitgenix-badge danger">' . esc_html__( 'Error', 'kitgenix-image-optimizer' ) . '</span></p>';
			echo '<p class="description">' . esc_html( $err_msg ) . '</p>';
			echo '<p><button type="button" class="button button-small kitgenix-attachment-optimize" data-attachment-id="' . absint( $attachment_id ) . '" data-nonce="' . esc_attr( $nonce ) . '">'
				. esc_html__( 'Try Again', 'kitgenix-image-optimizer' )
				. '</button></p>';

		} elseif ( $is_optimized ) {
			// ---- Optimized state ----
			$original_size  = isset( $opt_meta['original_size'] ) ? (int) $opt_meta['original_size'] : 0;
			$optimized_size = isset( $opt_meta['optimized_size'] ) ? (int) $opt_meta['optimized_size'] : 0;
			$savings_bytes  = isset( $opt_meta['savings_bytes'] ) ? (int) $opt_meta['savings_bytes'] : 0;
			$savings_pct    = isset( $opt_meta['savings_percent'] ) ? (float) $opt_meta['savings_percent'] : 0.0;
			$optimized_at   = isset( $opt_meta['optimized_at'] ) ? (int) $opt_meta['optimized_at'] : 0;

			echo '<p><span class="kitgenix-badge success">' . esc_html__( 'Optimized', 'kitgenix-image-optimizer' ) . '</span></p>';

			if ( $savings_bytes > 0 ) {
				$date_label = '';
				if ( $optimized_at ) {
					$fmt        = (string) get_option( 'date_format' );
					$date_label = function_exists( 'wp_date' )
						? (string) wp_date( $fmt, $optimized_at )
						: (string) date_i18n( $fmt, $optimized_at ); // phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date_i18n
				}

				echo '<table class="kitgenix-attachment-panel-stats">';
				echo '<tr><th>' . esc_html__( 'Original', 'kitgenix-image-optimizer' ) . '</th><td>' . esc_html( size_format( $original_size ) ) . '</td></tr>';
				echo '<tr><th>' . esc_html__( 'Optimized', 'kitgenix-image-optimizer' ) . '</th><td>' . esc_html( size_format( $optimized_size ) ) . '</td></tr>';
				echo '<tr><th>' . esc_html__( 'Saved', 'kitgenix-image-optimizer' ) . '</th>'
					. '<td><strong class="kitgenix-attachment-panel-saved">'
					. esc_html( number_format( $savings_pct, 1 ) . '% · ' . size_format( $savings_bytes ) )
					. '</strong></td></tr>';
				if ( $date_label ) {
					echo '<tr><th>' . esc_html__( 'Date', 'kitgenix-image-optimizer' ) . '</th><td>' . esc_html( $date_label ) . '</td></tr>';
				}
				echo '</table>';
			}

			echo '<div class="kitgenix-button-group">';
			echo '<button type="button" class="button button-small kitgenix-attachment-optimize" data-attachment-id="' . absint( $attachment_id ) . '" data-nonce="' . esc_attr( $nonce ) . '">'
				. esc_html__( 'Re-optimize', 'kitgenix-image-optimizer' )
				. '</button>';
			echo self::compare_button_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts
			if ( $has_backup ) {
				echo '<button type="button" class="button button-small kitgenix-attachment-restore kitgenix-attachment-restore-btn" data-attachment-id="' . absint( $attachment_id ) . '" data-nonce="' . esc_attr( $nonce ) . '">'
					. esc_html__( 'Restore Original', 'kitgenix-image-optimizer' )
					. '</button>';
			}
			echo '</div>';

		} else {
			// ---- Not yet optimized ----
			echo '<p><span class="kitgenix-badge neutral">' . esc_html__( 'Not Optimized', 'kitgenix-image-optimizer' ) . '</span></p>';
			echo '<p class="description">' . esc_html__( 'This image has not been optimized yet.', 'kitgenix-image-optimizer' ) . '</p>';
			echo '<div class="kitgenix-button-group">';
			echo '<button type="button" class="button button-primary button-small kitgenix-attachment-optimize" data-attachment-id="' . absint( $attachment_id ) . '" data-nonce="' . esc_attr( $nonce ) . '">'
				. esc_html__( 'Optimize Now', 'kitgenix-image-optimizer' )
				. '</button>';
			echo self::compare_button_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts
			echo '</div>';
		}

		if ( ! $is_error && Settings::is_enabled() ) {
			add_action(
				'admin_footer',
				static function () use ( $attachment_id, $mime, $is_optimized, $has_backup ): void {
					self::render_preview_modal( $attachment_id, $mime, $is_optimized, $has_backup );
				}
			);
		}

		echo '<div id="' . esc_attr( $status_id ) . '" class="kitgenix-attachment-panel-status"></div>';
		echo '</div>';
	}

	// -------------------------------------------------------------------------
	// Compression preview
	// -------------------------------------------------------------------------

	private const PREVIEW_MODAL_ID = 'kitgenix-compression-preview-modal';

	private static function compare_button_html(): string {
		// The preview AJAX endpoint is only registered while the optimizer is enabled.
		if ( ! Settings::is_enabled() ) {
			return '';
		}

		return '<button type="button" class="button button-small kitgenix-attachment-compare" data-kitgenix-modal-target="#' . esc_attr( self::PREVIEW_MODAL_ID ) . '">'
			. esc_html__( 'Compare Compression', 'kitgenix-image-optimizer' )
			. '</button>';
	}

	/**
	 * Per-format quality label for a preset, e.g. "JPEG 82", for the preset picker.
	 */
	private static function quality_label_for( string $mime, string $level ): string {
		return match ( $mime ) {
			'image/jpeg' => 'JPEG ' . Settings::effective_quality_jpeg( $level ),
			'image/webp' => 'WebP ' . Settings::effective_quality_webp( $level ),
			'image/avif' => 'AVIF ' . Settings::effective_quality_avif( $level ),
			'image/png'  => 'PNG ' . Settings::quality_png_compression() . '/9',
			default      => __( 'Lossless', 'kitgenix-image-optimizer' ),
		};
	}

	/**
	 * Modal markup, printed in the admin footer so it sits outside the
	 * meta box's stacking context. Populated by compression-preview.js.
	 */
	private static function render_preview_modal( int $attachment_id, string $mime, bool $is_optimized, bool $has_backup ): void {
		$file          = (string) get_attached_file( $attachment_id );
		$current_level = Settings::compression_level();
		$labels        = Compression_Preview::level_labels();

		$levels = [ 'lossless', 'normal', 'aggressive', 'ultra' ];
		if ( 'custom' === $current_level ) {
			$levels[] = 'custom';
		}

		// Original pane: what is on disk right now (cache-busted, since a
		// re-optimize or restore rewrites the file under the same URL).
		$original_url  = (string) wp_get_attachment_url( $attachment_id );
		$original_size = ( $file && file_exists( $file ) ) ? (int) filesize( $file ) : 0;
		$original_meta = wp_get_attachment_metadata( $attachment_id );
		$original_w    = is_array( $original_meta ) && isset( $original_meta['width'] ) ? (int) $original_meta['width'] : 0;
		$original_h    = is_array( $original_meta ) && isset( $original_meta['height'] ) ? (int) $original_meta['height'] : 0;
		if ( $original_url && $file && file_exists( $file ) ) {
			$original_url = add_query_arg( 'ver', (string) filemtime( $file ), $original_url );
		}

		$original_heading = $is_optimized
			? __( 'Current file', 'kitgenix-image-optimizer' )
			: __( 'Original', 'kitgenix-image-optimizer' );

		$original_meta_text = size_format( $original_size, 1 );
		if ( $original_w && $original_h ) {
			$original_meta_text .= ' · ' . $original_w . '×' . $original_h;
		}

		$title_id = self::PREVIEW_MODAL_ID . '-title';

		echo '<div id="' . esc_attr( self::PREVIEW_MODAL_ID ) . '" class="kitgenix-modal kitgenix-compression-preview" hidden aria-hidden="true"'
			. ' data-attachment-id="' . absint( $attachment_id ) . '"'
			. ' data-default-level="' . esc_attr( $current_level ) . '">';
		echo '<div class="kitgenix-modal-backdrop" data-kitgenix-modal-close></div>';
		echo '<div class="kitgenix-modal-dialog kitgenix-compression-preview__dialog" role="dialog" aria-modal="true" aria-labelledby="' . esc_attr( $title_id ) . '">';

		// Header.
		echo '<div class="kitgenix-modal-header"><div>';
		echo '<h2 class="kitgenix-modal-title" id="' . esc_attr( $title_id ) . '">' . esc_html__( 'Compression Preview', 'kitgenix-image-optimizer' ) . '</h2>';
		echo '<p class="kitgenix-compression-preview__intro">' . esc_html__( 'Compare each compression level against the current image before you commit. Nothing is changed until you optimize.', 'kitgenix-image-optimizer' ) . '</p>';
		echo '</div>';
		echo '<button type="button" class="kitgenix-modal-close" data-kitgenix-modal-close aria-label="' . esc_attr__( 'Close', 'kitgenix-image-optimizer' ) . '">&times;</button>';
		echo '</div>';

		echo '<div class="kitgenix-modal-body">';

		// Toolbar: preset picker + zoom.
		echo '<div class="kitgenix-compression-preview__toolbar">';
		echo '<div class="kitgenix-compression-preview__levels" role="radiogroup" aria-label="' . esc_attr__( 'Compression level', 'kitgenix-image-optimizer' ) . '">';
		foreach ( $levels as $level ) {
			$is_current = ( $level === $current_level );
			echo '<button type="button" role="radio" aria-checked="false" class="kitgenix-compression-preview__level" data-level="' . esc_attr( $level ) . '">';
			echo '<span class="kitgenix-compression-preview__level-name">' . esc_html( $labels[ $level ] ?? $level );
			if ( $is_current ) {
				echo ' <span class="kitgenix-badge brand">' . esc_html__( 'Current', 'kitgenix-image-optimizer' ) . '</span>';
			}
			echo '</span>';
			echo '<span class="kitgenix-compression-preview__level-quality">' . esc_html( self::quality_label_for( $mime, $level ) ) . '</span>';
			echo '<span class="kitgenix-compression-preview__level-result" data-role="level-result"></span>';
			echo '</button>';
		}
		echo '</div>';

		echo '<div class="kitgenix-compression-preview__zoom" role="group" aria-label="' . esc_attr__( 'Zoom', 'kitgenix-image-optimizer' ) . '">';
		echo '<button type="button" class="button button-small" data-zoom="fit" aria-pressed="true">' . esc_html__( 'Fit', 'kitgenix-image-optimizer' ) . '</button>';
		echo '<button type="button" class="button button-small" data-zoom="actual" aria-pressed="false">' . esc_html__( '100%', 'kitgenix-image-optimizer' ) . '</button>';
		echo '</div>';
		echo '</div>';

		// Side-by-side panes.
		echo '<div class="kitgenix-compression-preview__panes">';

		echo '<figure class="kitgenix-compression-preview__pane">';
		echo '<figcaption class="kitgenix-compression-preview__caption"><strong>' . esc_html( $original_heading ) . '</strong>'
			. '<span class="kitgenix-compression-preview__meta">' . esc_html( $original_meta_text ) . '</span></figcaption>';
		echo '<div class="kitgenix-compression-preview__viewport" data-role="viewport">';
		echo '<img src="' . esc_url( $original_url ) . '" alt="' . esc_attr( $original_heading ) . '" decoding="async" />';
		echo '</div>';
		echo '</figure>';

		echo '<figure class="kitgenix-compression-preview__pane kitgenix-compression-preview__pane--preview">';
		echo '<figcaption class="kitgenix-compression-preview__caption"><strong data-role="preview-label">' . esc_html__( 'Preview', 'kitgenix-image-optimizer' ) . '</strong>'
			. '<span class="kitgenix-compression-preview__meta" data-role="preview-meta"></span></figcaption>';
		echo '<div class="kitgenix-compression-preview__viewport" data-role="viewport">';
		echo '<div class="kitgenix-compression-preview__loading" data-role="loading" hidden><span class="spinner is-active"></span>' . esc_html__( 'Generating preview…', 'kitgenix-image-optimizer' ) . '</div>';
		echo '<img data-role="preview-img" alt="" decoding="async" hidden />';
		echo '</div>';
		echo '</figure>';

		echo '</div>';

		echo '<p class="kitgenix-compression-preview__summary" data-role="summary" aria-live="polite"></p>';

		// Context notes.
		$notes = [ __( 'The preview shows the main image. Thumbnails are compressed with the same level when you optimize.', 'kitgenix-image-optimizer' ) ];
		if ( in_array( $mime, [ 'image/png', 'image/gif' ], true ) ) {
			$notes[] = __( 'PNG and GIF compression is lossless, so every level produces the same main image. The level still sets the quality of any WebP/AVIF copies.', 'kitgenix-image-optimizer' );
		}
		if ( $is_optimized ) {
			$notes[] = $has_backup
				? __( 'This image is already optimized, so the preview compresses the current file again. To compare against the untouched original, restore it first.', 'kitgenix-image-optimizer' )
				: __( 'This image is already optimized, so the preview compresses the current file again.', 'kitgenix-image-optimizer' );
		}
		echo '<ul class="kitgenix-compression-preview__notes">';
		foreach ( $notes as $note ) {
			echo '<li>' . esc_html( $note ) . '</li>';
		}
		echo '</ul>';

		echo '</div>';

		// Footer.
		echo '<div class="kitgenix-modal-footer">';
		echo '<span class="kitgenix-compression-preview__status" data-role="status" aria-live="polite"></span>';
		echo '<button type="button" class="button" data-kitgenix-modal-close>' . esc_html__( 'Cancel', 'kitgenix-image-optimizer' ) . '</button>';
		echo '<button type="button" class="button button-primary" data-role="apply" data-reoptimize="' . ( $is_optimized ? '1' : '0' ) . '" disabled>' . esc_html__( 'Optimize', 'kitgenix-image-optimizer' ) . '</button>';
		echo '</div>';

		echo '</div></div>';
	}

	// -------------------------------------------------------------------------
	// Scripts
	// -------------------------------------------------------------------------

	public static function enqueue_scripts( string $hook ): void {
		if ( ! in_array( $hook, [ 'post.php', 'post-new.php' ], true ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || $screen->post_type !== 'attachment' ) {
			return;
		}

		wp_enqueue_style( 'kitgenix-image-optimizer-admin-ui' );

		$plugin_file = defined( 'KITGENIX_IMAGE_OPTIMIZER_FILE' ) ? (string) KITGENIX_IMAGE_OPTIMIZER_FILE : '';
		if ( $plugin_file ) {
			$base_dir = defined( 'KITGENIX_IMAGE_OPTIMIZER_DIR' ) ? (string) KITGENIX_IMAGE_OPTIMIZER_DIR : '';
			$css_file = $base_dir ? $base_dir . 'assets/css/admin.css' : '';
			$css_ver  = ( $css_file && file_exists( $css_file ) ) ? (string) filemtime( $css_file ) : null;

			wp_enqueue_style(
				'kitgenix-image-optimizer-admin',
				plugins_url( 'assets/css/admin.css', $plugin_file ),
				[ 'kitgenix-image-optimizer-admin-ui' ],
				$css_ver
			);

			// Compression preview modal: the shared modal controller plus its own script.
			$components_js_file = $base_dir ? $base_dir . 'assets/js/kitgenix-admin-components.js' : '';
			$preview_js_file    = $base_dir ? $base_dir . 'assets/js/compression-preview.js' : '';
			$components_js_ver  = ( $components_js_file && file_exists( $components_js_file ) ) ? (string) filemtime( $components_js_file ) : null;
			$preview_js_ver     = ( $preview_js_file && file_exists( $preview_js_file ) ) ? (string) filemtime( $preview_js_file ) : null;

			wp_enqueue_script(
				'kitgenix-admin-components',
				plugins_url( 'assets/js/kitgenix-admin-components.js', $plugin_file ),
				[],
				$components_js_ver,
				true
			);

			wp_enqueue_script(
				'kitgenix-image-optimizer-compression-preview',
				plugins_url( 'assets/js/compression-preview.js', $plugin_file ),
				[ 'jquery', 'kitgenix-admin-components' ],
				$preview_js_ver,
				true
			);

			wp_localize_script(
				'kitgenix-image-optimizer-compression-preview',
				'kitgenixCompressionPreview',
				[
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( 'kitgenix_image_optimizer_nonce' ),
					'i18n'    => [
						'preview'         => __( 'Preview', 'kitgenix-image-optimizer' ),
						'failed'          => __( 'Could not generate a preview.', 'kitgenix-image-optimizer' ),
						/* translators: %s: compression level name, e.g. "Balanced" */
						'optimizeWith'    => __( 'Optimize with %s', 'kitgenix-image-optimizer' ),
						/* translators: %s: compression level name, e.g. "Balanced" */
						'reoptimizeWith'  => __( 'Re-optimize with %s', 'kitgenix-image-optimizer' ),
						'optimizing'      => __( 'Optimizing…', 'kitgenix-image-optimizer' ),
						'optimized'       => __( 'Optimized! Reloading…', 'kitgenix-image-optimizer' ),
						'optimizeFailed'  => __( 'Optimization failed – please retry.', 'kitgenix-image-optimizer' ),
						/* translators: 1: preview file size, 2: savings percentage, 3: bytes saved */
						'saves'           => __( '%1$s · saves %2$s%% (%3$s)', 'kitgenix-image-optimizer' ),
						/* translators: %s: preview file size */
						'noSavings'       => __( '%s · not smaller, so the original would be kept', 'kitgenix-image-optimizer' ),
						/* translators: 1: level name, 2: original size, 3: preview size, 4: savings percentage */
						'summary'         => __( '%1$s: %2$s → %3$s, a %4$s%% reduction for the main image.', 'kitgenix-image-optimizer' ),
						/* translators: %s: level name */
						'summaryNoSaving' => __( '%s would not make this image smaller, so the current file would be kept unchanged.', 'kitgenix-image-optimizer' ),
						/* translators: 1: width in pixels, 2: height in pixels */
						'resizedTo'       => __( 'resized to %1$s×%2$s', 'kitgenix-image-optimizer' ),
						'noSavingShort'   => __( 'No saving', 'kitgenix-image-optimizer' ),
					],
				]
			);
		}

		// Inline JS – AJAX handlers for Optimize and Restore buttons.
		$nonce_json    = wp_json_encode( wp_create_nonce( 'kitgenix_image_optimizer_nonce' ) );
		$ajax_url_json = wp_json_encode( admin_url( 'admin-ajax.php' ) );
		$t_optimizing  = wp_json_encode( __( 'Optimizing…', 'kitgenix-image-optimizer' ) );
		$t_done        = wp_json_encode( __( 'Optimized!', 'kitgenix-image-optimizer' ) );
		$t_fail        = wp_json_encode( __( 'Failed – please retry.', 'kitgenix-image-optimizer' ) );
		$t_restoring   = wp_json_encode( __( 'Restoring…', 'kitgenix-image-optimizer' ) );
		$t_confirm     = wp_json_encode( __( 'Restore original image? This will undo the optimization.', 'kitgenix-image-optimizer' ) );
		$t_restore_err = wp_json_encode( __( 'Restore failed.', 'kitgenix-image-optimizer' ) );
		$t_reoptimize  = wp_json_encode( __( 'Re-optimize', 'kitgenix-image-optimizer' ) );

		$js = "(function(\$){"
			. "var nonce={$nonce_json},ajaxUrl={$ajax_url_json};"
			. "\$(document).on('click','.kitgenix-attachment-optimize',function(){"
			. "var btn=\$(this),id=btn.data('attachment-id'),statusEl=\$('#kitgenix-attachment-panel-status-'+id);"
			. "btn.prop('disabled',true).text({$t_optimizing});"
			. "statusEl.text('').css('color','');"
			. "\$.post(ajaxUrl,{action:'kitgenix_image_optimizer_optimize_single',attachment_id:id,nonce:nonce},function(r){"
			. "if(r&&r.success){"
			. "var msg=r.data&&r.data.savings?r.data.savings:{$t_done};"
			. "statusEl.css('color','#1a7f4b').text(msg);"
			. "btn.prop('disabled',false).text({$t_reoptimize});"
			. "}else{"
			. "var err=r&&r.data?r.data:{$t_fail};"
			. "statusEl.css('color','#c00').text(err);"
			. "btn.prop('disabled',false);"
			. "}"
			. "}).fail(function(){statusEl.css('color','#c00').text({$t_fail});btn.prop('disabled',false);});"
			. "});"
			. "\$(document).on('click','.kitgenix-attachment-restore',function(){"
			. "var btn=\$(this),id=btn.data('attachment-id');"
			. "if(!confirm({$t_confirm}))return;"
			. "btn.prop('disabled',true).text({$t_restoring});"
			. "\$.post(ajaxUrl,{action:'kitgenix_image_optimizer_restore_backup',attachment_id:id,nonce:nonce},function(r){"
			. "if(r&&r.success){location.reload();}else{"
			. "alert({$t_restore_err});"
			. "btn.prop('disabled',false).text('Restore Original');}"
			. "});"
			. "});"
			. "}(jQuery));";

		wp_add_inline_script( 'jquery', $js );
	}
}
