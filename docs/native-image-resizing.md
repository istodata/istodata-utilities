# Native Image Resizing

Opt in under Performance → Εικόνες. The optimization key is `native_image_resizing` (absent or false by default). Keep other resizers off. Prepare photos in sRGB before uploading. Only enable where losing the high-resolution upload is acceptable, including when a later WordPress metadata or optimizer step fails. Disabling affects future uploads only. There is no recovery copy.

## Contract

The existing init callback loads the module only for enabled multipart POSTs with files, excluding cron and WP-CLI. No new query, filesystem scan, queue, persistent tracking metadata, third-party API or settings migration. The upload module registers four hooks. When enabled the existing init callback also registers [wp_client_side_media_processing_enabled](https://developer.wordpress.org/reference/hooks/wp_client_side_media_processing_enabled/) at PHP_INT_MAX on **page loads as well as uploads**. This fifth hook returns false. With the setting OFF it is absent and never overrides another opt-out. Pre-7.1 Core does not call it. Reload already-open editors after switching.

[WordPress 7.2](https://make.wordpress.org/core/2026/11/17/media-changes-in-wordpress-7-2/) can send the source, responsive files, scaled full and final metadata in separate requests. An early PHP resize cannot change the browser's copy. With Native Image Resizing OFF, Kit leaves this behavior unchanged. CompressX 0.9.40 tracks automatic optimization within the attachment-creation request and can mark the job complete before the actual derivatives arrive. With the browser pipeline active, scaled and responsive AVIF may be absent, and the original's AVIF may survive deletion, including without Kit. Do not rely on an optimized badge or an ordinary rescan. The opt-out applies to supported Core screens across media types, which can increase server CPU and memory and affect formats needing browser conversion. It cannot force independent REST clients to generate sub-sizes on the server. No retrospective repair is performed.

### Request-local safeguards

1. [pre_move_uploaded_file](https://developer.wordpress.org/reference/hooks/pre_move_uploaded_file/) requires an unhandled move, a genuine PHP upload matching the field, upload capability, JPEG/PNG type, canonical local uploads root or YYYY/MM and a vacant target. Record blog, MIME and input SHA-256 by normalized path.
2. [wp_handle_upload](https://developer.wordpress.org/reference/hooks/wp_handle_upload/) consumes that candidate only on a matching successful upload. Sideloads do not qualify.
3. [add_attachment](https://developer.wordpress.org/reference/hooks/add_attachment/) at priority 1 consumes the entry once using the new ID and its unfiltered attached file. Reject unexpected status, password, private or unknown parent status, metadata, backup sizes, links, changed content and unsafe paths. The ID is used synchronously and never stored.
4. edit_attachment drops pending replacements. There is no resize callback on edits, metadata, regeneration, restore, deletion or optimization.

The resize requires WordPress 5.7 or later for wp_getimagesize. The plugin update minimum does not imply availability of this optional feature on earlier Core versions. Tests covered WordPress 6.8.3 locally and 7.2 including browser uploads. Media Add New, Gutenberg and Elementor were verified on 7.2. Independent WooCommerce, Avada browser dialogs and custom upload workflows remain unverified.

Supported paths are the authenticated non-AJAX async-upload.php POST (async-upload field, no action or fetch, verified media-form nonce), admin upload-attachment AJAX (async-upload.php or admin-ajax.php, async-upload field) and multipart POST /wp/v2/media (file field). Core handles authentication and permissions. Exclude marked downloads, nonstandard paths, -scaled names, raw REST bodies, other routes and imports. Builders and product images qualify only through these standard requests. A privileged client or plugin using an indistinguishable standard route cannot be classified by UI or future intent. Do not enable for private media libraries, delayed privacy assignment, custom replacement/offload pipelines or concurrent writers targeting the same file. Two requests racing for a path are outside the guarantee of PHP rename.

## Image handling

[Core media_handle_upload](https://developer.wordpress.org/reference/functions/media_handle_upload/) reads some descriptive data before insertion. Resizing finishes before the standard metadata/subsize pass. No changes to big_image_size_threshold or disable_image_sizes. Core and theme code can still scale, rotate, convert or keep originals on bypass, failure or with a lower threshold. AVIF generation and cleanup belong to the configured optimizer.

Static JPEG with PHP EXIF support and PNG without animation or eXIf chunks only. Check actual format, JPEG end marker or PNG chunk bounds and terminator, then use [WP_Image_Editor](https://developer.wordpress.org/reference/classes/wp_image_editor/) for orientation, proportional resize and JPEG quality 82 after resizing. A random exclusive sibling is saved and reopened via a fresh editor. Verify format, orientation, dimensions and source hash, set mode and rename in the same directory. No unlink of the source. Normal and shutdown cleanup cover the temporary file. Assume a trusted local filesystem with replacement semantics and trusted editor hooks. Ownership, ACLs and extended attributes are not copied. A tolerant decoder can accept imperfect input. No full integrity audit of every JPEG segment or PNG CRC.

Above 50 MP or when estimated current PHP use + file bytes + 10 bytes/pixel + 32 MiB exceeds the finite PHP limit, skip. PHP editors may invoke Core's own image memory policy. Kit changes no limit. OOM, forced termination and native library failures can still abort a request or leave a temporary file. No transaction spans attachment insertion, file replacement, metadata and conversion.

GD re-encoding can lose EXIF, GPS, ICC, bit depth and color fidelity. [Imagick strip_meta](https://developer.wordpress.org/reference/classes/wp_image_editor_imagick/strip_meta/) in the reviewed WordPress 7.2 source protects ICC/ICM, EXIF, IPTC and XMP. GPS may survive. No privacy guarantee or color-management policy. See [local QA](native-image-resizing-qa.md).

PNG output can grow even with fewer pixels. Alpha is preserved in the tested static PNGs. Core can rotate a small EXIF JPEG into a separate -rotated file after Kit skips resizing. Retain the default editor and avoid any guarantee of lossless metadata handling.

## Rollback

Turn Native Image Resizing off and reload all uploader screens. If the code must be reverted, restore the verified previous plugin directory and matching settings snapshot. Preserve the independent disable_image_sizes setting and saved media dimensions. Switching off does not restore high-resolution sources. Restore those only from an independent backup if available. Avoid library-wide regeneration.

## Repeat after major WordPress or CompressX changes

1. Check upload move filter signatures, REST route, add_attachment ordering vs attached path, metadata generation and output mapping in both Core editors.
2. Run php tests/native-image-resizing-requests.php, settings-save, settings-navigation and disable-image-sizes PHP tests. On a disposable local WordPress with GD, EXIF, no other optimizer and local uploads, set IU_DISPOSABLE_IMAGE_TEST=yes for that CLI process. After loading WordPress and wp-admin/includes/image.php as a test user, require tests/native-image-resizing.php from this checkout. It writes and removes test attachments, simulates the pre-move record and checks real editor results. Never run on live data.
3. Repeat real AJAX and REST uploads for both flags, GD and Imagick, including EXIF 6, alpha, boundary sizes, disabled optimizer and failed writes. Check filename, pixels, bytes, original_image, srcset and decoded AVIF. Test the actual builder and product dialogs before rollout.
4. Compare a copied scaled library with the switch OFF and ON, normalizing editor timestamps. Require matching hashes, paths, metadata and deletion outcomes. Confirm LiteSpeed Auto and Batch Rescale off, CompressX resize off, no competing EWWW resize.
