<?php
/**
 * Tests for Upload.
 *
 * @package SugarCommerce\Media
 */

declare( strict_types=1 );

namespace SugarCommerce\Media\Tests;

use PHPUnit\Framework\TestCase;
use SugarCommerce\Media\Upload;

/**
 * A visitor's picture: what it is, and a clean copy of it.
 */
final class UploadTest extends TestCase {

	/**
	 * Files made by a test.
	 *
	 * @var string[]
	 */
	private array $made = [];

	/**
	 * Remove them.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ( $this->made as $file ) {
			if ( is_file( $file ) ) {
				unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- A test's own file.
			}
		}

		parent::tearDown();
	}

	/**
	 * A file of a test's own.
	 *
	 * @param string $bytes What is in it.
	 *
	 * @return string Its path.
	 */
	private function file( string $bytes ): string {
		$path         = (string) tempnam( sys_get_temp_dir(), 'upl' );
		$this->made[] = $path;

		file_put_contents( $path, $bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A test's own file.

		return $path;
	}

	/**
	 * A picture of a size, as bytes of a type.
	 *
	 * @param int    $width  Wide.
	 * @param int    $height High.
	 * @param string $type   `jpeg` or `png`.
	 *
	 * @return string
	 */
	private static function picture( int $width = 40, int $height = 30, string $type = 'jpeg' ): string {
		$image = imagecreatetruecolor( $width, $height );

		imagefill( $image, 0, 0, (int) imagecolorallocate( $image, 200, 30, 30 ) );
		ob_start();

		'png' === $type ? imagepng( $image ) : imagejpeg( $image );

		return (string) ob_get_clean();
	}

	/**
	 * A JPEG with a camera's notes in it: an APP1 Exif segment naming a
	 * place, put straight after the start of the file as a camera does.
	 *
	 * @return string
	 */
	private static function jpeg_with_exif(): string {
		$jpeg    = self::picture( 3000, 1500 );
		$payload = "Exif\0\0" . 'GPSLatitude 51.5007 GPSLongitude -0.1246 Canon EOS';
		$segment = "\xFF\xE1" . pack( 'n', strlen( $payload ) + 2 ) . $payload;

		return substr( $jpeg, 0, 2 ) . $segment . substr( $jpeg, 2 );
	}

	public function test_a_jpeg_is_a_jpeg(): void {
		$checked = Upload::check_image( $this->file( self::picture() ), 'holiday.JPG', Upload::PHOTOS, 1024 * 1024 );

		$this->assertTrue( $checked['ok'] );
		$this->assertSame( 'image/jpeg', $checked['type'] );
		$this->assertSame( 'jpg', $checked['ext'] );
	}

	public function test_a_script_named_as_a_picture_is_refused(): void {
		$checked = Upload::check_image( $this->file( '<?php echo "hi"; ?>' ), 'photo.jpg' );

		$this->assertFalse( $checked['ok'] );
		$this->assertSame( 'type', $checked['reason'] );
	}

	public function test_a_png_named_as_a_jpeg_is_refused(): void {
		$this->assertSame( 'type', Upload::check_image( $this->file( self::picture( 10, 10, 'png' ) ), 'photo.jpg' )['reason'] );
	}

	public function test_a_type_not_asked_for_is_refused(): void {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';

		$this->assertSame( 'type', Upload::check_image( $this->file( $svg ), 'logo.svg' )['reason'] );
		$this->assertSame( 'type', Upload::check_image( $this->file( self::picture( 10, 10, 'png' ) ), 'a.png', [ 'jpg|jpeg' => 'image/jpeg' ] )['reason'] );
	}

	public function test_too_big_and_missing(): void {
		$this->assertSame( 'size', Upload::check_image( $this->file( self::picture() ), 'a.jpg', Upload::PHOTOS, 10 )['reason'] );
		$this->assertSame( 'missing', Upload::check_image( '/nowhere/at/all.jpg', 'a.jpg' )['reason'] );
		$this->assertSame( 'size', Upload::check_image( $this->file( '' ), 'a.jpg' )['reason'] );
	}

	public function test_a_jpeg_whose_bytes_are_broken_is_refused(): void {
		// The start of a JPEG and nothing a picture can be read from.
		$this->assertFalse( Upload::check_image( $this->file( "\xFF\xD8\xFF\xE0" . str_repeat( 'x', 64 ) ), 'a.jpg' )['ok'] );
	}

	public function test_the_copy_leaves_the_cameras_notes_behind_and_is_made_smaller(): void {
		$source = $this->file( self::jpeg_with_exif() );

		$this->assertStringContainsString( 'GPSLatitude', (string) file_get_contents( $source ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A test's own file.

		$destination  = sys_get_temp_dir() . '/upl-copy-' . uniqid() . '.jpg';
		$this->made[] = $destination;

		$copy = Upload::clean_copy( $source, $destination, 'image/jpeg', 2000 );

		$this->assertSame( $destination, $copy );

		$bytes = (string) file_get_contents( $copy ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A test's own file.

		$this->assertStringNotContainsString( 'GPSLatitude', $bytes );
		$this->assertStringNotContainsString( "Exif\0\0", $bytes );
		$this->assertSame( [ 2000, 1000 ], array_slice( (array) getimagesize( $copy ), 0, 2 ) );
	}

	public function test_a_small_picture_keeps_its_size(): void {
		$destination  = sys_get_temp_dir() . '/upl-copy-' . uniqid() . '.png';
		$this->made[] = $destination;

		$copy = Upload::clean_copy( $this->file( self::picture( 40, 30, 'png' ) ), $destination, 'image/png', 2000 );

		$this->assertSame( [ 40, 30 ], array_slice( (array) getimagesize( $copy ), 0, 2 ) );
	}

	public function test_what_is_not_a_picture_makes_no_copy(): void {
		$this->assertSame( '', Upload::clean_copy( $this->file( 'not a picture' ), sys_get_temp_dir() . '/upl-none.jpg', 'image/jpeg' ) );
	}
}
