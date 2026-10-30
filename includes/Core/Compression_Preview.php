<?php

declare(strict_types=1);

namespace KitgenixImageOptimizer\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Side-by-side compression preview.
 *
 * Encodes an attachment's main file at a chosen compression preset into a
 * short-lived temporary file so it can be compared against the current file
 * before anything is committed. The attached file itself is never modified.
 *
 * Previews go through Optimizer::prepare_editor() – the exact resize, strip
 * and quality pipeline the real optimization uses – so the size and quality
 * shown are what "Optimize" would actually produce for the main image.
 */
final class Compression_Preview {

	/** Folder (inside uploads) holding temporary preview files. */
	private const DIR_NAME = 'kitgenix-image-optimizer-previews';

	/** How long a preview file is kept before it is cleaned up. */
	private const TTL = HOUR_IN_SECONDS;

	/** Single-event cron hook that sweeps expired preview files. */
	public const CLEANUP_HOOK = 'kitgenix_image_optimizer_cleanup_previews';

	public static function init(): void {
		add_action( 'wp_ajax_kitgenix_image_optimizer_preview_compression', [ self::class, 'ajax_preview' ] );
		add_action( self::CLEANUP_HOOK, [ self::class, 'cleanup_expired' ] );
	}

	/**
	 * Display labels for each preset, matching the Quality settings cards.
	 *
	 * @return array<string,string>
	 */
	public static function level_labels(): array {
		return [
			'lossless'   => __( 'Conservative', 'kitgenix-image-optimizer' ),
			'normal'     => __( 'Balanced', 'kitgenix-image-optimizer' ),
			'aggressive' => __( 'Aggressive', 'kitgenix-image-optimizer' ),
			'ultra'      => __( 'Maximum', 'kitgenix-image-optimizer' ),
			'custom'     => __( 'Custom', 'kitgenix-image-optimizer' ),
		];
	}

	// -------------------------------------------------------------------------
	// AJAX
	// -------------------------------------------------------------------------

	/**
	 * AJAX: generate a preview of one attachment at one compression preset.
	 */
	public static function ajax_preview(): void {
		check_ajax_referer( 'kitgenix_image_optimizer_nonce', 'nonce' );

		$attachment_id = isset( $_POST['attachment_id'] ) ? absint( $_POST['attachment_id'] ) : 0;

		if ( ! Optimizer::current_user_can_manage_attachment( $attachment_id ) ) {
			wp_send_json_error( [ 'message' => __( 'Insufficient permissions.', 'kitgenix-image-optimizer' ) ], 403 );
		}

		if ( ! $attachment_id ) {
			wp_send_json_error( [ 'message' => __( 'Invalid attachment ID.', 'kitgenix-image-optimizer' ) ], 400 );
		}

		$level = isset( $_POST['compression_level'] ) ? sanitize_key( wp_unslash( $_POST['compression_level'] ) ) : '';
		if ( ! in_array( $level, Settings::COMPRESSION_LEVELS, true ) ) {
			wp_send_json_error( [ 'message' => __( 'Invalid compression level.', 'kitgenix-image-optimizer' ) ], 400 );
		}

		$result = self::generate( $attachment_id, $level );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( [ 'message' => $result->get_error_message(), 'code' => $result->get_error_code() ] );
		}

		wp_send_json_success( $result );
	}

	// -------------------------------------------------------------------------
	// Preview generation
	// -------------------------------------------------------------------------

	/**
	 * Encode the attachment's main file at $level into a temporary preview file.
	 *
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function generate( int $attachment_id, string $level ) {
		$file = get_attached_file( $attachment_id );
		if ( ! $file || ! file_exists( $file ) ) {
			return new \WP_Error( 'not_found', __( 'Attachment file not found.', 'kitgenix-image-optimizer' ) );
		}

		$mime = (string) get_post_mime_type( $attachment_id );
		if ( ! Optimizer::is_optimizable_mime( $mime ) ) {
			return new \WP_Error( 'not_optimizable', __( 'File type is not supported for optimization.', 'kitgenix-image-optimizer' ) );
		}

		// Mirror the refusals optimize_file() would give, so the preview never
		// promises a result that "Optimize" won't actually deliver.
		if ( in_array( $attachment_id, Settings::excluded_attachment_ids(), true ) ) {
			return new \WP_Error( 'excluded_by_rule', __( 'This attachment is on the exclusion list.', 'kitgenix-image-optimizer' ) );
		}

		if ( 'image/gif' === $mime && Settings::skip_animated_gif() && Optimizer::is_animated_gif( $file ) ) {
			return new \WP_Error( 'animated_gif_skipped', __( 'Animated GIF skipped to preserve animation.', 'kitgenix-image-optimizer' ) );
		}

		$dims = Image_Guard::probe( $file );

		if ( Optimizer::is_excluded_file( $file, $mime, $dims ) ) {
			return new \WP_Error( 'excluded_by_rule', __( 'File excluded by an exclusion rule.', 'kitgenix-image-optimizer' ) );
		}

		$guard = Image_Guard::validate( $file, $mime, $dims );
		if ( is_wp_error( $guard ) ) {
			return $guard;
		}

		clearstatcache( true, $file );
		$original_size = filesize( $file );
		if ( false === $original_size ) {
			return new \WP_Error( 'filesize_read_failed', __( 'Could not read the file size.', 'kitgenix-image-optimizer' ) );
		}

		$dir = self::ensure_dir();
		if ( is_wp_error( $dir ) ) {
			return $dir;
		}

		self::cleanup_expired();

		$quality = 0;
		$editor  = Optimizer::with_compression_level(
			$level,
			static function () use ( $file, $mime, &$quality ) {
				$quality = Optimizer::quality_for_mime( $mime );
				return Optimizer::prepare_editor( $file, $mime );
			}
		);
		if ( is_wp_error( $editor ) ) {
			return $editor;
		}

		// Unguessable name: preview files sit in a public uploads folder.
		$extension = strtolower( (string) pathinfo( $file, PATHINFO_EXTENSION ) );
		$filename  = sprintf( '%d-%s-%s%s', $attachment_id, $level, wp_generate_password( 16, false ), $extension ? '.' . $extension : '' );

		$saved = $editor->save( $dir['path'] . $filename, $mime );
		if ( is_wp_error( $saved ) || ! is_array( $saved ) || empty( $saved['path'] ) || ! file_exists( (string) $saved['path'] ) ) {
			return new \WP_Error( 'save_failed', __( 'Could not generate the preview image.', 'kitgenix-image-optimizer' ) );
		}

		self::schedule_cleanup();

		$preview_path = (string) $saved['path'];
		clearstatcache( true, $preview_path );
		$preview_size = (int) filesize( $preview_path );

		// optimize_file() discards a result that isn't smaller, so report that
		// honestly instead of showing a "saving" that would never be applied.
		$kept_original = $preview_size <= 0 || $preview_size >= $original_size;
		$savings_bytes = $kept_original ? 0 : (int) $original_size - $preview_size;
		$savings_pct   = $original_size > 0 ? round( ( $savings_bytes / $original_size ) * 100, 1 ) : 0.0;

		$labels = self::level_labels();

		return [
			'level'                    => $level,
			'label'                    => $labels[ $level ] ?? $level,
			'quality'                  => $quality,
			'url'                      => $dir['url'] . wp_basename( $preview_path ),
			'width'                    => isset( $saved['width'] ) ? (int) $saved['width'] : 0,
			'height'                   => isset( $saved['height'] ) ? (int) $saved['height'] : 0,
			'original_size'            => (int) $original_size,
			'original_size_formatted'  => size_format( (int) $original_size, 1 ),
			'preview_size'             => $preview_size,
			'preview_size_formatted'   => size_format( $preview_size, 1 ),
			'savings_bytes'            => $savings_bytes,
			'savings_formatted'        => size_format( $savings_bytes, 1 ),
			'savings_percent'          => $savings_pct,
			'kept_original'            => $kept_original,
		];
	}

	// -------------------------------------------------------------------------
	// Temporary file housekeeping
	// -------------------------------------------------------------------------

	/**
	 * Create the preview folder if needed, with an index.php to stop directory listing.
	 *
	 * @return array{path:string,url:string}|\WP_Error
	 */
	private static function ensure_dir() {
		$upload = wp_get_upload_dir();
		if ( ! empty( $upload['error'] ) ) {
			return new \WP_Error( 'uploads_unavailable', (string) $upload['error'] );
		}

		$path = trailingslashit( (string) $upload['basedir'] ) . self::DIR_NAME . '/';
		$url  = trailingslashit( (string) $upload['baseurl'] ) . self::DIR_NAME . '/';

		if ( ! is_dir( $path ) && ! wp_mkdir_p( $path ) ) {
			return new \WP_Error( 'preview_dir_failed', __( 'Could not create the preview folder in uploads.', 'kitgenix-image-optimizer' ) );
		}

		if ( ! file_exists( $path . 'index.php' ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.PHP.NoSilencedErrors.Discouraged -- best-effort silence file
			@file_put_contents( $path . 'index.php', "<?php\n// Silence is golden.\n" );
		}

		return [ 'path' => $path, 'url' => $url ];
	}

	/**
	 * Delete preview files older than the TTL. Runs on each preview request and
	 * from a single cron event scheduled after the last one.
	 */
	public static function cleanup_expired(): void {
		$upload = wp_get_upload_dir();
		$path   = trailingslashit( (string) ( $upload['basedir'] ?? '' ) ) . self::DIR_NAME . '/';
		if ( ! is_dir( $path ) ) {
			return;
		}

		$cutoff    = time() - self::TTL;
		$remaining = 0;
		$files     = glob( $path . '*' );
		foreach ( is_array( $files ) ? $files : [] as $preview ) {
			if ( 'index.php' === wp_basename( $preview ) || ! is_file( $preview ) ) {
				continue;
			}
			$mtime = @filemtime( $preview ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- best-effort
			if ( false !== $mtime && $mtime < $cutoff ) {
				wp_delete_file( $preview );
			} else {
				++$remaining;
			}
		}

		// Previews made after the pending sweep was scheduled aren't expired
		// yet – keep a sweep queued until the folder is empty.
		if ( $remaining > 0 ) {
			self::schedule_cleanup();
		}
	}

	private static function schedule_cleanup(): void {
		if ( ! wp_next_scheduled( self::CLEANUP_HOOK ) ) {
			wp_schedule_single_event( time() + self::TTL + MINUTE_IN_SECONDS, self::CLEANUP_HOOK );
		}
	}
}
