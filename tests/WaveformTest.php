<?php
/**
 * A waveform in the player's compact form, and read from a WAV.
 *
 * @package SugarCommerce\Media
 */

declare( strict_types=1 );

namespace SugarCommerce\Media\Tests;

use SugarCommerce\Media\Waveform;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass( Waveform::class )]
final class WaveformTest extends TestCase {

	/**
	 * Files written by a test, removed after it.
	 *
	 * @var string[]
	 */
	private array $files = array();

	protected function tearDown(): void {
		foreach ( $this->files as $file ) {
			if ( is_file( $file ) ) {
				unlink( $file );
			}
		}

		parent::tearDown();
	}

	public function test_it_encodes_as_the_player_and_waveform_gen_do(): void {
		// waveform-gen's own example: encodeCompactPeaks([0, 0.5, 1]).
		$this->assertSame( 'wp1:AID_', Waveform::encode( array( 0, 0.5, 1 ) ) );

		// Clamped, and a non-number is silence.
		$this->assertSame( 'wp1:AP8A', Waveform::encode( array( -2, 7, 'loud' ) ) );
	}

	public function test_it_decodes_what_it_encodes(): void {
		$peaks = Waveform::decode( Waveform::encode( array( 0, 0.25, 1 ) ) );

		$this->assertCount( 3, $peaks );
		$this->assertSame( 0.0, $peaks[0] );
		$this->assertEqualsWithDelta( 0.25, $peaks[1], 1 / 255 );
		$this->assertSame( 1.0, $peaks[2] );
		$this->assertSame( array(), Waveform::decode( 'nope' ) );
	}

	/**
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public static function strings(): array {
		return array(
			'the example'        => array( 'wp1:AID_', true ),
			'no prefix'          => array( 'AID_', false ),
			'empty'              => array( 'wp1:', false ),
			'padding'            => array( 'wp1:AID=', false ),
			'standard alphabet'  => array( 'wp1:AI+/', false ),
			'a stray character'  => array( 'wp1:AIDAA', false ),
			'markup'             => array( 'wp1:"><b>', false ),
			'longest taken'      => array( Waveform::encode( array_fill( 0, Waveform::MOST, 0.5 ) ), true ),
			'one slice too many' => array( Waveform::encode( array_fill( 0, Waveform::MOST + 3, 0.5 ) ), false ),
		);
	}

	#[DataProvider( 'strings' )]
	public function test_it_knows_a_string_the_player_can_draw( string $peaks, bool $valid ): void {
		$this->assertSame( $valid, Waveform::valid( $peaks ) );
	}

	/**
	 * @return array<string, array{0: int, 1: int}>
	 */
	public static function formats(): array {
		return array(
			'8-bit'             => array( 1, 8 ),
			'16-bit'            => array( 1, 16 ),
			'24-bit'            => array( 1, 24 ),
			'32-bit'            => array( 1, 32 ),
			'32-bit float'      => array( 3, 32 ),
			'16-bit extensible' => array( 0xFFFE, 16 ),
		);
	}

	/**
	 * Quiet, then loud, then silent: the slices follow, the loudest is 1.
	 */
	#[DataProvider( 'formats' )]
	public function test_it_reads_a_wav( int $format, int $bits ): void {
		$rate    = 8000;
		$samples = array_merge( $this->tone( 4000, 0.25 ), $this->tone( 4000, 0.75 ), array_fill( 0, 4000, 0.0 ) );
		$file    = $this->wav( $samples, $rate, 2, $bits, $format );
		$read    = Waveform::from_file( $file, 6 );

		$this->assertNotNull( $read );
		$this->assertEqualsWithDelta( 1.5, $read['duration'], 0.001 );

		$peaks = Waveform::decode( $read['peaks'] );

		$this->assertCount( 6, $peaks );
		$this->assertEqualsWithDelta( 1 / 3, $peaks[0], 0.02 );
		$this->assertEqualsWithDelta( 1 / 3, $peaks[1], 0.02 );
		$this->assertSame( 1.0, $peaks[2] );
		$this->assertSame( 1.0, $peaks[3] );
		$this->assertSame( 0.0, $peaks[4] );
		$this->assertSame( 0.0, $peaks[5] );
	}

	/**
	 * A long file is read in runs, and still finds where it is loud.
	 */
	public function test_a_long_file_is_read_in_runs(): void {
		// 40 seconds at 8 kHz, mono; loud for the second half only.
		$samples = array_merge( array_fill( 0, 160000, 0.1 ), $this->tone( 160000, 0.8 ) );
		$peaks   = Waveform::decode( (string) Waveform::from_file( $this->wav( $samples, 8000, 1, 16, 1 ), 8 )['peaks'] );

		$this->assertEqualsWithDelta( 0.125, $peaks[0], 0.01 );
		$this->assertSame( 1.0, $peaks[7] );
	}

	public function test_the_loudest_channel_counts(): void {
		$file  = $this->wav( array( 0.0, 0.5, 0.0, 0.5, 0.0, 0.25, 0.0, 0.25 ), 8000, 2, 16, 1, true );
		$peaks = Waveform::decode( (string) Waveform::from_file( $file, 2 )['peaks'] );

		$this->assertSame( 1.0, $peaks[0] );
		$this->assertEqualsWithDelta( 0.5, $peaks[1], 0.01 );
	}

	public function test_what_is_not_a_wav_it_can_read_is_null(): void {
		$this->assertNull( Waveform::from_file( '' ) );
		$this->assertNull( Waveform::from_file( sys_get_temp_dir() . '/no-such-file.wav' ) );

		$mp3           = tempnam( sys_get_temp_dir(), 'wave' );
		$this->files[] = $mp3;
		file_put_contents( $mp3, "ID3\x04\x00\x00\x00\x00\x00\x00" . str_repeat( "\xFF\xFB", 100 ) );

		$this->assertNull( Waveform::from_file( $mp3 ) );

		// ADPCM: a WAV, but its samples need decoding.
		$this->assertNull( Waveform::from_file( $this->wav( array( 0.5, 0.5 ), 8000, 1, 16, 2 ) ) );

		// A header and no samples.
		$this->assertNull( Waveform::from_file( $this->wav( array(), 8000, 1, 16, 1 ) ) );
	}

	/**
	 * A tone that swings to a level and back.
	 *
	 * @param int   $count How many samples.
	 * @param float $level How loud.
	 *
	 * @return float[]
	 */
	private function tone( int $count, float $level ): array {
		$samples = array();

		for ( $i = 0; $i < $count; $i++ ) {
			$samples[] = 0 === $i % 2 ? $level : -$level;
		}

		return $samples;
	}

	/**
	 * Write a WAV.
	 *
	 * @param float[] $samples    The samples, -1 to 1: one a frame, the same on
	 *                            every channel, unless interleaved.
	 * @param int     $rate       Frames a second.
	 * @param int     $channels   Channels.
	 * @param int     $bits       Bits a sample.
	 * @param int     $format     1 PCM, 3 float, 0xFFFE extensible (PCM inside).
	 * @param bool    $interleave The samples are already one a channel.
	 *
	 * @return string The file.
	 */
	private function wav( array $samples, int $rate, int $channels, int $bits, int $format, bool $interleave = false ): string {
		$data = '';

		foreach ( $samples as $sample ) {
			foreach ( $interleave ? array( $sample ) : array_fill( 0, $channels, $sample ) as $value ) {
				if ( 3 === $format ) {
					$data .= pack( 'g', $value );
				} elseif ( 8 === $bits ) {
					$data .= chr( (int) round( 128 + $value * 127 ) );
				} elseif ( 16 === $bits ) {
					$data .= pack( 'v', (int) round( $value * 32767 ) & 0xFFFF );
				} elseif ( 24 === $bits ) {
					$data .= substr( pack( 'V', (int) round( $value * 8388607 ) & 0xFFFFFF ), 0, 3 );
				} else {
					$data .= pack( 'V', (int) round( $value * 2147483647 ) & 0xFFFFFFFF );
				}
			}
		}

		$align = $channels * intdiv( $bits, 8 );
		$fmt   = pack( 'vvVVvv', $format, $channels, $rate, $rate * $align, $align, $bits );

		if ( 0xFFFE === $format ) {
			// cbSize, valid bits, channel mask, then the sub-format GUID: PCM.
			$fmt .= pack( 'vvV', 22, $bits, 0 ) . pack( 'v', 1 ) . str_repeat( "\0", 14 );
		}

		// A chunk before the format, as many tools write, to be stepped over.
		$list = 'LIST' . pack( 'V', 3 ) . "abc\0";
		$body = 'WAVE' . $list . 'fmt ' . pack( 'V', strlen( $fmt ) ) . $fmt . 'data' . pack( 'V', strlen( $data ) ) . $data;
		$file = tempnam( sys_get_temp_dir(), 'wave' );

		file_put_contents( (string) $file, 'RIFF' . pack( 'V', strlen( $body ) ) . $body );

		$this->files[] = (string) $file;

		return (string) $file;
	}
}
