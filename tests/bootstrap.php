<?php
/**
 * PHPUnit bootstrap.
 *
 * Everything this library knows about an attachment it asks core, so core
 * is stubbed here: a small media library in `$GLOBALS['media_library']`,
 * by id, and the handful of functions that read it, each as close to
 * core's behaviour as the tests depend on and no closer. SugarCart's
 * integration suite asks the same questions of WordPress itself.
 *
 * An attachment is:
 *
 * ```php
 * [
 *     'mime' => 'image/jpeg',       // post_mime_type
 *     'file' => '/uploads/2026/12/a.jpg', // _wp_attached_file, absolute; '' for none
 *     'meta' => [ 'width' => …, 'height' => …, 'sizes' => [ name => [ 'file', 'width', 'height', 'mime-type' ] ] ],
 *     'alt'  => 'What it shows',
 * ]
 * ```
 *
 * @package SugarCommerce\Media
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

/**
 * The library, by attachment id.
 *
 * @var array<int, array<string, mixed>>
 */
$GLOBALS['media_library'] = [];

/**
 * Where the stubbed uploads folder is served from.
 */
const MEDIA_UPLOADS_URL = 'https://shop.test/wp-content/uploads';

/**
 * One attachment, or null.
 *
 * An id of 0 is the current post, as core's get_post() has it:
 * `$GLOBALS['media_current_post']`.
 *
 * @param int $id Attachment id.
 *
 * @return array<string, mixed>|null
 */
function media_test_attachment( int $id ): ?array {
	// Core's get_post( 0 ) is the post the loop is on, not nothing.
	if ( $id < 1 ) {
		$id = (int) ( $GLOBALS['media_current_post'] ?? 0 );
	}

	return $GLOBALS['media_library'][ $id ] ?? null;
}

/**
 * Core's: an attachment with a file whose type is an image.
 *
 * Core reads the post, then `_wp_attached_file`, then the mime type, then
 * the extension; this does the same with the stub library.
 *
 * @param int $id Attachment id.
 *
 * @return bool
 */
function wp_attachment_is_image( $id ): bool {
	$post = media_test_attachment( (int) $id );

	if ( null === $post || '' === (string) ( $post['file'] ?? '' ) ) {
		return false;
	}

	if ( str_starts_with( (string) ( $post['mime'] ?? '' ), 'image/' ) ) {
		return true;
	}

	return false;
}

/**
 * Core's: an address, width and height for a size, or false.
 *
 * Like core's image_downsize(): `full` is the upload, a size the upload was
 * cut to is that copy, any other size is the upload at its own size. Like
 * core, it does not ask whether the attachment is an image -- a document
 * with a `full` preview in its meta gets the preview -- which is exactly
 * what the library has to guard against. `$GLOBALS['media_src_filter']`
 * stands in for the `wp_get_attachment_image_src` filter, as an offload
 * plugin uses it.
 *
 * @param int          $id   Attachment id.
 * @param string|int[] $size A size.
 *
 * @return array{0: string, 1: int, 2: int, 3: bool}|false
 */
function wp_get_attachment_image_src( $id, $size = 'thumbnail' ) {
	$post  = media_test_attachment( (int) $id );
	$found = false;

	if ( null !== $post && '' !== (string) ( $post['file'] ?? '' ) ) {
		$file  = (string) $post['file'];
		$dir   = MEDIA_UPLOADS_URL . dirname( $file ) . '/';
		$meta  = (array) ( $post['meta'] ?? [] );
		$sizes = (array) ( $meta['sizes'] ?? [] );
		$image = str_starts_with( (string) ( $post['mime'] ?? '' ), 'image/' );

		if ( ! $image ) {
			// A document: only its rendered preview, when it has one.
			if ( isset( $sizes['full'] ) ) {
				$found = [ $dir . $sizes['full']['file'], (int) $sizes['full']['width'], (int) $sizes['full']['height'], false ];
			}
		} elseif ( is_string( $size ) && isset( $sizes[ $size ] ) ) {
			$found = [ $dir . $sizes[ $size ]['file'], (int) $sizes[ $size ]['width'], (int) $sizes[ $size ]['height'], true ];
		} else {
			$found = [ MEDIA_UPLOADS_URL . $file, (int) ( $meta['width'] ?? 0 ), (int) ( $meta['height'] ?? 0 ), false ];
		}
	}

	if ( isset( $GLOBALS['media_src_filter'] ) ) {
		$found = ( $GLOBALS['media_src_filter'] )( $found, (int) $id, $size );
	}

	return $found;
}

/**
 * Core's: one meta value, '' when there is none.
 *
 * @param int    $id     Post id.
 * @param string $key    Meta key.
 * @param bool   $single One value.
 *
 * @return mixed
 */
function get_post_meta( $id, $key = '', $single = false ) {
	$post = media_test_attachment( (int) $id );

	if ( '_wp_attachment_image_alt' === $key && null !== $post && array_key_exists( 'alt', $post ) ) {
		return $post['alt'];
	}

	return $single ? '' : [];
}

/**
 * Core's: the post's type, false for no post. An attachment unless the
 * stub says `'type'`.
 *
 * @param int $id Post id.
 *
 * @return string|false
 */
function get_post_type( $id ) {
	$post = media_test_attachment( (int) $id );

	return null === $post ? false : (string) ( $post['type'] ?? 'attachment' );
}

/**
 * Core's: the post's mime type, false for no post.
 *
 * @param int $id Post id.
 *
 * @return string|false
 */
function get_post_mime_type( $id ) {
	$post = media_test_attachment( (int) $id );

	return null === $post ? false : (string) ( $post['mime'] ?? '' );
}

/**
 * Core's: the upload's absolute path, false without one.
 *
 * @param int $id Attachment id.
 *
 * @return string|false
 */
function get_attached_file( $id ) {
	$post = media_test_attachment( (int) $id );
	$file = null === $post ? '' : (string) ( $post['file'] ?? '' );

	if ( '' === $file ) {
		return false;
	}

	return (string) ( $GLOBALS['media_uploads_dir'] ?? '/nowhere' ) . $file;
}

/**
 * Core's: the attachment's meta, false without any.
 *
 * @param int $id Attachment id.
 *
 * @return array<string, mixed>|false
 */
function wp_get_attachment_metadata( $id ) {
	$post = media_test_attachment( (int) $id );

	return null === $post || ! isset( $post['meta'] ) ? false : $post['meta'];
}

/**
 * Core's: one slash on the end.
 *
 * @param string $value A path.
 *
 * @return string
 */
function trailingslashit( $value ): string {
	return rtrim( (string) $value, '/\\' ) . '/';
}

/**
 * Core's error, as much of it as Upload asks.
 */
final class WP_Error {

	/**
	 * Constructor.
	 *
	 * @param string $code    The code.
	 * @param string $message The words.
	 */
	public function __construct( public string $code = '', public string $message = '' ) {}
}

/**
 * Core's: whether a value is an error.
 *
 * @param mixed $thing The value.
 *
 * @return bool
 */
function is_wp_error( $thing ): bool {
	return $thing instanceof WP_Error;
}

/**
 * Core's: the type of a file by its name and by its bytes, the two agreeing.
 *
 * Core reads the real type of a picture with finfo and refuses a name
 * that says otherwise; so does this.
 *
 * @param string                $file     The file.
 * @param string                $filename Its name.
 * @param array<string, string> $mimes    Extension pattern to type.
 *
 * @return array{ext: string|false, type: string|false, proper_filename: string|false}
 */
function wp_check_filetype_and_ext( $file, $filename, $mimes = null ): array {
	$none = [
		'ext'             => false,
		'type'            => false,
		'proper_filename' => false,
	];
	$ext  = strtolower( pathinfo( (string) $filename, PATHINFO_EXTENSION ) );

	foreach ( (array) $mimes as $pattern => $type ) {
		if ( in_array( $ext, explode( '|', (string) $pattern ), true ) ) {
			$real = ( new finfo( FILEINFO_MIME_TYPE ) )->file( (string) $file );

			return $real === $type ? [
				'ext'             => $ext,
				'type'            => $type,
				'proper_filename' => false,
			] : $none;
		}
	}

	return $none;
}

/**
 * Core's image editor, played with GD: it reads a picture's pixels and
 * writes new ones, as core's GD editor does, and nothing else of the file.
 */
final class Media_Test_Editor {

	/**
	 * The picture.
	 *
	 * @var \GdImage
	 */
	public \GdImage $image;

	/**
	 * What resize() was asked, if anything.
	 *
	 * @var array<int, int>|null
	 */
	public ?array $resized = null;

	/**
	 * Constructor.
	 *
	 * @param \GdImage $image The picture.
	 */
	public function __construct( \GdImage $image ) {
		$this->image = $image;
	}

	/**
	 * Its size.
	 *
	 * @return array{width: int, height: int}
	 */
	public function get_size(): array {
		return [
			'width'  => imagesx( $this->image ),
			'height' => imagesy( $this->image ),
		];
	}

	/**
	 * Fit inside a box.
	 *
	 * @param int  $width  Most wide.
	 * @param int  $height Most high.
	 * @param bool $crop   Unused.
	 *
	 * @return bool
	 */
	public function resize( $width, $height, $crop = false ): bool {
		unset( $crop );

		$this->resized = [ (int) $width, (int) $height ];
		$scale         = min( $width / imagesx( $this->image ), $height / imagesy( $this->image ) );
		$this->image   = imagescale( $this->image, (int) round( imagesx( $this->image ) * $scale ), (int) round( imagesy( $this->image ) * $scale ) );

		return true;
	}

	/**
	 * Write it.
	 *
	 * @param string $destination Where.
	 * @param string $type        As what.
	 *
	 * @return array{path: string}|WP_Error
	 */
	public function save( $destination, $type ) {
		$written = match ( $type ) {
			'image/png'  => imagepng( $this->image, $destination ),
			'image/webp' => imagewebp( $this->image, $destination ),
			default      => imagejpeg( $this->image, $destination, 82 ),
		};

		return $written ? [ 'path' => $destination ] : new WP_Error( 'image_save_error', 'Not written.' );
	}
}

/**
 * Core's: an editor for a picture, or an error.
 *
 * @param string $path The picture.
 *
 * @return Media_Test_Editor|WP_Error
 */
function wp_get_image_editor( $path ) {
	$data  = is_readable( (string) $path ) ? (string) file_get_contents( (string) $path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A test's own file.
	$image = '' !== $data ? @imagecreatefromstring( $data ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Not a picture is the answer.

	return $image instanceof \GdImage ? new Media_Test_Editor( $image ) : new WP_Error( 'invalid_image', 'Not a picture.' );
}
