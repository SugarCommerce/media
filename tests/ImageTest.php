<?php
/**
 * A picture asked for by id: there or not, at a size, with its alt text,
 * its copies biggest first, and the file behind each.
 *
 * @package SugarCommerce\Media
 */

declare( strict_types=1 );

namespace SugarCommerce\Media\Tests;

use SugarCommerce\Media\Image;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass( Image::class )]
final class ImageTest extends TestCase {

	/** A photograph, cut to the usual sizes and two of a theme's. */
	private const int PHOTO = 10;

	/** A PDF with a rendered preview: core would give its address. */
	private const int DOCUMENT = 11;

	/** An image post whose file has gone. */
	private const int NO_FILE = 12;

	/** A post that is not an attachment, carrying an attachment's meta. */
	private const int NOT_ATTACHMENT = 13;

	/** Not in the library at all. */
	private const int GONE = 999;

	/**
	 * A folder standing in for wp-content/uploads.
	 *
	 * @var string
	 */
	private string $uploads = '';

	protected function setUp(): void {
		$this->uploads = sys_get_temp_dir() . '/media-test-' . bin2hex( random_bytes( 4 ) );
		mkdir( $this->uploads . '/2026/12', 0777, true );

		$GLOBALS['media_uploads_dir'] = $this->uploads;
		$GLOBALS['media_library']     = [
			self::PHOTO    => [
				'mime' => 'image/jpeg',
				'file' => '/2026/12/field.jpg',
				'alt'  => 'A yellow field',
				'meta' => [
					'width'  => 2400,
					'height' => 1600,
					'sizes'  => [
						'thumbnail'    => [
							'file' => 'field-150x150.jpg',
							'width' => 150,
							'height' => 150,
						],
						'medium'       => [
							'file' => 'field-300x200.jpg',
							'width' => 300,
							'height' => 200,
						],
						'large'        => [
							'file' => 'field-1024x683.jpg',
							'width' => 1024,
							'height' => 683,
						],
						'medium_large' => [
							'file' => 'field-768x512.jpg',
							'width' => 768,
							'height' => 512,
						],
						'hero'         => [
							'file' => 'field-2000x1333.webp',
							'width' => 2000,
							'height' => 1333,
							'mime-type' => 'image/webp',
						],
						'square'       => [
							'file' => 'field-150x150-c.jpg',
							'width' => 150,
							'height' => 150,
							'mime-type' => 'image/jpeg',
						],
					],
				],
			],
			self::DOCUMENT => [
				'mime' => 'application/pdf',
				'file' => '/2026/12/menu.pdf',
				'alt'  => 'The menu',
				'meta' => [
					'sizes' => [
						'full' => [
							'file' => 'menu-pdf.jpg',
							'width' => 1088,
							'height' => 1408,
							'mime-type' => 'image/jpeg',
						],
					],
				],
			],
			self::NOT_ATTACHMENT => [
				'type' => 'post',
				'mime' => 'image/jpeg',
				'file' => '/2026/12/copied.jpg',
				'alt'  => 'Copied',
			],
			self::NO_FILE  => [
				'mime' => 'image/png',
				'file' => '',
				'alt'  => 'Lost',
			],
		];

		unset( $GLOBALS['media_src_filter'] );
	}

	protected function tearDown(): void {
		foreach ( (array) glob( $this->uploads . '/2026/12/*' ) as $file ) {
			unlink( (string) $file );
		}

		rmdir( $this->uploads . '/2026/12' );
		rmdir( $this->uploads . '/2026' );
		rmdir( $this->uploads );

		unset( $GLOBALS['media_src_filter'], $GLOBALS['media_uploads_dir'], $GLOBALS['media_current_post'] );
	}

	/**
	 * Ids that are no picture, each for a different reason.
	 *
	 * @return array<string, array{0: int}>
	 */
	public static function absent(): array {
		return [
			'no id'              => [ 0 ],
			'a negative id'      => [ -3 ],
			'deleted'            => [ self::GONE ],
			'a document'         => [ self::DOCUMENT ],
			'an image with no file' => [ self::NO_FILE ],
			'not an attachment' => [ self::NOT_ATTACHMENT ],
		];
	}

	public function test_a_picture_in_the_library_exists(): void {
		$this->assertTrue( Image::exists( self::PHOTO ) );
	}

	#[DataProvider( 'absent' )]
	public function test_what_is_not_a_picture_does_not_exist( int $id ): void {
		$this->assertFalse( Image::exists( $id ) );
	}

	/**
	 * Every question about something that is no picture has the empty
	 * answer -- never an error, never core's `false`, and never a
	 * document's preview passed off as a picture.
	 */
	#[DataProvider( 'absent' )]
	public function test_what_is_not_a_picture_has_no_answers( int $id ): void {
		$this->assertSame( '', Image::url( $id ) );
		$this->assertSame( '', Image::url( $id, 'full' ) );
		$this->assertNull( Image::get( $id, 'medium' ) );
		$this->assertSame( '', Image::alt( $id ) );
		$this->assertSame( [], Image::sizes( $id ) );
		$this->assertSame( [], Image::sizes( $id, [ 'thumbnail', 'full' ] ) );
		$this->assertSame( '', Image::mime( $id ) );
		$this->assertSame( '', Image::mime( $id, 'full' ) );
		$this->assertSame( '', Image::path( $id ) );
	}

	/**
	 * An id of 0 is "no picture", not core's "the post the loop is on" --
	 * a product with no image on a page whose post is an attachment does
	 * not get that attachment's picture.
	 */
	public function test_no_id_is_never_the_current_post(): void {
		$GLOBALS['media_current_post'] = self::PHOTO;

		$this->assertTrue( wp_attachment_is_image( 0 ), 'Core would say yes.' );
		$this->assertFalse( Image::exists( 0 ) );
		$this->assertSame( '', Image::url( 0 ) );
	}

	/**
	 * A document's file being on this disk does not make it a picture's.
	 */
	public function test_a_document_on_this_disk_has_no_picture_path(): void {
		touch( $this->uploads . '/2026/12/menu.pdf' );

		$this->assertSame( '', Image::path( self::DOCUMENT ) );
		$this->assertSame( '', Image::path( self::DOCUMENT, 'full' ) );
	}

	/**
	 * The guard is the library's: core alone would answer for the document.
	 */
	public function test_core_would_have_given_the_document_an_address(): void {
		$this->assertIsArray( wp_get_attachment_image_src( self::DOCUMENT, 'full' ) );
		$this->assertSame( '', Image::url( self::DOCUMENT, 'full' ) );
	}

	public function test_a_url_is_the_thumbnail_unless_asked_otherwise(): void {
		$this->assertSame( MEDIA_UPLOADS_URL . '/2026/12/field-150x150.jpg', Image::url( self::PHOTO ) );
		$this->assertSame( MEDIA_UPLOADS_URL . '/2026/12/field-300x200.jpg', Image::url( self::PHOTO, 'medium' ) );
		$this->assertSame( MEDIA_UPLOADS_URL . '/2026/12/field.jpg', Image::url( self::PHOTO, 'full' ) );
	}

	/**
	 * A size the upload was never cut to is what core gives for it.
	 */
	public function test_a_size_never_cut_is_what_core_gives(): void {
		$this->assertSame( MEDIA_UPLOADS_URL . '/2026/12/field.jpg', Image::url( self::PHOTO, 'never-registered' ) );
		$this->assertSame( MEDIA_UPLOADS_URL . '/2026/12/field.jpg', Image::url( self::PHOTO, [ 64, 64 ] ) );
	}

	/**
	 * An address is asked of core every time, so a plugin that moves the
	 * library elsewhere is honoured -- and one that says "none" is too.
	 */
	public function test_core_filters_are_honoured(): void {
		$GLOBALS['media_src_filter'] = static function ( $found ) {
			return is_array( $found ) ? [ str_replace( MEDIA_UPLOADS_URL, 'https://cdn.test', $found[0] ), $found[1], $found[2], $found[3] ] : $found;
		};

		$this->assertSame( 'https://cdn.test/2026/12/field-150x150.jpg', Image::url( self::PHOTO ) );

		foreach ( [ false, [], [ '' ], [ 0, 10, 10 ], null ] as $none ) {
			$GLOBALS['media_src_filter'] = static fn() => $none;

			$this->assertSame( '', Image::url( self::PHOTO ), var_export( $none, true ) );
			$this->assertNull( Image::get( self::PHOTO ), var_export( $none, true ) );
			$this->assertSame( [], Image::sizes( self::PHOTO ), var_export( $none, true ) );
		}
	}

	/**
	 * The shape, in its order, with that copy's own dimensions.
	 */
	public function test_get_is_the_picture_at_a_size(): void {
		$this->assertSame(
			[
				'id'     => self::PHOTO,
				'url'    => MEDIA_UPLOADS_URL . '/2026/12/field-300x200.jpg',
				'alt'    => 'A yellow field',
				'width'  => 300,
				'height' => 200,
			],
			Image::get( self::PHOTO, 'medium' )
		);

		$this->assertSame( 150, Image::get( self::PHOTO )['width'], 'The thumbnail unless asked otherwise.' );
		$this->assertSame( 2400, Image::get( self::PHOTO, 'full' )['width'] );
	}

	/**
	 * Missing dimensions are numbers, not nulls.
	 */
	public function test_dimensions_core_leaves_out_are_zero(): void {
		$GLOBALS['media_src_filter'] = static fn() => [ 'https://cdn.test/a.jpg' ];

		$image = Image::get( self::PHOTO );

		$this->assertSame( 0, $image['width'] );
		$this->assertSame( 0, $image['height'] );
	}

	/**
	 * Dimensions a filter hands back as strings are numbers.
	 */
	public function test_dimensions_are_numbers(): void {
		$GLOBALS['media_src_filter'] = static fn() => [ 'https://cdn.test/a.jpg', '300', '200', false ];

		$image = Image::get( self::PHOTO );

		$this->assertSame( 300, $image['width'] );
		$this->assertSame( 200, $image['height'] );
		$this->assertSame( [
			'url' => 'https://cdn.test/a.jpg',
			'width' => 300,
			'height' => 200,
		], Image::sizes( self::PHOTO, [ 'medium' ] )['medium'] );
	}

	/**
	 * Alt text is what was kept, untouched: escaping is the printer's.
	 */
	public function test_alt_is_what_the_library_keeps(): void {
		$this->assertSame( 'A yellow field', Image::alt( self::PHOTO ) );

		$GLOBALS['media_library'][ self::PHOTO ]['alt'] = '  Field & "sky"  ';
		$this->assertSame( '  Field & "sky"  ', Image::alt( self::PHOTO ) );

		$GLOBALS['media_library'][ self::PHOTO ]['alt'] = 42;
		$this->assertSame( '42', Image::alt( self::PHOTO ) );

		$GLOBALS['media_library'][ self::PHOTO ]['alt'] = [ 'not', 'text' ];
		$this->assertSame( '', Image::alt( self::PHOTO ) );

		unset( $GLOBALS['media_library'][ self::PHOTO ]['alt'] );
		$this->assertSame( '', Image::alt( self::PHOTO ) );
	}

	/**
	 * Named sizes come back in the order asked, each with its dimensions.
	 */
	public function test_named_sizes_come_back_in_the_order_asked(): void {
		$this->assertSame(
			[
				'large'     => [
					'url' => MEDIA_UPLOADS_URL . '/2026/12/field-1024x683.jpg',
					'width' => 1024,
					'height' => 683,
				],
				'thumbnail' => [
					'url' => MEDIA_UPLOADS_URL . '/2026/12/field-150x150.jpg',
					'width' => 150,
					'height' => 150,
				],
				'full'      => [
					'url' => MEDIA_UPLOADS_URL . '/2026/12/field.jpg',
					'width' => 2400,
					'height' => 1600,
				],
			],
			Image::sizes( self::PHOTO, [ 'large', 'thumbnail', 'full' ] )
		);
	}

	/**
	 * A size core gives nothing for is left out, not returned empty.
	 */
	public function test_a_size_with_no_address_is_left_out(): void {
		$GLOBALS['media_src_filter'] = static fn( $found, $id, $size ) => 'medium' === $size ? false : $found;

		$this->assertSame( [ 'thumbnail', 'large' ], array_keys( Image::sizes( self::PHOTO, [ 'thumbnail', 'medium', 'large' ] ) ) );
	}

	/**
	 * With no list, every copy, biggest first: the upload, then by width --
	 * a theme's `hero` above `large`, `medium_large` above `medium` -- and
	 * two of one width in the order the meta lists them.
	 */
	public function test_every_copy_comes_back_biggest_first(): void {
		$sizes = Image::sizes( self::PHOTO );

		$this->assertSame( [ 'full', 'hero', 'large', 'medium_large', 'medium', 'thumbnail', 'square' ], array_keys( $sizes ) );
		$this->assertSame( MEDIA_UPLOADS_URL . '/2026/12/field-2000x1333.webp', $sizes['hero']['url'] );
	}

	/**
	 * An upload with no meta (one being processed, or imported without it)
	 * is still its own one copy.
	 */
	public function test_with_no_meta_the_upload_is_the_one_copy(): void {
		unset( $GLOBALS['media_library'][ self::PHOTO ]['meta'] );

		$this->assertSame( [ 'full' ], array_keys( Image::sizes( self::PHOTO ) ) );
		$this->assertSame( 'image/jpeg', Image::mime( self::PHOTO, 'medium' ) );
		$this->assertSame( '', Image::path( self::PHOTO, 'medium' ) );
	}

	/**
	 * A copy's own type when one was written down, the upload's otherwise.
	 */
	public function test_each_copy_has_its_own_type(): void {
		$this->assertSame( 'image/jpeg', Image::mime( self::PHOTO ) );
		$this->assertSame( 'image/jpeg', Image::mime( self::PHOTO, 'full' ) );
		$this->assertSame( 'image/webp', Image::mime( self::PHOTO, 'hero' ) );
		$this->assertSame( 'image/jpeg', Image::mime( self::PHOTO, 'medium' ), 'Nothing written down: the upload\'s.' );
		$this->assertSame( 'image/jpeg', Image::mime( self::PHOTO, 'never-registered' ) );
	}

	/**
	 * `full` is the upload, whatever the meta says of a copy by that name
	 * (a document's preview is kept under it).
	 */
	public function test_full_is_always_the_upload_type(): void {
		$GLOBALS['media_library'][ self::PHOTO ]['meta']['sizes']['full'] = [
			'file' => 'field-full.png',
			'width' => 2400,
			'height' => 1600,
			'mime-type' => 'image/png',
		];

		$this->assertSame( 'image/jpeg', Image::mime( self::PHOTO, 'full' ) );
	}

	/**
	 * A converted upload: the copies are WebP, the original is not.
	 */
	public function test_the_upload_type_is_not_a_copy_type(): void {
		$GLOBALS['media_library'][ self::PHOTO ]['mime'] = 'image/heic';

		$this->assertSame( 'image/heic', Image::mime( self::PHOTO ) );
		$this->assertSame( 'image/webp', Image::mime( self::PHOTO, 'hero' ) );
	}

	/**
	 * The upload, and a copy beside it, when they are on this disk.
	 */
	public function test_a_file_on_this_disk_has_a_path(): void {
		touch( $this->uploads . '/2026/12/field.jpg' );
		touch( $this->uploads . '/2026/12/field-300x200.jpg' );

		$this->assertSame( $this->uploads . '/2026/12/field.jpg', Image::path( self::PHOTO ) );
		$this->assertSame( $this->uploads . '/2026/12/field.jpg', Image::path( self::PHOTO, 'full' ) );
		$this->assertSame( $this->uploads . '/2026/12/field-300x200.jpg', Image::path( self::PHOTO, 'medium' ) );
	}

	/**
	 * Offloaded, or never cut: not here, which is not an error.
	 */
	public function test_a_file_not_on_this_disk_has_none(): void {
		$this->assertSame( '', Image::path( self::PHOTO ), 'The upload is not on the disk.' );
		$this->assertSame( '', Image::path( self::PHOTO, 'medium' ), 'Nor is the copy.' );

		touch( $this->uploads . '/2026/12/field.jpg' );

		$this->assertSame( '', Image::path( self::PHOTO, 'medium' ), 'The upload being here says nothing of a copy.' );
		$this->assertSame( '', Image::path( self::PHOTO, 'never-registered' ) );
	}

	/**
	 * A copy's name in the meta is a name: one that climbs out of the
	 * uploads folder is not followed, even to a file that is there.
	 */
	public function test_a_copy_name_is_never_a_path(): void {
		touch( $this->uploads . '/2026/12/field.jpg' );
		touch( $this->uploads . '/secret.php' );

		$GLOBALS['media_library'][ self::PHOTO ]['meta']['sizes']['medium']['file'] = '../../secret.php';

		$this->assertSame( '', Image::path( self::PHOTO, 'medium' ) );

		unlink( $this->uploads . '/secret.php' );
	}
}
