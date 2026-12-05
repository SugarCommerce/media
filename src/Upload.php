<?php
/**
 * A picture somebody uploaded: checked, and drawn again clean.
 *
 * @package     SugarCommerce\Media
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Media;

defined( 'ABSPATH' ) || exit;

/**
 * A picture from a visitor -- a photo with a review, an avatar -- is not
 * believed.
 *
 * - {@see self::check_image()} asks what it is three ways: its size on
 *   disk, its name and its bytes together ({@see wp_check_filetype_and_ext()},
 *   which reads the file's real type), and whether PHP can read it as a
 *   picture of that type ({@see getimagesize()}). A script named
 *   `photo.jpg`, a PNG called `.jpg`, an SVG and a picture too big all
 *   fail, each with a reason.
 * - {@see self::clean_copy()} draws it again through core's image editor
 *   ({@see wp_get_image_editor()}), smaller when it is bigger than asked,
 *   and keeps only the copy: what a camera writes into a file (where it
 *   was taken, the device, the owner's name) and anything hidden after the
 *   picture are not drawn, so they are not in the copy.
 *
 * Neither stores anything in the media library; that, and who may upload,
 * is the caller's.
 *
 * @since 1.0.0
 */
final class Upload {

	/**
	 * The types taken unless told: extension pattern to MIME type, as core's
	 * upload_mimes have them.
	 *
	 * @since 1.0.0
	 */
	public const PHOTOS = [
		'jpg|jpeg|jpe' => 'image/jpeg',
		'png'          => 'image/png',
		'webp'         => 'image/webp',
	];

	/**
	 * Whether a file is a picture of one of the types.
	 *
	 * ```php
	 * $checked = Upload::check_image( $_FILES['photo']['tmp_name'], $_FILES['photo']['name'], Upload::PHOTOS, 8 * MB_IN_BYTES );
	 * if ( ! $checked['ok'] ) {
	 *     // $checked['reason']: missing, size, type or unreadable.
	 * }
	 * ```
	 *
	 * @param string                $path      The file on this disk.
	 * @param string                $name      The name it came with.
	 * @param array<string, string> $types     Extension pattern to MIME type.
	 * @param int                   $max_bytes The biggest taken; 0 for any size.
	 *
	 * @return array{ok: bool, reason: string, ext: string, type: string}
	 *         `reason` is '' when it is fine, else `missing`, `size`,
	 *         `type` or `unreadable`.
	 * @since 1.0.0
	 */
	public static function check_image( string $path, string $name, array $types = self::PHOTOS, int $max_bytes = 0 ): array {
		$fail = static fn( string $reason ): array => [
			'ok'     => false,
			'reason' => $reason,
			'ext'    => '',
			'type'   => '',
		];

		if ( '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
			return $fail( 'missing' );
		}

		$size = (int) filesize( $path );

		if ( $size <= 0 || ( $max_bytes > 0 && $size > $max_bytes ) ) {
			return $fail( 'size' );
		}

		$found = wp_check_filetype_and_ext( $path, $name, $types );
		$ext   = (string) ( $found['ext'] ?? '' );
		$type  = (string) ( $found['type'] ?? '' );

		if ( '' === $ext || '' === $type || ! in_array( $type, $types, true ) ) {
			return $fail( 'type' );
		}

		$image = @getimagesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- What is not a picture warns; that is the answer.

		if ( ! is_array( $image ) || empty( $image[0] ) || empty( $image[1] ) || ( $image['mime'] ?? '' ) !== $type ) {
			return $fail( 'unreadable' );
		}

		return [
			'ok'     => true,
			'reason' => '',
			'ext'    => $ext,
			'type'   => $type,
		];
	}

	/**
	 * Draw a picture again, and keep only the copy.
	 *
	 * @param string $path        The picture.
	 * @param string $destination Where the copy goes, its name included.
	 * @param string $type        The copy's MIME type.
	 * @param int    $max_side    Its longest side at most, in pixels; 0 to
	 *                            keep the size.
	 *
	 * @return string The copy's path; '' when it could not be read or written.
	 * @since 1.0.0
	 */
	public static function clean_copy( string $path, string $destination, string $type, int $max_side = 0 ): string {
		$editor = wp_get_image_editor( $path );

		if ( is_wp_error( $editor ) ) {
			return '';
		}

		$size = $editor->get_size();

		if ( $max_side > 0 && max( (int) ( $size['width'] ?? 0 ), (int) ( $size['height'] ?? 0 ) ) > $max_side ) {
			$resized = $editor->resize( $max_side, $max_side, false );

			if ( is_wp_error( $resized ) ) {
				return '';
			}
		}

		$saved = $editor->save( $destination, $type );

		if ( is_wp_error( $saved ) || ! is_array( $saved ) || empty( $saved['path'] ) ) {
			return '';
		}

		return (string) $saved['path'];
	}
}
