<?php

declare(strict_types=1);

/**
 * URL Converter Class
 *
 * @package ColabMultimedia\PostMigrationLinkCleanup\Services
 * @since   1.0.0
 */

namespace ColabMultimedia\PostMigrationLinkCleanup\Services;

/**
 * URL converter class.
 *
 * Handles conversion of absolute URLs to relative URLs where appropriate.
 *
 * @since 1.0.0
 */
class URL_Converter {

	/**
	 * Current site URL.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private $site_url;

	/**
	 * Current home URL.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private $home_url;

	/**
	 * WordPress upload URL.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private $upload_url;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		$this->site_url = untrailingslashit( site_url() );
		$this->home_url = untrailingslashit( home_url() );

		$upload_info = wp_upload_dir();
		$this->upload_url = untrailingslashit( $upload_info['baseurl'] );
	}

	/**
	 * Convert URL mappings to use relative URLs where appropriate.
	 *
	 * @since 1.0.0
	 * @param array $url_mappings Array of original_url => new_url mappings.
	 * @return array Processed URL mappings.
	 */
	public function process_url_mappings( array $url_mappings ): array {
		$processed_mappings = array();

		foreach ( $url_mappings as $original_url => $new_url ) {
			$processed_new_url = $this->convert_to_relative( $new_url );
			$processed_mappings[ $original_url ] = $processed_new_url;
		}

		return $processed_mappings;
	}

	/**
	 * Convert absolute URL to relative if it belongs to current site.
	 *
	 * @since 1.0.0
	 * @param string $url URL to convert.
	 * @return string Relative URL or original URL if external.
	 */
	public function convert_to_relative( string $url ): string {
		// Skip empty URLs.
		if ( empty( $url ) ) {
			return $url;
		}

		// Skip if already relative.
		if ( $this->is_relative_url( $url ) ) {
			return $url;
		}

		// Skip if not a valid URL.
		if ( ! $this->is_valid_url( $url ) ) {
			return $url;
		}

		// Parse URL.
		$parsed_url = wp_parse_url( $url );
		if ( false === $parsed_url ) {
			return $url;
		}

		// Check if URL belongs to current site.
		if ( ! $this->is_internal_url( $url ) ) {
			return $url;
		}

		// Convert to relative.
		$relative_url = $this->extract_relative_path( $url );

		return $relative_url ?: $url;
	}

	/**
	 * Check if URL is already relative.
	 *
	 * @since 1.0.0
	 * @param string $url URL to check.
	 * @return bool
	 */
	private function is_relative_url( $url ) {
		// Relative URLs start with / or don't have a protocol.
		return 0 === strpos( $url, '/' ) || false === strpos( $url, '://' );
	}

	/**
	 * Check if URL is valid.
	 *
	 * @since 1.0.0
	 * @param string $url URL to validate.
	 * @return bool
	 */
	private function is_valid_url( $url ) {
		return false !== filter_var( $url, FILTER_VALIDATE_URL );
	}

	/**
	 * Check if URL belongs to current WordPress site.
	 *
	 * @since 1.0.0
	 * @param string $url URL to check.
	 * @return bool
	 */
	private function is_internal_url( $url ) {
		$url_host = wp_parse_url( $url, PHP_URL_HOST );
		$site_host = wp_parse_url( $this->site_url, PHP_URL_HOST );
		$home_host = wp_parse_url( $this->home_url, PHP_URL_HOST );

		return $url_host === $site_host || $url_host === $home_host;
	}

	/**
	 * Extract relative path from absolute URL.
	 *
	 * @since 1.0.0
	 * @param string $url Absolute URL.
	 * @return string|false Relative path or false if extraction fails.
	 */
	private function extract_relative_path( $url ) {
		// Try to extract path relative to home URL first.
		if ( 0 === strpos( $url, $this->home_url ) ) {
			$relative_path = substr( $url, strlen( $this->home_url ) );
			return $relative_path ?: '/';
		}

		// Try to extract path relative to site URL.
		if ( 0 === strpos( $url, $this->site_url ) ) {
			$relative_path = substr( $url, strlen( $this->site_url ) );
			return $relative_path ?: '/';
		}

		// Handle upload URLs.
		if ( 0 === strpos( $url, $this->upload_url ) ) {
			$upload_base = wp_parse_url( $this->upload_url, PHP_URL_PATH );
			$url_path = wp_parse_url( $url, PHP_URL_PATH );

			if ( $upload_base && $url_path && 0 === strpos( $url_path, $upload_base ) ) {
				return $url_path;
			}
		}

		// Extract path component for non-matching URLs
		$parsed_url = wp_parse_url( $url );
		$path = $parsed_url['path'] ?? '/';

		// Add query string and fragment if present.
		if ( ! empty( $parsed_url['query'] ) ) {
			$path .= '?' . $parsed_url['query'];
		}

		if ( ! empty( $parsed_url['fragment'] ) ) {
			$path .= '#' . $parsed_url['fragment'];
		}

		return $path;
	}

	/**
	 * Convert relative URL back to absolute for current site.
	 *
	 * @since 1.0.0
	 * @param string $relative_url Relative URL.
	 * @return string Absolute URL.
	 */
	public function relative_to_absolute( $relative_url ) {
		// Skip if already absolute.
		if ( $this->is_valid_url( $relative_url ) ) {
			return $relative_url;
		}

		// Handle root-relative URLs.
		if ( 0 === strpos( $relative_url, '/' ) ) {
			return $this->home_url . $relative_url;
		}

		// Handle relative URLs (no leading slash).
		return $this->home_url . '/' . ltrim( $relative_url, '/' );
	}

	/**
	 * Normalize URL for consistent comparison.
	 *
	 * @since 1.0.0
	 * @param string $url URL to normalize.
	 * @return string Normalized URL.
	 */
	public function normalize_url( $url ) {
		// Convert to lowercase for case-insensitive comparison.
		$url = strtolower( $url );

		// Remove trailing slash unless it's just the root.
		if ( '/' !== $url ) {
			$url = untrailingslashit( $url );
		}

		// Remove default ports.
		$url = preg_replace( '/:(80|443)(?=\/|$)/', '', $url );

		// Decode URL entities.
		$url = html_entity_decode( $url );

		return $url;
	}

	/**
	 * Get similar URL variations for better matching.
	 *
	 * @since 1.0.0
	 * @param string $url Original URL.
	 * @return array Array of URL variations.
	 */
	public function get_url_variations( $url ) {
		$variations = array( $url );

		// Handle URLs without protocols (like www.example.com)
		if ( ! preg_match( '/^https?:\/\//', $url ) ) {
			// Add only HTTPS protocol (most common in database)
			$https_url = 'https://' . $url;
			$variations[] = $https_url;

			// Process original and HTTPS version only (reduced for Ajax stability)
			$protocol_urls = array( $url, $https_url );
		} else {
			// For URLs that already have protocols
			$protocol_urls = array( $url );
		}

		// Apply all variations to each protocol version
		foreach ( $protocol_urls as $base_url ) {
			// Create a list of base URLs to process (with and without file extensions)
			$extension_variants = array( $base_url );

			// Add version without file extension (common in database storage)
			if ( preg_match( '/\.(html?|php|asp|jsp)$/i', $base_url ) ) {
				$without_extension = preg_replace( '/\.(html?|php|asp|jsp)$/i', '', $base_url );
				$extension_variants[] = $without_extension;
			}

			// Process each extension variant (optimized to prevent Ajax timeouts)
			foreach ( $extension_variants as $ext_base_url ) {
				// Add with/without trailing slash
				if ( '/' === substr( $ext_base_url, -1 ) ) {
					$variations[] = rtrim( $ext_base_url, '/' );
				} else {
					$variations[] = $ext_base_url . '/';
				}

				// Add common www/non-www variations (optimized for performance)
				if ( 0 === strpos( $ext_base_url, 'https://www.' ) ) {
					$variations[] = str_replace( 'https://www.', 'https://', $ext_base_url );
					$variations[] = str_replace( 'https://www.', 'www.', $ext_base_url );
				} elseif ( 0 === strpos( $ext_base_url, 'https://' ) && false === strpos( $ext_base_url, '://www.' ) ) {
					$variations[] = str_replace( 'https://', 'https://www.', $ext_base_url );
				} elseif ( 0 === strpos( $ext_base_url, 'www.' ) ) {
					$variations[] = 'https://' . $ext_base_url;
				}
			}
		}

		// Remove duplicates and return (limit to prevent Ajax timeouts)
		$unique_variations = array_unique( $variations );


		return $unique_variations;
	}

	/**
	 * Batch process URL mappings with variations.
	 *
	 * @since 1.0.0
	 * @param array $url_mappings Original URL mappings.
	 * @return array Expanded mappings with variations.
	 */
	public function expand_url_mappings( $url_mappings ) {
		$expanded_mappings = array();

		$mapping_count = 0;
		foreach ( $url_mappings as $original_url => $new_url ) {
			$mapping_count++;


			// Convert new URL to relative.
			$relative_new_url = $this->convert_to_relative( $new_url );

			// Get variations of original URL.
			$variations = $this->get_url_variations( $original_url );



			foreach ( $variations as $variation ) {
				$expanded_mappings[ $variation ] = $relative_new_url;
			}
		}

		return $expanded_mappings;
	}

	/**
	 * Check if URL should be converted to relative.
	 *
	 * @since 1.0.0
	 * @param string $url URL to check.
	 * @return bool
	 */
	public function should_convert_to_relative( $url ) {
		// Don't convert external URLs.
		if ( ! $this->is_internal_url( $url ) ) {
			return false;
		}

		// Don't convert if already relative.
		if ( $this->is_relative_url( $url ) ) {
			return false;
		}

		// Don't convert URLs with complex query parameters that might break.
		$query = wp_parse_url( $url, PHP_URL_QUERY );
		if ( $query && $this->has_complex_query_params( $query ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Check if query string has complex parameters.
	 *
	 * @since 1.0.0
	 * @param string $query Query string.
	 * @return bool
	 */
	private function has_complex_query_params( $query ) {
		// Check for encoded characters that might indicate complex parameters.
		if ( false !== strpos( $query, '%' ) ) {
			return true;
		}

		// Check for multiple parameters with potential for conflicts.
		$param_count = substr_count( $query, '&' ) + 1;
		if ( $param_count > 5 ) {
			return true;
		}

		return false;
	}
}
