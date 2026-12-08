# Changelog

## 2.3.0 – 8 December 2026

- **Fix:** Images uploaded in Chrome or Edge on WordPress 7.2 (and in the block editor on 7.1) had their thumbnails and other sub-sizes left unoptimised, and the full-size original was compressed even though the plugin never touches `original_image`. WordPress now resizes these uploads in the browser: it saves the untouched upload first and sends the scaled image and sub-sizes afterwards, then runs `wp_generate_attachment_metadata` again before it saves the final metadata. The plugin now skips the first pass and optimises the scaled image and every sub-size from the final metadata. Uploads processed on the server (other browsers, WP-CLI, sites without HTTPS) are unchanged.
- **Improved:** Tested up to WordPress 7.2. The readme previously claimed WordPress 7.4, a version that does not exist yet, which the WordPress.org Plugin Check rejects. The "Tested up to" line is also removed from the main plugin file header, as Plugin Check now requires it to be declared only in `readme.txt`.
- **Fix:** A previous version-bump pass had accidentally replaced the literal em dash ("—") with the version/date string throughout `DOCUMENTATION.md` and `YOUTUBE-SCRIPT.md`. Restored.
- **Dev:** Removed two unreferenced internal helper methods left over from earlier refactors (`Event_Log::get_log_text()`, `Optimizer::count_unoptimized_attachments()`).
- **Dev:** Removed an unused duplicate brand icon file (`assets/images/logos/kitgenix-white-favixon.svg`, a typo'd duplicate of `kitgenix-white-favicon.svg`) and stray macOS `.DS_Store` files.
- **Dev:** Release packages leave out development notes (`ROADMAP.md`, `DOCUMENTATION.md`, `YOUTUBE-SCRIPT.md`) through new `.distignore` and `.gitattributes` files.

## 2.2.0 – 30 October 2026

- **Fix:** Deleting a media attachment now also removes its `.webp`/`.avif` sidecars and `-kitgenix-original` backup file, for the main file and every registered size. Previously these were never cleaned up, so disk usage from optimised sites grew without bound as media was deleted. Editing an image with WordPress's built-in editor (crop, rotate or scale) now also removes sidecars/backups left over from sub-sizes the edit replaced, and regenerates sidecars for the edited result when "Auto-Optimize on Upload" is enabled.
- **New:** Added a "Clean orphaned sidecar & backup files" tool (Images tab) and a `wp kitgenix-optimizer clean-orphans` WP-CLI command, to find and remove `.webp`/`.avif` sidecars and `-kitgenix-original` backups left behind by attachments deleted before this release, or by files removed outside WordPress's own deletion flow.
- **Fix:** Featured images rendered through `post_thumbnail_html` were wrapped in a `<picture>` element twice – once by the `wp_get_attachment_image` filter that `wp_get_attachment_image()` already applies internally, and a second time by this plugin's own `post_thumbnail_html` hook on top of that already-wrapped markup, producing invalid nested `<picture><picture>...</picture></picture>` output. The redundant `post_thumbnail_html` hook has been removed; featured images continue to get modern-format sources through the existing `wp_get_attachment_image` filter.
- **Fix:** An `<img>` tag a theme, block or page builder had already placed inside its own `<picture>` element was wrapped a second time when it appeared in post content, for the same reason. Content image wrapping now skips any `<img>` that already sits inside an existing `<picture>...</picture>` block.
- **New:** Side-by-Side Compression Preview. A "Compare Compression" button on the attachment edit screen shows the current image beside a preview at each compression level (Conservative, Balanced, Aggressive, Maximum, and Custom when selected). Each preview shows its file size and saving, with Fit/100% zoom and synced scrolling. You can then optimise with the chosen level for that image only, without changing the saved Compression Level. Previews use the same resize, metadata and quality pipeline as real optimisation, so the size shown is what you get, and nothing changes until you commit. Temporary preview files are removed automatically after an hour and on uninstall.
- **Security:** The bulk optimisation queue actions (start, re-optimise, pause, resume, stop, retry and status) now require the `manage_options` capability. Previously any user who could upload files, including Authors, could start a site-wide bulk re-optimisation that recompressed other users' media.
- **Security:** The `/kitgenix-image-optimizer/v1/capabilities` REST endpoint, which reports the server's exact GD and ImageMagick versions, is now restricted to administrators.
- **Fix:** The Image Optimizer stats bar on the Media Library screen now sits below the "Media Library" heading, like other admin notices, instead of being wedged between the admin bar and the page heading by a fixed top margin.
- **Fix:** The Media Library screen no longer loses WordPress's standard left gutter. The shared Kitgenix admin stylesheet removed the gutter on every screen that loaded it, so the page heading, stats bar and media table sat flush against the admin menu. It is now only removed on Kitgenix's own settings screens.
- **Improved:** Raised the minimum PHP version to 8.2 (`Requires PHP: 8.2`).
- **Improved:** Tested up to WordPress 7.4, and reviewed for compatibility with PHP 8.2 to 8.5. The full codebase passes syntax checks on PHP 8.5 and a PHPCompatibility scan for PHP 8.2–8.5, and uses no dynamic properties or functions deprecated in PHP 8.2–8.5.
- **Dev:** Moved the resize, metadata-stripping and quality steps into a shared `Optimizer::prepare_editor()` so previews and real optimisation always use the same pipeline. Added `Optimizer::with_compression_level()` to run an optimisation with a one-off preset. The single-image optimise AJAX action now accepts an optional `compression_level`.
- **Dev:** Corrected a WordPress coding-standards (PHPCS) escaping annotation on the log-retention form; `wp_nonce_field()` output is already escaped by WordPress core, so this is a no-op code-quality fix.
- **Dev:** Removed the PluginScore verification code from the readme, as Kitgenix Plugin Score has been discontinued.
- **Dev:** Bumped the version to 2.2.0 across the plugin.
- **Documentation:** Added the Side-by-Side Compression Preview to the readme and developer documentation, including the new `kitgenix_image_optimizer_preview_compression` AJAX action and `kitgenix_image_optimizer_cleanup_previews` cron hook.
- **Documentation:** Regenerated the `.pot` translation template for 2.2.0.
- **Documentation:** The readme changelog now lists only the current release. The full release history is in `CHANGELOG.md`.

## 2.1.2 – 13 October 2026

- **Fix:** Bump version to 2.1.2 across the plugin.

## 2.1.1 – 13 October 2026

- **Fix:** Updated PluginScore Verification code.

## 2.1.0 – 13 October 2026

- **New:** Added a configurable log auto-delete setting (7/14/30 days) to automatically remove old event log entries.
- **New:** Added a "Request a Feature" button to the Need Help? sidebar, linking directly to this plugin's page on the Kitgenix roadmap (https://roadmap.kitgenix.com).
- **New:** Added a "Request a Feature" banner below the plugin grid on the Kitgenix Hub page, linking to the shared Kitgenix roadmap.

## 2.0.0 – 22 August 2026

- **New:** Added per-file change fingerprinting so thumbnail regeneration only re-compresses image files that have actually changed instead of repeatedly processing every existing file.
- **New:** Added AVIF conversion alongside the existing WebP conversion feature.
- **New:** WebP and AVIF conversion options are now gated by live `wp_image_editor_supports()` capability checks, preventing unsupported conversion settings from appearing on servers that cannot encode the selected format.
- **New:** Added a Diagnostics tab showing GD and Imagick availability and versions, active image editor information, JPEG/PNG/GIF/WebP/AVIF encode and decode support, PHP memory and upload limits, and recent optimisation failure counts.
- **New:** Added matching WordPress Site Health diagnostics for the image editor environment and supported image formats.
- **New:** Rebuilt the bulk optimiser as a persisted, resumable processing queue with pause, resume, and "Retry Failed" controls.
- **New:** Added scheduled background processing for the bulk optimisation queue so processing can continue after the administrator closes the browser tab.
- **New:** Expanded optimisation exclusion rules to support MIME type, minimum and maximum file size, minimum and maximum image dimensions, specific attachment IDs, and upload directories in addition to the existing minimum-size threshold and filename-pattern exclusions.
- **New:** Added a dedicated Uninstall settings section with explicit "Keep Settings & Data" and "Delete Backup Files on Uninstall" options.
- **New:** Backup-file deletion on uninstall is disabled by default, and Media Library images are never deleted by the plugin regardless of the selected uninstall settings.
- **New:** Added the `wp kitgenix-optimizer status` WP-CLI command for displaying the current Image Optimizer status.
- **New:** Added `wp kitgenix-optimizer queue start`, `pause`, `resume`, `stop`, `retry`, and `status` WP-CLI commands for managing the bulk optimisation queue.
- **New:** Added a manual "Recalculate stats from scratch" action for administrators who want to perform a complete optimisation statistics recount on demand.
- **New:** Redesigned the entire admin interface around the shared Kitgenix design system with a sticky topbar, cross-plugin navigation, in-page settings search, and consistent card-based layouts.
- **New:** Added "/" and Cmd/Ctrl+K keyboard shortcuts for the in-page settings search.
- **New:** Added a light/dark theme toggle for the admin interface, with the selected preference remembered between visits.
- **Improved:** All image writes are now atomic – output is written to a temporary file, verified, and then renamed into place – preventing an interrupted PHP process from leaving behind a corrupted or partially written image.
- **Improved:** Image optimisation now runs on `wp_generate_attachment_metadata` after WordPress has generated registered image sub-sizes and applied `big_image_size_threshold`, instead of processing the raw upload before WordPress core.
- **Improved:** The configured maximum image width and height are now integrated with WordPress's `big_image_size_threshold` filter so oversized images are resized once instead of being independently resized by both WordPress and the plugin.
- **Improved:** Restoring an image backup now regenerates WordPress attachment metadata and sub-sizes from the restored master image, keeping stored dimensions and generated image files consistent with the restored source.
- **Improved:** Savings and optimised-image statistics are now stored in a lightweight incrementally updated option instead of being calculated through a live database scan on every Media Library or Settings page load.
- **Improved:** Compression presets are now labelled Conservative, Balanced, Aggressive, and Maximum, with the applicable per-format quality values displayed directly on each preset card, including AVIF values where supported.
- **Improved:** The Log tab now supports live search and pagination with 25 entries per page.
- **Improved:** Added a reference table to the Log tab explaining what each recorded category means and whether administrator action is required.
- **Improved:** The Support tab is now three focused cards – a donate card with a collapsible monthly-amount picker, a "what your support funds" summary, and a "get involved" panel for reviews, plugin links, and community.
- **Fix:** Optimised output that is not actually smaller than the original image is now discarded automatically and the original file is retained, preventing optimisation from increasing file size.
- **Fix:** The "Strip Image Metadata" setting is now correctly applied on Imagick-based servers using `strip_meta()`. Previously the option had no effect when Imagick was the active image editor, leaving EXIF and GPS metadata intact despite the setting being enabled.
- **Fix:** The "PNG Compression" setting is now correctly passed to the active image editor. Previously the value was stored in Settings but never applied during PNG optimisation.
- **Security:** AJAX handlers for single-image optimisation and restore now verify the `edit_post` capability for the specific attachment in addition to the general `upload_files` capability, preventing contributor-level users from optimising or restoring attachments they do not have permission to edit.
- **Security:** Images are now validated before decoding using file-size limits, pixel-dimension limits, and an estimated-memory check against PHP's `memory_limit`, allowing malformed or decompression-bomb-style files to be rejected before GD or Imagick attempts to decode them.
- **Removed:** Removed the non-functional "Convert PNG to JPEG" setting, which was present in previous versions but had never been implemented.
- **Dev:** Added a shared `kitgenix-admin-components.js` component controller providing reusable toast notifications, modals, collapsible cards, copy-to-clipboard controls, and live table filtering for consistent behaviour across Kitgenix plugins.

## 1.0.0

- **New:** Initial release.