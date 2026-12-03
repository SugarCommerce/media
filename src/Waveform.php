<?php
/**
 * An audio file's waveform, as @arraypress/waveform-player draws it.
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
 * The shape of a track drawn without decoding it: the loudest moment in each
 * of a few hundred slices of it, kept beside the file so a page can show a
 * waveform and download no audio until somebody presses play.
 *
 * In the waveform player's own compact form, `wp1:` -- one byte a slice (0
 * silent, 255 the loudest moment in the track), base64url with no padding --
 * which @arraypress/waveform-player, its bar and its playlist read anywhere
 * they take peaks, and @arraypress/waveform-gen's `--compact` writes. Peaks
 * made anywhere in that family are taken as they are (valid()).
 *
 * from_file() reads a WAV's samples -- plain PCM or 32-bit float, nothing
 * decoded -- with the player's own rule: each slice is the loudest sample in
 * it on any channel, and the loudest slice is 1. Anything else (an MP3, an
 * AAC) is null: decoding those is a browser's job, or waveform-gen's, not
 * PHP's.
 *
 * @since 1.0.0
 */
final class Waveform {

	/**
	 * What every compact peaks string starts with.
	 *
	 * @since 1.0.0
	 */
	public const PREFIX = 'wp1:';

	/**
	 * How many slices a track is cut into here.
	 *
	 * Enough for the bar at its widest (1400px of 2px bars with 2px between
	 * is 350) with room for a screen twice as dense; about 700 characters.
	 *
	 * @since 1.0.0
	 */
	public const COUNT = 512;

	/**
	 * The most slices a given string may have: waveform-gen's default is
	 * 1800, and a little over that is taken.
	 *
	 * @since 1.0.0
	 */
	public const MOST = 2048;

	/**
	 * The most sample frames read from one slice of a long WAV.
	 *
	 * A preview is seconds long and is read whole. A long file is read in
	 * evenly spaced runs of this many frames a slice, so the work stays
	 * under about a million frames whatever its length.
	 *
	 * @since 1.0.0
	 */
	private const FRAMES_PER_SLICE = 2048;

	/**
	 * Whether a string is compact peaks the player can draw.
	 *
	 * The prefix, base64url with no padding, a whole number of bytes and no
	 * more than MOST of them.
	 *
	 * @param string $peaks The string.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function valid( string $peaks ): bool {
		if ( ! str_starts_with( $peaks, self::PREFIX ) ) {
			return false;
		}

		$body = substr( $peaks, strlen( self::PREFIX ) );

		if ( '' === $body || strlen( $body ) > (int) ceil( self::MOST * 4 / 3 ) || 1 !== preg_match( '/^[A-Za-z0-9_-]+$/D', $body ) ) {
			return false;
		}

		// A length no run of bytes encodes to: one character over a
		// multiple of four.
		return 1 !== strlen( $body ) % 4;
	}

	/**
	 * Peaks as the compact string.
	 *
	 * @param float[] $peaks Each 0 to 1; anything else is clamped.
	 *
	 * @return string `wp1:` alone for none.
	 * @since 1.0.0
	 */
	public static function encode( array $peaks ): string {
		$bytes = '';

		foreach ( $peaks as $peak ) {
			$peak   = is_numeric( $peak ) ? (float) $peak : 0.0;
			$bytes .= chr( (int) round( max( 0.0, min( 1.0, $peak ) ) * 255 ) );
		}

		return self::PREFIX . rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- The player's format.
	}

	/**
	 * The compact string as peaks.
	 *
	 * @param string $peaks The string.
	 *
	 * @return float[] Each byte over 255; none for a string that is not valid().
	 * @since 1.0.0
	 */
	public static function decode( string $peaks ): array {
		if ( ! self::valid( $peaks ) ) {
			return [];
		}

		$bytes = base64_decode( strtr( substr( $peaks, strlen( self::PREFIX ) ), '-_', '+/' ), false ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- The player's format.

		return array_map( static fn( int $byte ): float => $byte / 255, array_values( (array) unpack( 'C*', (string) $bytes ) ) );
	}

	/**
	 * A WAV's peaks and length, read from its samples.
	 *
	 * Plain PCM (8, 16, 24 or 32 bits) and 32-bit float, in a RIFF file or
	 * its extensible form. Each slice is the loudest sample in it on any
	 * channel, and the loudest slice is 1, as the player and waveform-gen
	 * make them. Anything else -- an MP3, a broken header, a file that is
	 * not there -- is null.
	 *
	 * @param string $path  The file.
	 * @param int    $count How many slices.
	 *
	 * @return array{peaks: string, duration: float}|null
	 * @since 1.0.0
	 */
	public static function from_file( string $path, int $count = self::COUNT ): ?array {
		if ( '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
			return null;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Read in pieces; WP_Filesystem has no seek.
		$handle = fopen( $path, 'rb' );

		if ( false === $handle ) {
			return null;
		}

		try {
			$wave = self::header( $handle );

			return null === $wave ? null : self::read( $handle, $wave, max( 1, min( self::MOST, $count ) ) );
		} finally {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Opened above.
		}
	}

	/**
	 * A WAV's format and where its samples are.
	 *
	 * @param resource $handle The file, at its start.
	 *
	 * @return array{format: int, channels: int, rate: int, bits: int, align: int, start: int, size: int}|null
	 * @since 1.0.0
	 */
	private static function header( $handle ): ?array {
		$riff = (string) fread( $handle, 12 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- See from_file().

		if ( 12 !== strlen( $riff ) || 'RIFF' !== substr( $riff, 0, 4 ) || 'WAVE' !== substr( $riff, 8, 4 ) ) {
			return null;
		}

		$format = null;

		// The chunks in turn, to the samples; a few at most come first.
		for ( $chunks = 0; $chunks < 64; $chunks++ ) {
			$head = (string) fread( $handle, 8 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- See from_file().

			if ( 8 !== strlen( $head ) ) {
				return null;
			}

			$id   = substr( $head, 0, 4 );
			$size = (int) unpack( 'V', substr( $head, 4 ) )[1];

			if ( 'fmt ' === $id ) {
				$body = (string) fread( $handle, $size + ( $size % 2 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- See from_file().

				if ( strlen( $body ) < 16 ) {
					return null;
				}

				$fmt  = unpack( 'vformat/vchannels/Vrate/Vbytes/valign/vbits', $body );
				$kind = (int) $fmt['format'];

				// WAVE_FORMAT_EXTENSIBLE: the real format is the first two
				// bytes of its sub-format GUID.
				if ( 0xFFFE === $kind && strlen( $body ) >= 26 ) {
					$kind = (int) unpack( 'v', substr( $body, 24, 2 ) )[1];
				}

				$format = [
					'format'   => $kind,
					'channels' => (int) $fmt['channels'],
					'rate'     => (int) $fmt['rate'],
					'bits'     => (int) $fmt['bits'],
					'align'    => (int) $fmt['align'],
				];

				continue;
			}

			if ( 'data' === $id ) {
				if ( null === $format ) {
					return null;
				}

				$pcm   = 1 === $format['format'] && in_array( $format['bits'], [ 8, 16, 24, 32 ], true );
				$float = 3 === $format['format'] && 32 === $format['bits'];

				if ( ( ! $pcm && ! $float ) || $format['channels'] < 1 || $format['rate'] < 1 || $format['align'] !== $format['channels'] * intdiv( $format['bits'], 8 ) ) {
					return null;
				}

				return $format + [
					'start' => (int) ftell( $handle ),
					'size'  => $size,
				];
			}

			fseek( $handle, $size + ( $size % 2 ), SEEK_CUR );
		}

		return null;
	}

	/**
	 * Read the slices.
	 *
	 * @param resource                                                                                     $handle The file.
	 * @param array{format: int, channels: int, rate: int, bits: int, align: int, start: int, size: int} $wave   Its format.
	 * @param int                                                                                          $count  How many slices.
	 *
	 * @return array{peaks: string, duration: float}|null
	 * @since 1.0.0
	 */
	private static function read( $handle, array $wave, int $count ): ?array {
		$stat   = fstat( $handle );
		$bytes  = min( $wave['size'], max( 0, (int) ( $stat['size'] ?? 0 ) - $wave['start'] ) );
		$frames = intdiv( $bytes, $wave['align'] );

		if ( $frames < 1 ) {
			return null;
		}

		$count = min( $count, $frames );
		$each  = $frames / $count;
		$peaks = [];

		for ( $slice = 0; $slice < $count; $slice++ ) {
			$first = (int) floor( $slice * $each );
			$last  = (int) floor( ( $slice + 1 ) * $each );
			$read  = max( 1, min( $last - $first, self::FRAMES_PER_SLICE ) );

			// A long slice is read from its middle: the run read is the same
			// length wherever the slice is.
			$from = $first + intdiv( max( 0, $last - $first - $read ), 2 );

			fseek( $handle, $wave['start'] + $from * $wave['align'] );

			$chunk = (string) fread( $handle, $read * $wave['align'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- See from_file().

			$peaks[] = self::loudest( $chunk, $wave['bits'], 3 === $wave['format'] );
		}

		$top = max( $peaks );

		return [
			'peaks'    => self::encode( $top > 0 ? array_map( static fn( float $peak ): float => $peak / $top, $peaks ) : $peaks ),
			'duration' => round( $frames / $wave['rate'], 3 ),
		];
	}

	/**
	 * The loudest sample in a run of them, 0 to 1.
	 *
	 * @param string $chunk The bytes.
	 * @param int    $bits  Bits a sample.
	 * @param bool   $float Whether the samples are 32-bit floats.
	 *
	 * @return float
	 * @since 1.0.0
	 */
	private static function loudest( string $chunk, int $bits, bool $float ): float {
		if ( '' === $chunk ) {
			return 0.0;
		}

		if ( $float ) {
			$values = (array) unpack( 'g*', substr( $chunk, 0, strlen( $chunk ) - strlen( $chunk ) % 4 ) );

			return min( 1.0, max( array_map( static fn( $value ): float => abs( (float) $value ), $values ) ?: [ 0.0 ] ) );
		}

		switch ( $bits ) {
			case 8:
				// Unsigned, silence at 128.
				$values = (array) unpack( 'C*', $chunk );
				$top    = 0;

				foreach ( $values as $value ) {
					$top = max( $top, abs( $value - 128 ) );
				}

				return min( 1.0, $top / 128 );

			case 16:
				$values = (array) unpack( 's*', self::native( substr( $chunk, 0, strlen( $chunk ) - strlen( $chunk ) % 2 ), 2 ) );

				return min( 1.0, max( abs( (int) max( $values ) ), abs( (int) min( $values ) ) ) / 32768 );

			case 32:
				$values = (array) unpack( 'l*', self::native( substr( $chunk, 0, strlen( $chunk ) - strlen( $chunk ) % 4 ), 4 ) );

				return min( 1.0, max( abs( (int) max( $values ) ), abs( (int) min( $values ) ) ) / 2147483648 );
		}

		// 24-bit: three bytes, little-endian, signed. Widened to four by
		// putting each in the top three bytes of a 32-bit word.
		$length = strlen( $chunk ) - strlen( $chunk ) % 3;
		$wide   = '';

		for ( $at = 0; $at < $length; $at += 3 ) {
			$wide .= "\0" . substr( $chunk, $at, 3 );
		}

		$values = (array) unpack( 'l*', self::native( $wide, 4 ) );

		return min( 1.0, max( abs( (int) max( $values ) ), abs( (int) min( $values ) ) ) / 2147483648 );
	}

	/**
	 * Little-endian words in this machine's order, for unpack's signed
	 * codes, which only read the machine's own.
	 *
	 * @param string $bytes Little-endian words.
	 * @param int    $size  Bytes a word.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function native( string $bytes, int $size ): string {
		if ( pack( 'S', 1 ) === "\x01\x00" ) {
			return $bytes;
		}

		return implode( '', array_map( 'strrev', str_split( $bytes, $size ) ) );
	}
}
