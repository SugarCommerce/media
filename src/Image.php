<?php
/**
 * An attachment's picture, asked for by id.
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
 * The picture an id in an `image_id` column points at.
 *
 * Everything that keeps a picture keeps it as an attachment id -- a
 * product's image, a collection's, a logo chosen on a settings card -- and
 * everything that draws one asks WordPress the same three things: is it
 * still there, what is its address at this size, what does it say for
 * somebody who cannot see it. Written out at each place, the answers drift:
 * one screen checks the id is above zero and another does not, one
 * treats `false` as "no picture" and another prints it as an empty `src`,
 * one reads the alt text and another forgets it exists.
 *
 * So the questions are asked here, one way:
 *
 * - **An attachment that has gone, or is not an image, is no picture.**
 *   Never an error, a warning or a `false` to remember to check: an empty
 *   string where an address was asked for, null where a shape was. A
 *   picture deleted from the media library while a product still points at
 *   it is ordinary, and whoever is drawing puts their own placeholder
 *   there. "An image" is core's {@see wp_attachment_is_image()}: an
 *   attachment with a file whose type is an image. A PDF with a preview is
 *   a document, not a picture, even though core would hand back the
 *   preview's address.
 * - **Every address goes through core** ({@see wp_get_attachment_image_src()}),
 *   so a plugin that moves the library to a bucket or a CDN -- through the
 *   `image_downsize` and `wp_get_attachment_image_src` filters -- is
 *   honoured everywhere a picture is drawn.
 * - **Nothing is fetched.** No request leaves the server; a file is only
 *   ever looked at on this disk, and one that is not on it (offloaded,
 *   say) is reported as not here, not as an error.
 *
 * Each call reads the attachment's post and meta through core's caches,
 * so a list of products should prime them first
 * (`_prime_post_caches( $ids, false, true )`): a page of fifty then asks
 * the database twice, not a hundred times.
 *
 * Markup is not drawn here: {@see wp_get_attachment_image()} already
 * does that, with `srcset`, lazy loading and the alt text, and is what to
 * call for an `<img>` tag.
 *
 * @since 1.0.0
 */
final class Image {

	/**
	 * Whether an id is a picture still in the media library.
	 *
	 * ```php
	 * if ( Image::exists( (int) $term->image_id ) ) {
	 *     // Draw the picture rather than the icon.
	 * }
	 * ```
	 *
	 * @param int $id The attachment.
	 *
	 * Core's test alone is not quite the question: it asks nothing of an
	 * id of 0 but the post the loop is on, and never asks whether the post
	 * is an attachment at all, so a post or a product that happens to carry
	 * an attachment's meta would pass. Both are asked here first.
	 *
	 * @return bool False for 0, a deleted attachment, a post that is not an
	 *              attachment, and an attachment that is not an image.
	 * @since 1.0.0
	 */
	public static function exists( int $id ): bool {
		return $id > 0 && 'attachment' === get_post_type( $id ) && wp_attachment_is_image( $id );
	}

	/**
	 * The address of a picture at one size.
	 *
	 * ```php
	 * $thumbnail = Image::url( (int) $product->image_id );
	 * $avatar    = '' !== $thumbnail ? [ 'image' => $thumbnail ] : [ 'icon' => 'product' ];
	 * ```
	 *
	 * A size the picture was never cut to (a theme's size registered after
	 * the upload, say) gives the nearest one core has, as core does.
	 *
	 * @param int          $id   The attachment.
	 * @param string|int[] $size A registered size, or `[ width, height ]`.
	 *
	 * @return string The URL, or '' when there is no picture.
	 * @since 1.0.0
	 */
	public static function url( int $id, string|array $size = 'thumbnail' ): string {
		$found = self::src( $id, $size );

		return null === $found ? '' : $found['url'];
	}

	/**
	 * A picture at one size, as an API or a template wants it.
	 *
	 * ```php
	 * $image = Image::get( (int) $term->image_id, 'medium' );
	 * // [ 'id' => 42, 'url' => 'https://…-300x200.jpg', 'alt' => 'A yellow field', 'width' => 300, 'height' => 200 ]
	 * ```
	 *
	 * The width and height are of the copy at that address, so an `<img>`
	 * drawn from them keeps its space while it loads.
	 *
	 * @param int          $id   The attachment.
	 * @param string|int[] $size A registered size, or `[ width, height ]`.
	 *
	 * @return array{id: int, url: string, alt: string, width: int, height: int}|null
	 *         Null when there is no picture.
	 * @since 1.0.0
	 */
	public static function get( int $id, string|array $size = 'thumbnail' ): ?array {
		$found = self::src( $id, $size );

		if ( null === $found ) {
			return null;
		}

		return [
			'id'     => $id,
			'url'    => $found['url'],
			'alt'    => self::alt( $id ),
			'width'  => $found['width'],
			'height' => $found['height'],
		];
	}

	/**
	 * What the media library says a picture shows.
	 *
	 * The text somebody typed into the Alternative Text box, as it is kept:
	 * core strips tags when it saves it, and nothing else is done to it here,
	 * so escape it where it is printed (`esc_attr()`), or clean it further
	 * for an API that promises plain text.
	 *
	 * @param int $id The attachment.
	 *
	 * @return string '' when there is none, or no picture.
	 * @since 1.0.0
	 */
	public static function alt( int $id ): string {
		if ( ! self::exists( $id ) ) {
			return '';
		}

		$alt = get_post_meta( $id, '_wp_attachment_image_alt', true );

		return is_scalar( $alt ) ? (string) $alt : '';
	}

	/**
	 * A picture at several sizes, each with its address and dimensions.
	 *
	 * Named sizes come back in the order asked, for a theme or an API that
	 * picks from a known list:
	 *
	 * ```php
	 * Image::sizes( $id, [ 'thumbnail', 'medium', 'large', 'full' ] );
	 * // [ 'thumbnail' => [ 'url' => …, 'width' => 150, 'height' => 150 ], 'medium' => … ]
	 * ```
	 *
	 * With no list, every copy there is, biggest first: `full`, then each
	 * size WordPress cut from the upload by its width, widest first. That
	 * is read from what the upload was actually cut to rather than from the
	 * sizes registered now, so a theme's own sizes count, and sorted by
	 * width because `medium_large` being wider than `large` is a thing
	 * themes do. It is the list to walk for "the largest copy that will do"
	 * -- one under a size limit, of a type a service takes.
	 *
	 * A size core gives no address for is left out.
	 *
	 * @param int           $id    The attachment.
	 * @param string[]|null $names The sizes, or null for every copy there is.
	 *
	 * @return array<string, array{url: string, width: int, height: int}> By size; empty when there is no picture.
	 * @since 1.0.0
	 */
	public static function sizes( int $id, ?array $names = null ): array {
		if ( ! self::exists( $id ) ) {
			return [];
		}

		$sizes = [];

		foreach ( $names ?? self::largest_first( $id ) as $name ) {
			$found = self::found( $id, (string) $name );

			if ( null !== $found ) {
				$sizes[ (string) $name ] = $found;
			}
		}

		return $sizes;
	}

	/**
	 * The file type of one copy of a picture.
	 *
	 * A copy can be of another type than the upload -- a site that turns
	 * its uploads into WebP keeps the original JPEG as `full` -- so the
	 * type of each copy is read from what was written down when it was
	 * made, and the upload's own type is the answer for `full` and for a
	 * copy that says nothing.
	 *
	 * @param int    $id   The attachment.
	 * @param string $size A registered size, or `full`.
	 *
	 * @return string `image/jpeg` and so on; '' when there is no picture.
	 * @since 1.0.0
	 */
	public static function mime( int $id, string $size = 'full' ): string {
		if ( ! self::exists( $id ) ) {
			return '';
		}

		$own = (string) get_post_mime_type( $id );

		if ( 'full' === $size ) {
			return $own;
		}

		$copy = self::meta( $id )['sizes'][ $size ]['mime-type'] ?? '';

		return is_string( $copy ) && '' !== $copy ? $copy : $own;
	}

	/**
	 * Where one copy of a picture is on this server's disk.
	 *
	 * For measuring a file before it is sent somewhere that limits its
	 * size, or reading it into something that takes bytes rather than an
	 * address (a PDF, an email attachment). The copies WordPress cut sit
	 * beside the upload, under the names its meta gives them.
	 *
	 * Empty when the file is not here: a picture offloaded to a bucket
	 * by another plugin is the usual reason, and a caller should treat
	 * "cannot be measured" as exactly that, not as "too big".
	 *
	 * @param int    $id   The attachment.
	 * @param string $size A registered size, or `full` for the upload itself.
	 *
	 * @return string An absolute path to a file that exists, or ''.
	 * @since 1.0.0
	 */
	public static function path( int $id, string $size = 'full' ): string {
		if ( ! self::exists( $id ) ) {
			return '';
		}

		$original = get_attached_file( $id );

		if ( ! is_string( $original ) || '' === $original ) {
			return '';
		}

		if ( 'full' === $size ) {
			return file_exists( $original ) ? $original : '';
		}

		$file = self::meta( $id )['sizes'][ $size ]['file'] ?? '';

		// A name, never a path: meta that has been tampered with to say
		// `../../wp-config.php` is not followed out of the uploads folder.
		if ( ! is_string( $file ) || '' === $file || basename( $file ) !== $file ) {
			return '';
		}

		$path = trailingslashit( dirname( $original ) ) . $file;

		return file_exists( $path ) ? $path : '';
	}

	/**
	 * One size's address and dimensions, when there is a picture.
	 *
	 * @param int          $id   The attachment.
	 * @param string|int[] $size A registered size, or `[ width, height ]`.
	 *
	 * @return array{url: string, width: int, height: int}|null
	 * @since 1.0.0
	 */
	private static function src( int $id, string|array $size ): ?array {
		return self::exists( $id ) ? self::found( $id, $size ) : null;
	}

	/**
	 * What core gives for one size, without asking whether it is a picture
	 * again: for a caller that already has.
	 *
	 * @param int          $id   The attachment.
	 * @param string|int[] $size A registered size, or `[ width, height ]`.
	 *
	 * @return array{url: string, width: int, height: int}|null
	 * @since 1.0.0
	 */
	private static function found( int $id, string|array $size ): ?array {
		$found = wp_get_attachment_image_src( $id, $size );

		if ( ! is_array( $found ) || empty( $found[0] ) || ! is_string( $found[0] ) ) {
			return null;
		}

		return [
			'url'    => $found[0],
			'width'  => (int) ( $found[1] ?? 0 ),
			'height' => (int) ( $found[2] ?? 0 ),
		];
	}

	/**
	 * Every copy there is, biggest first: `full`, then the cut sizes by width.
	 *
	 * `arsort()` keeps sizes of one width in the order the meta lists
	 * them, so the answer is the same on every request.
	 *
	 * @param int $id The attachment.
	 *
	 * @return string[]
	 * @since 1.0.0
	 */
	private static function largest_first( int $id ): array {
		$widths = [];

		foreach ( (array) ( self::meta( $id )['sizes'] ?? [] ) as $name => $size ) {
			$widths[ (string) $name ] = is_array( $size ) ? (int) ( $size['width'] ?? 0 ) : 0;
		}

		arsort( $widths );

		return array_merge( [ 'full' ], array_keys( $widths ) );
	}

	/**
	 * The attachment's meta, always an array.
	 *
	 * @param int $id The attachment.
	 *
	 * @return array<string, mixed>
	 * @since 1.0.0
	 */
	private static function meta( int $id ): array {
		$meta = wp_get_attachment_metadata( $id );

		return is_array( $meta ) ? $meta : [];
	}
}
