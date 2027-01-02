<?php
/**
 * Core Functions.
 *
 * General core functions available on both the front-end and admin.
 *
 * @package SM/Core
 */

defined( 'ABSPATH' ) or die;

/**
 * Retrieve the date on which the sermon was preached.
 *
 * Unlike sm_the_date() this function will always return the date.
 * Modify output with the {@see 'sm_get_the_date'} filter.
 *
 * @param string  $d    Format.
 * @param WP_Post $post The sermon.
 *
 * @return false|string
 */
function sm_get_the_date( $d = '', $post = null ) {
	$the_date = SM_Dates::get( $d, $post );
	if ( ! $the_date ) {
		$post = get_post( $post );

		if ( ! $post ) {
			return false;
		}

		if ( '' == $d ) {
			$the_date = mysql2date( get_option( 'date_format' ), $post->post_date, true );
		} else {
			$the_date = mysql2date( $d, $post->post_date, true );
		}
	}

	/**
	 * Filters the date a sermon was preached.
	 *
	 * @param string      $the_date The formatted date.
	 * @param string      $d        PHP date format. Defaults to 'date_format' option
	 *                              if not specified.
	 * @param int|WP_Post $post     The post object or ID.
	 *
	 * @since 2.6
	 *
	 */
	return apply_filters( 'sm_get_the_date', $the_date, $d, $post );
}

/**
 * Display or Retrieve the date the current sermon was preached (once per date).
 *
 * Made to replace `wpfc_sermon_date()`.
 *
 * HTML output can be filtered with 'sm_the_date'.
 * Date string output can be filtered with 'sm_get_the_date'.
 *
 * @param string      $d      Optional. PHP date format. Defaults to the date_format option if not specified.
 * @param string      $before Optional. Output before the date.
 * @param string      $after  Optional. Output after the date.
 * @param int|WP_Post $post   Required if function is not used within The Loop; otherwise optional.
 *
 * @return void
 * @since 2.12 Added $post parameter
 *
 * @since 2.6
 */
function sm_the_date( $d = '', $before = '', $after = '', $post = null ) {
	$the_date = $before . sm_get_the_date( $d, $post ) . $after;

	/**
	 * Filters the date a post was preached
	 *
	 * @param string      $the_date The formatted date string.
	 * @param string      $d        PHP date format. Defaults to 'date_format' option
	 *                              if not specified.
	 * @param string      $before   HTML output before the date.
	 * @param string      $after    HTML output after the date.
	 * @param int|WP_Post $post     Sermon post object or ID.
	 *
	 * @since 2.6
	 *
	 */
	echo wp_kses_post( apply_filters( 'the_date', $the_date, $d, $before, $after, $post ) );
}

/**
 * Get permalink settings for Mattytap Sermons independent of the user locale.
 *
 * @return array
 * @since 2.12.3 added filter to easily modify slugs.
 *
 * @since 2.7
 */
function sm_get_permalink_structure() {
	if ( did_action( 'admin_init' ) ) {
		sm_switch_to_site_locale();
	}

	$permalinks = wp_parse_args( (array) get_option( 'sm_permalinks', array() ), array(
		'wpfc_preacher'          => trim( sanitize_title( \SermonManager::getOption( 'preacher_label' ) ) ),
		'wpfc_sermon_series'     => '',
		'wpfc_sermon_topics'     => '',
		'wpfc_bible_book'        => '',
		'wpfc_service_type'      => trim( sanitize_title( \SermonManager::getOption( 'service_type_label' ) ) ),
		'wpfc_sermon'            => trim( \SermonManager::getOption( 'archive_slug' ) ),
		'use_verbose_page_rules' => false,
	) );

	// Ensure rewrite slugs are set.
	$permalinks['wpfc_preacher']      = untrailingslashit( empty( $permalinks['wpfc_preacher'] ) ? _x( 'preacher', 'slug', 'mattytap-sermons' ) : $permalinks['wpfc_preacher'] );
	$permalinks['wpfc_sermon_series'] = untrailingslashit( empty( $permalinks['wpfc_sermon_series'] ) ? _x( 'series', 'slug', 'mattytap-sermons' ) : $permalinks['wpfc_sermon_series'] );
	$permalinks['wpfc_sermon_topics'] = untrailingslashit( empty( $permalinks['wpfc_sermon_topics'] ) ? _x( 'topics', 'slug', 'mattytap-sermons' ) : $permalinks['wpfc_sermon_topics'] );
	$permalinks['wpfc_bible_book']    = untrailingslashit( empty( $permalinks['wpfc_bible_book'] ) ? _x( 'book', 'slug', 'mattytap-sermons' ) : $permalinks['wpfc_bible_book'] );
	$permalinks['wpfc_service_type']  = untrailingslashit( empty( $permalinks['wpfc_service_type'] ) ? _x( 'service-type', 'slug', 'mattytap-sermons' ) : $permalinks['wpfc_service_type'] );
	$permalinks['wpfc_sermon']        = untrailingslashit( empty( $permalinks['wpfc_sermon'] ) ? _x( 'sermons', 'slug', 'mattytap-sermons' ) : $permalinks['wpfc_sermon'] );

	if ( \SermonManager::getOption( 'common_base_slug' ) ) {
		foreach ( $permalinks as $name => &$permalink ) {
			if ( 'wpfc_sermon' === $name ) {
				continue;
			}

			$permalink = $permalinks['wpfc_sermon'] . '/' . $permalink;
		}
	}

	if ( did_action( 'admin_init' ) ) {
		sm_restore_locale();
	}

	/**
	 * Allows to easily modify the slugs of sermons and taxonomies.
	 *
	 * @param array $permalinks Existing permalinks structure.
	 *
	 * @since 2.12.3
	 */
	return apply_filters( 'wpfc_sm_permalink_structure', $permalinks );
}

/**
 * Switch Mattytap Sermons to site language.
 *
 * @since 2.7
 */
function sm_switch_to_site_locale() {
	if ( function_exists( 'switch_to_locale' ) ) {
		switch_to_locale( get_locale() );

		// Filter on plugin_locale so load_plugin_textdomain loads the correct locale.
		add_filter( 'plugin_locale', 'get_locale' );

		// Init Mattytap Sermons locale.
		SermonManager::load_translations();
	}
}

/**
 * Switch Mattytap Sermons language to original.
 *
 * @since 2.7
 */
function sm_restore_locale() {
	if ( function_exists( 'restore_previous_locale' ) ) {
		restore_previous_locale();

		// Remove filter.
		remove_filter( 'plugin_locale', 'get_locale' );

		// Init Mattytap Sermons locale.
		SermonManager::load_translations();
	}
}

/**
 * Display a Mattytap Sermons help tip.
 *
 * @param string $tip        Help tip text.
 * @param bool   $allow_html Allow sanitized HTML if true or escape.
 *
 * @return string
 * @since 2.9
 */
function sm_help_tip( $tip, $allow_html = false ) {
	if ( $allow_html ) {
		$tip = sm_sanitize_tooltip( $tip );
	} else {
		$tip = esc_attr( $tip );
	}

	return '<span class="sm-help-tip" data-tip="' . $tip . '"></span>';
}

/**
 * Get an image size in pixels, based on ID.
 *
 * Variable is filtered by sm_get_image_size_{image_size}.
 *
 * @param array|string $image_size The ID.
 *
 * @return array
 * @since 2.9
 */
function sm_get_image_size( $image_size ) {
	if ( is_array( $image_size ) ) {
		$width  = isset( $image_size[0] ) ? $image_size[0] : 300;
		$height = isset( $image_size[1] ) ? $image_size[1] : 200;
		$crop   = isset( $image_size[2] ) ? $image_size[2] : true;

		$size = array(
			'width'  => $width,
			'height' => $height,
			'crop'   => $crop,
		);

		$image_size = $width . '_' . $height;

	} elseif ( in_array( $image_size, array( 'sermon_small', 'sermon_medium', 'sermon_wide' ) ) ) {
		// Reset variables.
		$w = null;
		$h = null;
		$c = null;

		switch ( $image_size ) {
			case 'sermon_small':
				$w = 75;
				$h = 75;
				$c = true;

				break;
			case 'sermon_medium':
				$w = 300;
				$h = 200;
				$c = true;

				break;
			case 'sermon_wide':
				$w = 940;
				$h = 350;
				$c = true;

				break;
		}

		$size           = get_option( $image_size . '_image_size', array() );
		$size['width']  = isset( $size['width'] ) ? $size['width'] : $w;
		$size['height'] = isset( $size['height'] ) ? $size['height'] : $h;
		$size['crop']   = isset( $size['crop'] ) ? $size['crop'] : $c;

	} else {
		$size = array(
			'width'  => 300,
			'height' => 200,
			'crop'   => true,
		);
	}

	return apply_filters( 'sm_get_image_size_' . $image_size, $size );
}

/**
 * Checks the file extension and gets image size based on filetype.
 *
 * @param string $img_loc Image URL.
 *
 * @return array|false Array with first item as width and second as height of false if unable to get data.
 *
 * @since 2.10
 */
function sm_get_image_dimensions( $img_loc ) {
	// Check if url is set.
	if ( trim( $img_loc ) === '' ) {
		return false;
	}

	switch ( pathinfo( strtolower( $img_loc ), PATHINFO_EXTENSION ) ) {
		case 'jpg':
		case 'jpeg':
			return sm_get_jpeg_dimensions( $img_loc );
		case 'png':
			return sm_get_png_dimensions( $img_loc );
	}

	return false;
}

/**
 * Retrieve PNG width and height without downloading/reading entire image.
 * Adapted from http://php.net/manual/en/function.getimagesize.php#88793
 *
 * @param string $img_loc Image URL.
 *
 * @return array|false Array with first item as width and second as height of false if unable to get data
 *
 * @since 2.10
 */
function sm_get_png_dimensions( $img_loc ) {
	// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Reads the first 24 bytes of a PNG to extract dimensions without downloading the full image. WP_Filesystem reads whole files only and offers no byte-bounded raw read; fopen+fread is the only PHP-level option.
	$handle = fopen( $img_loc, 'rb' );

	// Check if url is accessible or fail gracefully.
	if ( false === $handle ) {
		return false;
	}

	if ( ! feof( $handle ) ) {
		$new_block = fread( $handle, 24 );
		if ( "\x89" == $new_block[0] && "\x50" == $new_block[1] && "\x4E" == $new_block[2] && "\x47" == $new_block[3] && "\x0D" == $new_block[4] && "\x0A" == $new_block[5] && "\x1A" == $new_block[6] && "\x0A" == $new_block[7] ) {
			if ( "\x49\x48\x44\x52" === $new_block[12] . $new_block[13] . $new_block[14] . $new_block[15] ) {
				$width = unpack( 'H*', $new_block[16] . $new_block[17] . $new_block[18] . $new_block[19] );
				$width = hexdec( $width[1] );

				$height = unpack( 'H*', $new_block[20] . $new_block[21] . $new_block[22] . $new_block[23] );
				$height = hexdec( $height[1] );

				return array( $width, $height );
			}
		}
	}

	return false;
	// phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fread
}

/**
 * Retrieve JPEG width and height without downloading/reading entire image.
 *
 * @param string $img_loc Image URL.
 *
 * @return array|false
 * @since 2.9
 *
 * @see   http://php.net/manual/en/function.getimagesize.php#88793
 */
function sm_get_jpeg_dimensions( $img_loc ) {
	// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Reads JPEG header bytes to extract dimensions without downloading the full image. WP_Filesystem reads whole files only and offers no byte-bounded raw read; fopen+fread is the only PHP-level option.
	$handle = fopen( $img_loc, 'rb' );

	// Check if url is accessible or fail gracefully.
	if ( false === $handle ) {
		return false;
	}

	$new_block = null;
	if ( ! feof( $handle ) ) {
		$new_block = fread( $handle, 32 );
		$i         = 0;
		if ( "\xFF" == $new_block[ $i ] && "\xD8" == $new_block[ $i + 1 ] && "\xFF" == $new_block[ $i + 2 ] && "\xE0" == $new_block[ $i + 3 ] ) {
			$i += 4;
			if ( "\x4A" == $new_block[ $i + 2 ] && "\x46" == $new_block[ $i + 3 ] && "\x49" == $new_block[ $i + 4 ] && "\x46" == $new_block[ $i + 5 ] && "\x00" == $new_block[ $i + 6 ] ) {
				// Read block size and skip ahead to begin cycling through blocks in search of SOF marker.
				$block_size = unpack( 'H*', $new_block[ $i ] . $new_block[ $i + 1 ] );
				$block_size = hexdec( $block_size[1] );
				while ( ! feof( $handle ) ) {
					$i         += $block_size;
					$new_block .= fread( $handle, $block_size );
					if ( "\xFF" == $new_block[ $i ] ) {
						// New block detected, check for SOF marker.
						$sof_marker = array(
							"\xC0",
							"\xC1",
							"\xC2",
							"\xC3",
							"\xC5",
							"\xC6",
							"\xC7",
							"\xC8",
							"\xC9",
							"\xCA",
							"\xCB",
							"\xCD",
							"\xCE",
							"\xCF",
						);
						if ( in_array( $new_block[ $i + 1 ], $sof_marker ) ) {
							// SOF marker detected. Width and height information is contained in bytes 4-7 after this byte.
							$size_data = $new_block[ $i + 2 ] . $new_block[ $i + 3 ] . $new_block[ $i + 4 ] . $new_block[ $i + 5 ] . $new_block[ $i + 6 ] . $new_block[ $i + 7 ] . $new_block[ $i + 8 ];
							$unpacked  = unpack( 'H*', $size_data );
							$unpacked  = $unpacked[1];
							$height    = hexdec( $unpacked[6] . $unpacked[7] . $unpacked[8] . $unpacked[9] );
							$width     = hexdec( $unpacked[10] . $unpacked[11] . $unpacked[12] . $unpacked[13] );

							return array( $width, $height );
						} else {
							// Skip block marker and read block size.
							$i += 2;

							$block_size = unpack( 'H*', $new_block[ $i ] . $new_block[ $i + 1 ] );
							$block_size = hexdec( $block_size[1] );
						}
					} else {
						return false;
					}
				}
			}
		}
	}

	return false;
	// phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fread
}

/**
 * Import and assign thumbnail to sermon (or any other post/CPT).
 *
 * Accepts remote or local image URL.
 *
 * - If it is a local URL and it's pointing to a path under WP uploads directory, it will check for
 *   database attachment existence - if it exists, it will use it.
 *   If database attachment does not exist - it will create it without moving the image, and will use it.
 * - If it is a local URL and is not under WP uploads directory, it will act like it is a remote URL.
 * - If it is a remote URL, it will save it as such.
 *
 * (remote URLs are not supported by default in WP, but we have a piece of code that makes them usable)
 *
 * @param string $image_url The URL of the image to use (local or remote).
 * @param int    $post_id   Sermon/post to attach the image to; Passing 0 won't assign the image, it will
 *                          just import it and return the ID of the attachment.
 *
 * @return bool|int If $post_id is set to 0 - returns attachment ID; True|false otherwise, depending on success.
 * @since 2.9
 */
function sm_import_and_set_post_thumbnail( $image_url, $post_id = 0 ) {
	global $wpdb;

	if ( empty( $image_url ) || trim( $image_url ) === '' ) {
		return false;
	}

	// Check if local file.
	if ( strpos( $image_url, '/' ) === 0 && strpos( $image_url, '//' ) !== 0 ) {
		if ( ! file_exists( $image_url ) ) {
			return false;
		}
	}

	$attachment_id = attachment_url_to_postid( $image_url );
	$upload        = wp_upload_dir();

	if ( $attachment_id && 0 !== $attachment_id ) {
		// Continue with execution.
	} elseif ( $upload && false !== strpos( $image_url, $upload['baseurl'] ) ) {
		global $doing_sm_upload;

		$doing_sm_upload = true;

		if ( ! function_exists( 'media_handle_sideload' ) ) {
			require_once( ABSPATH . 'wp-admin' . '/includes/image.php' );
			require_once( ABSPATH . 'wp-admin' . '/includes/file.php' );
			require_once( ABSPATH . 'wp-admin' . '/includes/media.php' );
		}

		$url = str_replace( $upload['baseurl'], $upload['basedir'], $image_url );
		preg_match( '/[^\?]+\.(jpg|jpe|jpeg|gif|png)/i', $url, $matches );

		$attachment_id = media_handle_sideload( array(
			'name'     => basename( $matches[0] ),
			'tmp_name' => $url,
		), 0 );

		$doing_sm_upload = false;
	} else {
		$file = wp_check_filetype( $image_url );

		preg_match( '/[^\?]+\.(jpg|jpe|jpeg|gif|png)/i', $image_url, $matches );

		$wpdb->insert( $wpdb->prefix . 'posts', array(
			'post_author'       => get_current_user_id(),
			'post_date'         => current_time( 'mysql' ),
			'post_date_gmt'     => get_gmt_from_date( current_time( 'mysql' ) ),
			'post_title'        => pathinfo( $matches[0], PATHINFO_FILENAME ),
			'post_status'       => 'inherit',
			'comment_status'    => get_default_comment_status( 'attachment' ),
			'ping_status'       => get_default_comment_status( 'attachment', 'pingback' ),
			'post_name'         => sanitize_title( pathinfo( $matches[0], PATHINFO_FILENAME ) ),
			'post_modified'     => current_time( 'mysql' ),
			'post_modified_gmt' => get_gmt_from_date( current_time( 'mysql' ) ),
			'post_parent'       => 0,
			'guid'              => $image_url,
			'menu_order'        => 0,
			'post_type'         => 'attachment',
			'post_mime_type'    => $file['type'],
			'comment_count'     => 0,
		), array(
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%s',
			'%d',
			'%s',
			'%d',
			'%s',
			'%s',
			'%d',
		) );

		$attachment_id = $wpdb->insert_id;

		update_post_meta( $attachment_id, '_wp_attached_file', $image_url );

		$size = sm_get_image_dimensions( $image_url );
		if ( is_array( $size ) ) {
			update_post_meta( $attachment_id, '_wp_attachment_metadata', array(
				'width'  => $size[0],
				'height' => $size[1],
			) );
		}
	}

	if ( 0 === $post_id ) {
		return $attachment_id;

	}

	return set_post_thumbnail( $post_id, $attachment_id );
}

/**
 * Get real image path in upload directory before it's overwritten.
 * And disable image moving.
 *
 * @since 2.9
 */
add_filter( 'pre_move_uploaded_file', function ( $null, $file ) {
	global $upload_dir_file_path, $doing_sm_upload;

	if ( true === $doing_sm_upload ) {
		$uploads              = wp_get_upload_dir();
		$upload_dir_file_path = str_replace( $uploads['basedir'], '', $file['tmp_name'] );

		return false;
	}

	return $null;
}, 10, 2 );

/**
 * Update image upload URL and path to the real image path location,
 * only if executed by sm_import_and_set_post_thumbnail().
 *
 * @since 2.9
 */
add_filter( 'wp_handle_upload', function ( $data ) {
	global $upload_dir_file_path, $doing_sm_upload;

	if ( true === $doing_sm_upload ) {
		$uploads = wp_get_upload_dir();
		$data    = array(
			'file' => $uploads['basedir'] . $upload_dir_file_path,
			'url'  => $uploads['baseurl'] . $upload_dir_file_path,
			'type' => $data['type'],
		);
	}

	return $data;
} );

/**
 * Gets sermon series image URL.
 *
 * @param int          $series_id  ID of the series.
 * @param string|array $image_size The image size to get. Either a valid image size or array with width and height in
 *                                 pixels.
 *
 * @return string|null Image URL; null if image not set or invalid/not set series ID.
 *
 * @since 2.11.0
 */
function get_sermon_series_image_url( $series_id = 0, $image_size = 'thumbnail' ) {
	if ( ! ( is_int( $series_id ) && 0 !== $series_id ) ) {
		return null;
	}

	$attachment_id = (int) get_term_meta( $series_id, 'sm_term_image_id', true );

	return $attachment_id ? wp_get_attachment_image_url( $attachment_id, $image_size ) : null;
}

/**
 * Gets the linked term images for a post, as HTML.
 *
 * Reproduces the markup the removed taxonomy-images library used to return
 * through the `sermon-images-list-the-terms` filter: one linked thumbnail per
 * term that has an image, in term order, with no wrapping list. The image
 * attachment ID lives in the `sm_term_image_id` term meta, the same key the
 * term-image admin UI and the migrator write.
 *
 * @param int          $post_id    ID of the post whose terms are read.
 * @param string       $taxonomy   Taxonomy to read the terms from.
 * @param string|array $image_size The image size to render. Either a valid image size or array with width and height
 *                                 in pixels.
 *
 * @return string HTML for the linked images; empty string if there are none.
 *
 * @since 3.4.4
 */
function sm_get_term_image_links( $post_id, $taxonomy, $image_size = 'thumbnail' ) {
	$terms = get_the_terms( (int) $post_id, $taxonomy );

	if ( empty( $terms ) || is_wp_error( $terms ) ) {
		return '';
	}

	$output = '';

	foreach ( $terms as $term ) {
		$image_id = (int) get_term_meta( $term->term_id, 'sm_term_image_id', true );

		if ( ! $image_id ) {
			continue;
		}

		$image = wp_get_attachment_image( $image_id, $image_size );

		if ( ! $image ) {
			continue;
		}

		$link = get_term_link( $term, $taxonomy );

		$output .= is_wp_error( $link ) ? $image : '<a href="' . esc_url( $link ) . '">' . $image . '</a>';
	}

	return $output;
}

/**
 * Gets dropdown options for a setting in "Debug" tab of Mattytap Sermons Settings.
 *
 * @return array
 *
 * @since 2.11.0
 */
function sm_debug_get_update_functions() {
	$options = array(
		'' => '---',
	);

	foreach ( \SM_Install::$db_updates as $version => $functions ) {
		foreach ( $functions as $function ) {
			if ( get_option( 'wp_sm_updater_' . $function . '_done', 0 ) ) {
				$name = '[AE]';
			} else {
				$name = '[NE]';
			}

			$name .= ' ' . $function . ' ';
			$name .= "($version)";

			$options[ $function ] = $name;
		}
	}

	/**
	 * Allows to modify the update functions list.
	 *
	 * @param array $options The update functions.
	 *
	 * @since 2.15.14
	 */
	return apply_filters( 'sm_get_update_functions', $options );
}

/**
 * Returns sermon/series image URL.
 *
 * @param bool         $fallback             If set to true, it will try to fallback to the secondary option. If series
 *                                           is primary, it will fallback to sermon image, else if sermon image is
 *                                           primary, it will fallback to series image - if they exist, of course.
 * @param string|array $image_size           The image size. Defaults to "post-thumbnail".
 * @param bool         $series_image_primary Set series image as primary.
 * @param WP_Post      $post                 The sermon object, unless it's defined via global $post.
 *
 * @return string Image URL or empty string.
 *
 * @since 2.12.0
 */
function get_sermon_image_url( $fallback = true, $image_size = 'post-thumbnail', $series_image_primary = false, $post = null ) {
	if ( null === $post ) {
		global $post;
	}

	/**
	 * Allows to filter the image size.
	 *
	 * @param string|array $image_size           The image size. Default: "post-thumbnail".
	 * @param bool         $fallback             If set to true, it will try to fallback to the secondary option. If series
	 *                                           is primary, it will fallback to sermon image, else if sermon image is
	 *                                           primary, it will fallback to series image - if they exist, of course.
	 * @param bool         $series_image_primary Set series image as primary.
	 * @param WP_Post      $post                 The sermon object.
	 *
	 * @since 2.13.0
	 */
	$image_size = apply_filters( 'get_sermon_image_url_image_size', $image_size, $fallback, $series_image_primary, $post );

	// Get the sermon image.
	$sermon_image = get_the_post_thumbnail_url( $post, $image_size ) ?: null;
	$series_image = null;

	// Get the series image from the sermon's series term(s); the first series
	// that carries an image wins. Previously this used the
	// `sermon-images-get-the-terms` filter, whose handler was removed with the
	// taxonomy-images library (#28), leaving the series fallback dead (#55). The
	// image attachment ID lives in the `sm_term_image_id` term meta.
	$series_terms = get_the_terms( $post, 'wpfc_sermon_series' );
	if ( $series_terms && ! is_wp_error( $series_terms ) ) {
		foreach ( $series_terms as $series_term ) {
			$series_image = get_sermon_series_image_url( (int) $series_term->term_id, $image_size );

			if ( $series_image ) {
				break;
			}
		}
	}

	// Assign the image, based on function parameters.
	if ( $series_image_primary ) {
		$image = $series_image ?: ( $fallback ? $sermon_image : null );
	} else {
		$image = $sermon_image ?: ( $fallback ? $series_image : null );
	}

	// Use the image, or default image set in options, if nothing found.
	$image = $image ?: \SermonManager::getOption( 'default_image' );

	/**
	 * Allows to filter the image URL.
	 *
	 * @param string       $image                The image URL.
	 * @param bool         $fallback             If set to true, it will try to fallback to the secondary option. If series
	 *                                           is primary, it will fallback to sermon image, else if sermon image is
	 *                                           primary, it will fallback to series image - if they exist, of course.
	 * @param bool         $series_image_primary Set series image as primary.
	 * @param WP_Post      $post                 The sermon object.
	 * @param string|array $image_size           The image size. Default: "post-thumbnail".
	 *
	 * @since 2.13.0
	 * @since 2.15.2 - Added missing $image_size argument, and re-labelled $image to correct description.
	 */
	return apply_filters( 'get_sermon_image_url', $image, $fallback, $series_image_primary, $post, $image_size );
}

/**
 * Converts different video URL time formats to seconds. Examples:
 * "?t=2m12s" => 132
 * "?t=1h2s" => 3602
 * "#t=1m" => 60
 * "#t=25s" => 25
 * "?t=56" => 56
 * "?t=10:45" => 645
 * "?t=01:00:01" => 3601
 *
 * @param string $url The URL to the video file.
 *
 * @return false|int|null Seconds if successful, null if it couldn't decode the format, and false if the parameter is
 *                        not set.
 *
 * @since 2.12.3
 */
function wpfc_get_media_url_seconds( $url ) {
	$seconds = 0;

	if ( strpos( $url, '?t=' ) === false && strpos( $url, '#t=' ) === false && strpos( $url, '&t=' ) === false ) {
		return false;
	}

	// Try out hms format first (example: 1h2m3s).
	preg_match( '/t=(\d+h)?(\d+m)?(\d+s)+?/', $url, $hms );
	if ( ! empty( $hms ) ) {
		for ( $i = 1; $i <= 3; $i ++ ) {
			if ( '' === $hms[ $i ] ) {
				continue;
			}

			switch ( $i ) {
				case 1:
					$multiplication = HOUR_IN_SECONDS;
					break;
				case 2:
					$multiplication = MINUTE_IN_SECONDS;
					break;
				default:
					$multiplication = 1;
			}

			$seconds += intval( substr( $hms[ $i ], 0, - 1 ) ) * $multiplication;
		}

		return $seconds;
	}

	// Try out colon format (example: 25:12).
	preg_match( '/t=(\d+:)?(\d+:)?(\d+)+?/', $url, $colons );
	if ( ! empty( $colons ) ) {
		// Fix hours and minutes if needed.
		if ( empty( $colons[2] ) && ! empty( $colons[1] ) ) {
			$colons[2] = $colons[1];
			$colons[1] = '';
		}

		for ( $i = 1; $i <= 3; $i ++ ) {
			if ( '' === $colons[ $i ] ) {
				continue;
			}

			switch ( $i ) {
				case 1:
					$multiplication = HOUR_IN_SECONDS;
					$colons[ $i ]   = substr( $colons[ $i ], 0, - 1 );
					break;
				case 2:
					$multiplication = MINUTE_IN_SECONDS;
					$colons[ $i ]   = substr( $colons[ $i ], 0, - 1 );
					break;
				default:
					$multiplication = 1;
			}

			$seconds += intval( $colons[ $i ] ) * $multiplication;
		}

		return $seconds;
	}

	// Try out seconds (example: 12 (or 12s)).
	preg_match( '/t=(\d+)/', $url, $seconds );
	if ( ! empty( $seconds ) && ! empty( $seconds[1] ) ) {
		return intval( $seconds[1] );
	}

	return null;
}

/**
 * Finds the sermon adjacent to a given one, ordered by the preached date (the
 * `sermon_date` meta) rather than the publish date.
 *
 * WordPress core's get_previous_post() / get_next_post() order strictly by
 * post_date, i.e. when the sermon was published, not when it was preached. This
 * resolves the neighbour by the numeric sermon_date meta instead, so the
 * single-sermon next/previous links follow the preaching order, which is what
 * sm_get_previous_sermon() / sm_get_next_sermon() always claimed to do. See #7.
 *
 * Sermons sharing the reference sermon's exact sermon_date are skipped (strict
 * comparison); a sermon with no sermon_date has no adjacency and returns null.
 *
 * @param bool    $previous Whether to get the previous (older) sermon. False for the next (newer) one.
 * @param WP_Post $post     The reference sermon.
 *
 * @return WP_Post|null The adjacent sermon if found, null otherwise.
 *
 * @since 3.1.5
 */
function sm_get_adjacent_sermon( $previous, $post ) {
	if ( ! $post instanceof WP_Post ) {
		return null;
	}

	$current_date = get_post_meta( $post->ID, 'sermon_date', true );

	if ( '' === $current_date ) {
		return null;
	}

	$query = new WP_Query(
		array(
			'post_type'           => 'wpfc_sermon',
			'post_status'         => 'publish',
			'posts_per_page'      => 1,
			'post__not_in'        => array( $post->ID ),
			'meta_query'          => array(
				'sermon_date_clause' => array(
					'key'     => 'sermon_date',
					'value'   => $current_date,
					'compare' => $previous ? '<' : '>',
					'type'    => 'NUMERIC',
				),
			),
			'orderby'             => array( 'sermon_date_clause' => $previous ? 'DESC' : 'ASC' ),
			'no_found_rows'       => true,
			'ignore_sticky_posts' => true,
		)
	);

	return $query->have_posts() ? $query->posts[0] : null;
}

/**
 * Gets previous latest sermon. I.e. orders sermons by meta and finds the previous one.
 *
 * @param WP_Post $post The current sermon, will use global if not defined.
 *
 * @return WP_Post|null The sermon if found, null otherwise.
 * @since 2.12.5
 *
 */
function sm_get_previous_sermon( $post = null ) {
	if ( null === $post ) {
		global $post;
	}

	if ( ! $post instanceof WP_Post || 'wpfc_sermon' !== $post->post_type ) {
		_doing_it_wrong( __FUNCTION__, '$post must be an instance of WP_Post.', '2.12.5' );
	}

	$the_post = sm_get_adjacent_sermon( true, $post );

	/**
	 * Allows to filter the return value.
	 *
	 * @param $the_post WP_Post|null The post if found.
	 */
	return apply_filters( 'sm_get_previous_sermon', empty( $the_post ) ? null : $the_post );
}

/**
 * Gets next latest sermon. I.e. orders sermons by meta and finds the next one.
 *
 * @param WP_Post $post The current sermon, will use global if not defined.
 *
 * @return WP_Post|null The sermon if found, null otherwise.
 * @since 2.12.5
 *
 */
function sm_get_next_sermon( $post = null ) {
	if ( null === $post ) {
		global $post;
	}

	if ( ! $post instanceof WP_Post || 'wpfc_sermon' !== $post->post_type ) {
		_doing_it_wrong( __FUNCTION__, '$post must be an instance of WP_Post.', '2.12.5' );
	}

	$the_post = sm_get_adjacent_sermon( false, $post );

	/**
	 * Allows to filter the return value.
	 *
	 * @param $the_post WP_Post|null The post if found.
	 */
	return apply_filters( 'sm_get_next_sermon', empty( $the_post ) ? null : $the_post );
}

/**
 * Verifies a save_post-style request is from a legitimate WordPress save flow.
 *
 * REST writes are pre-authenticated by core and short-circuit through. Admin
 * form POSTs require a valid post-edit nonce plus edit_post capability.
 * Autosaves and revisions are filtered out.
 *
 * @param int $post_ID The post being saved.
 *
 * @return bool true if the save should proceed.
 */
function sm_is_legitimate_save( $post_ID ) {
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return true;
	}

	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return false;
	}

	if ( wp_is_post_autosave( $post_ID ) || wp_is_post_revision( $post_ID ) ) {
		return false;
	}

	if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce(
		sanitize_key( wp_unslash( $_POST['_wpnonce'] ) ),
		'update-post_' . $post_ID
	) ) {
		return false;
	}

	if ( ! current_user_can( 'edit_post', $post_ID ) ) {
		return false;
	}

	return true;
}

/**
 * Gets the duration and file size WordPress holds for an audio file in the Media Library.
 *
 * @param int $attachment_id The audio file's attachment ID.
 *
 * @return array{duration: string, size: int} Duration as hh:mm:ss and size in bytes, each
 *               empty when WordPress doesn't know it.
 *
 * @since 3.8.10
 */
function sm_get_audio_attachment_details( $attachment_id ) {
	$metadata = wp_get_attachment_metadata( $attachment_id );

	return array(
		'duration' => empty( $metadata['length'] ) ? '' : gmdate( 'H:i:s', (int) $metadata['length'] ),
		'size'     => empty( $metadata['filesize'] ) ? 0 : (int) $metadata['filesize'],
	);
}

/**
 * Validates a URL is safe to fetch server-side. Blocks SSRF.
 *
 * Rejects non-http(s) schemes, malformed URLs, known cloud-metadata
 * hostnames, and any host that resolves to a private / link-local /
 * loopback / multicast / reserved IP range (IPv4 and IPv6). DNS lookup
 * is performed synchronously, so call only on attacker-influenced URLs
 * not on every request.
 *
 * @param string $url The URL to validate.
 *
 * @return true|WP_Error true if safe to fetch, WP_Error with detail otherwise.
 */
function sm_validate_public_url( $url ) {
	if ( ! is_string( $url ) || '' === trim( $url ) ) {
		return new WP_Error( 'sm_invalid_url', __( 'URL is empty or not a string.', 'mattytap-sermons' ) );
	}

	$parts = wp_parse_url( $url );
	if ( ! $parts || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
		return new WP_Error( 'sm_invalid_url', __( 'URL is malformed.', 'mattytap-sermons' ) );
	}

	if ( ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) {
		return new WP_Error( 'sm_invalid_scheme', __( 'Only http and https URLs are allowed.', 'mattytap-sermons' ) );
	}

	$host = strtolower( $parts['host'] );

	$blocked_hosts = array(
		'metadata.google.internal',
		'metadata.azure.com',
		'metadata.aws.amazon.com',
	);
	if ( in_array( $host, $blocked_hosts, true ) ) {
		return new WP_Error( 'sm_blocked_host', __( 'Cloud metadata hostnames are blocked.', 'mattytap-sermons' ) );
	}

	$ips = array();
	if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
		$ips[] = $host;
	} else {
		$records = @dns_get_record( $host, DNS_A | DNS_AAAA );
		if ( ! $records ) {
			return new WP_Error( 'sm_dns_failed', __( 'Could not resolve host.', 'mattytap-sermons' ) );
		}
		foreach ( $records as $record ) {
			if ( ! empty( $record['ip'] ) ) {
				$ips[] = $record['ip'];
			}
			if ( ! empty( $record['ipv6'] ) ) {
				$ips[] = $record['ipv6'];
			}
		}
	}

	foreach ( $ips as $ip ) {
		if ( ! filter_var(
			$ip,
			FILTER_VALIDATE_IP,
			FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
		) ) {
			return new WP_Error( 'sm_blocked_ip', __( 'Address resolves to a private or reserved IP range.', 'mattytap-sermons' ) );
		}
	}

	return true;
}

/**
 * Saves service type.
 *
 * Will be obsolete when we add new meta boxes code.
 *
 * @param int $post_ID The sermon ID.
 */
function sm_set_service_type( $post_ID ) {
	if ( ! sm_is_legitimate_save( $post_ID ) ) {
		return;
	}

	if ( 'wpfc_sermon' !== get_post_type( $post_ID ) ) {
		return;
	}

	if ( isset( $_POST['wpfc_service_type'] ) ) {
		$service_type_id = absint( wp_unslash( $_POST['wpfc_service_type'] ) );
		$term            = get_term_by( 'id', $service_type_id, 'wpfc_service_type' );

		if ( $term ) {
			$service_type = $term->slug;
		}

		wp_set_object_terms( $post_ID, empty( $service_type ) ? null : $service_type, 'wpfc_service_type' );

		return;
	}

	if ( isset( $_POST['tax_input']['wpfc_service_type'] ) && $_POST['tax_input']['wpfc_service_type'] ) {
		$field = sanitize_text_field( wp_unslash( $_POST['tax_input']['wpfc_service_type'] ) );
		$terms = array_map( 'trim', explode( ',', $field ) );

		if ( $terms ) {
			$term = get_term_by( 'name', $terms[0], 'wpfc_service_type' );

			if ( $term ) {
				update_post_meta( $post_ID, 'wpfc_service_type', $term->term_id );
			}
		}
	}
}

add_action( 'save_post_wpfc_sermon', 'sm_set_service_type' );

/**
 * Returns registered Mattytap Sermons taxonomies.
 *
 * @return array Array of taxonomy names.
 *
 * @since 2.13.5
 */
function sm_get_taxonomies() {
	return get_object_taxonomies( 'wpfc_sermon' );
}

/**
 * Gets the taxonomy field.
 *
 * @param string|int|WP_Taxonomy $taxonomy   The taxonomy.
 * @param string                 $field_name The field to get.
 *
 * @return mixed The field value or null.
 *
 * @since 2.15.16
 */
function sm_get_taxonomy_field( $taxonomy, $field_name ) {
	$taxonomy = get_taxonomy( $taxonomy );

	if ( ! $taxonomy instanceof WP_Taxonomy ) {
		return null;
	}

	if ( isset( $taxonomy->$field_name ) ) {
		return $taxonomy->$field_name;
	}

	if ( isset( $taxonomy->labels->$field_name ) ) {
		return $taxonomy->labels->$field_name;
	}


	return null;
}

/**
 * Build a meta_query clause matching sermons preached within a given month or year.
 *
 * The preached date lives in the numeric `sermon_date` post meta (a Unix
 * timestamp). This is the single, canonical way to query it, used by the
 * front-end archive, the [sermons] shortcode, and the admin list table.
 *
 * Three things the original inline range queries got wrong are fixed here:
 * the upper bound is the last *second* of the period (the originals stopped at
 * midnight on the last day, silently dropping it); the comparison is NUMERIC
 * (the originals compared timestamps as strings); and the bounds are computed
 * with gmmktime rather than cal_days_in_month, which needs the PHP calendar
 * extension. Bounds are taken at UTC so the month list and the filter results
 * are always computed on the same basis and cannot disagree.
 *
 * @param int $year  Four-digit year.
 * @param int $month Month 1-12, or 0 for the whole year.
 *
 * @return array A single meta_query clause, or an empty array on bad input.
 *
 * @since 3.2.0
 */
function sm_sermon_month_meta_query( $year, $month = 0 ) {
	$year  = intval( $year );
	$month = intval( $month );

	if ( $year < 1 ) {
		return array();
	}

	if ( $month >= 1 && $month <= 12 ) {
		$lower = gmmktime( 0, 0, 0, $month, 1, $year );
		// gmmktime normalises month 13 to January of the following year.
		$upper = gmmktime( 0, 0, 0, $month + 1, 1, $year ) - 1;
	} else {
		$lower = gmmktime( 0, 0, 0, 1, 1, $year );
		$upper = gmmktime( 0, 0, 0, 1, 1, $year + 1 ) - 1;
	}

	return array(
		'key'     => 'sermon_date',
		'value'   => array( $lower, $upper ),
		'compare' => 'BETWEEN',
		'type'    => 'NUMERIC',
	);
}

/**
 * Return the distinct months that have at least one published sermon.
 *
 * Read from the `sermon_date` meta so the list reflects the preached date, not
 * the published date, and never offers an empty month. Cached in a transient
 * that is cleared whenever a sermon is saved, trashed, or deleted.
 *
 * @return array List of 'Y-m' strings, newest first.
 *
 * @since 3.2.0
 */
function sm_get_sermon_months() {
	$cached = get_transient( 'sm_sermon_months' );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One cached read of distinct preached months; no core API does this.
	$timestamps = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT pm.meta_value
			FROM {$wpdb->postmeta} pm
			INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			WHERE pm.meta_key = %s
			AND p.post_type = %s
			AND p.post_status = %s",
			'sermon_date',
			'wpfc_sermon',
			'publish'
		)
	);

	$months = array();
	foreach ( $timestamps as $timestamp ) {
		$timestamp = intval( $timestamp );
		if ( $timestamp <= 0 ) {
			continue;
		}
		$months[ gmdate( 'Y-m', $timestamp ) ] = true;
	}

	$months = array_keys( $months );
	rsort( $months ); // 'Y-m' strings sort chronologically; newest first.

	set_transient( 'sm_sermon_months', $months, DAY_IN_SECONDS );

	return $months;
}

/**
 * Clear the cached sermon-months list.
 *
 * @since 3.2.0
 */
function sm_flush_sermon_months_cache() {
	delete_transient( 'sm_sermon_months' );
}

add_action( 'save_post_wpfc_sermon', 'sm_flush_sermon_months_cache' );
add_action( 'deleted_post', 'sm_flush_sermon_months_cache' );
add_action( 'trashed_post', 'sm_flush_sermon_months_cache' );
add_action( 'untrashed_post', 'sm_flush_sermon_months_cache' );

/**
 * Human-readable, localised label for a 'Y-m' month key. e.g. "March 2023".
 *
 * @param string $ym A 'Y-m' string.
 *
 * @return string The localised "F Y" label, or '' on bad input.
 *
 * @since 3.2.0
 */
function sm_get_sermon_month_label( $ym ) {
	list( $year, $month ) = array_pad( explode( '-', (string) $ym ), 2, 0 );
	$year  = intval( $year );
	$month = intval( $month );

	if ( $year < 1 || $month < 1 || $month > 12 ) {
		return '';
	}

	// The 15th avoids any month-boundary drift when the label is localised.
	return date_i18n( 'F Y', gmmktime( 0, 0, 0, $month, 15, $year ) );
}

/**
 * Read and validate the preached-month filter from the request.
 *
 * Looks for `wpfc_sermon_month=YYYY-MM` on the query string. This is a public,
 * read-only browse filter, so it carries no nonce, exactly like the taxonomy
 * filters alongside it.
 *
 * @return array|false array( 'year', 'month', 'ym' ) or false when absent/invalid.
 *
 * @since 3.2.0
 */
function sm_get_filter_month() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public read-only browse filter, same as the taxonomy filters.
	if ( empty( $_GET['wpfc_sermon_month'] ) ) {
		return false;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public read-only browse filter.
	$raw = sanitize_text_field( wp_unslash( $_GET['wpfc_sermon_month'] ) );

	if ( ! preg_match( '/^(\d{4})-(\d{2})$/', $raw, $matches ) ) {
		return false;
	}

	$year  = intval( $matches[1] );
	$month = intval( $matches[2] );

	if ( $month < 1 || $month > 12 ) {
		return false;
	}

	return array(
		'year'  => $year,
		'month' => $month,
		'ym'    => sprintf( '%04d-%02d', $year, $month ),
	);
}

/**
 * Gets the raw source text for a sermon's description.
 *
 * The plugin stores the description in the `sermon_description` meta field, but
 * Sermon Manager 2.30.0 moved the sermon body to the post's own `post_content`
 * and left `sermon_description` unwritten. A site arriving from that baseline
 * therefore has its text in the post body, where nothing in this plugin looked
 * for it. Falling back to the post body restores those sermons without touching
 * any data, and changes nothing for a site whose description field is populated.
 *
 * The post body is not always authored text. Where "Automatic Excerpt Creation"
 * is enabled this plugin writes a generated plaintext excerpt there itself, and
 * rendering that as a description repeats the sermon's own metadata back at the
 * reader. Anything this plugin can show it generated is therefore rejected.
 *
 * Callers that render the result should pass it through `sm_do_sermon_blocks()`
 * first, because a 2.30.0 post body may hold block markup.
 *
 * @param int $post_id ID of the sermon. Defaults to the current post.
 *
 * @return string The description source; empty string if there is none.
 *
 * @since 3.4.6
 */
function sm_get_sermon_description_raw( $post_id = 0 ) {
	$post_id = $post_id ? $post_id : get_the_ID();

	if ( ! $post_id ) {
		return '';
	}

	$description = (string) get_post_meta( $post_id, 'sermon_description', true );

	if ( '' !== trim( $description ) ) {
		return $description;
	}

	$sermon = get_post( $post_id );

	if ( ! $sermon instanceof WP_Post ) {
		return '';
	}

	$content = (string) $sermon->post_content;

	if ( sm_is_generated_sermon_excerpt( $content, $sermon ) ) {
		return '';
	}

	return $content;
}

/**
 * Reduces sermon text to what matters when comparing two saved copies of it.
 *
 * Ignores differences in paragraph and line break tags, paragraph block
 * comments, spacing, backslashes and the saved form of ampersands and
 * non-breaking spaces. Every other block comment is kept, because a reusable
 * or dynamic block has no other markup. So is a paragraph's comment when it
 * holds metadata, which can replace the text on the page.
 *
 * For comparing only. Never save or print the result.
 *
 * @param string $text The text.
 *
 * @return string The text to compare.
 *
 * @since 3.8.4
 */
function sm_normalize_sermon_text( $text ) {
	$text = preg_replace( '/<!--\s*\/?wp:paragraph(?:\s(?:(?!metadata|-->).)*)?-->/s', ' ', (string) $text );
	$text = preg_replace( '/<\/?(?:p|br)(?:\s[^>]*)?\/?>/i', ' ', (string) $text );
	$text = str_replace( array( '&nbsp;', '&#160;', "\xC2\xA0" ), ' ', stripslashes( (string) $text ) );
	$text = str_replace( array( '&amp;', '&#038;' ), '&', $text );

	return trim( (string) preg_replace( '/\s+/', ' ', $text ) );
}

/**
 * Whether a sermon's post body is a copy of its description.
 *
 * Sermon Manager 2.30.0's "Sync Now" button copies the description into the
 * body, so printing both shows the same text twice. Any markup beyond plain
 * paragraphs counts, so a body with its own image, video or block is never a
 * copy. See sm_normalize_sermon_text().
 *
 * @param int $post_id The sermon. Defaults to the current post.
 *
 * @return bool True if they match and are not empty.
 *
 * @since 3.8.4
 */
function sm_sermon_body_repeats_description( $post_id = 0 ) {
	$sermon = get_post( $post_id ? $post_id : get_the_ID() );

	if ( ! $sermon instanceof WP_Post ) {
		return false;
	}

	$texts = array( (string) get_post_meta( $sermon->ID, 'sermon_description', true ), (string) $sermon->post_content );

	$texts = array_map( 'sm_normalize_sermon_text', $texts );

	return '' !== $texts[0] && $texts[0] === $texts[1];
}

/**
 * Renders block markup in a sermon description that came from the post body.
 *
 * Sermon Manager 2.30.0 enabled the block editor for sermons, so a description
 * falling back to `post_content` can carry block delimiters. Plain paragraphs
 * survive without this, but embeds and other dynamic blocks do not. Content
 * that holds no blocks is returned untouched, so the `sermon_description` path
 * is unaffected.
 *
 * @param string $content The description source.
 *
 * @return string The content with any blocks rendered.
 *
 * @since 3.4.6
 */
function sm_do_sermon_blocks( $content ) {
	return has_blocks( $content ) ? do_blocks( $content ) : $content;
}

/**
 * Builds the plaintext excerpt this plugin stores in a sermon's `post_content`.
 *
 * The excerpt exists so core search can match a sermon on its passage, preacher
 * or series, and is written on save by
 * `SermonManager::render_sermon_into_content()` when "Automatic Excerpt
 * Creation" is enabled. It is derived data, not authored content.
 *
 * This builds the string only. The write path applies its own filters and
 * escaping afterwards, so a site filtering `sm_sermon_post_content` will hold a
 * stored excerpt this does not reproduce exactly. That case is covered by the
 * record `sm_record_sermon_summary()` keeps of what was actually saved.
 *
 * @param int|WP_Post $post The sermon.
 *
 * @return string The excerpt; empty string if the sermon cannot be resolved.
 *
 * @since 3.4.7
 */
function sm_build_sermon_excerpt( $post ) {
	$post = get_post( $post );

	if ( ! $post instanceof WP_Post ) {
		return '';
	}

	$content       = '';
	$bible_passage = get_post_meta( $post->ID, 'bible_passage', true );
	$has_preachers = has_term( '', 'wpfc_preacher', $post );
	$has_series    = has_term( '', 'wpfc_sermon_series', $post );

	if ( $bible_passage ) {
		$content .= __( 'Bible Text:', 'mattytap-sermons' ) . ' ' . $bible_passage;
	}

	if ( $has_preachers ) {
		if ( $bible_passage ) {
			$content .= ' | ';
		}

		$content .= sm_get_taxonomy_field( 'wpfc_preacher', 'singular_name' ) . ': ';
		$content .= wp_strip_all_tags( get_the_term_list( $post->ID, 'wpfc_preacher', '', ', ', '' ) );
	}

	if ( $has_series ) {
		if ( $has_preachers ) {
			$content .= ' | ';
		}
		$content .= wp_strip_all_tags( get_the_term_list( $post->ID, 'wpfc_sermon_series', __( 'Series:', 'mattytap-sermons' ) . ' ', ', ', '' ) );
	}

	$description = wp_strip_all_tags( trim( (string) get_post_meta( $post->ID, 'sermon_description', true ) ) );

	if ( '' !== $description ) {
		$content .= ' | ' . $description;
	}

	return $content;
}

/**
 * Fingerprint of a saved summary, for recognising it later.
 *
 * @param string $content The post body.
 *
 * @return string The fingerprint; empty string if the body is blank.
 *
 * @since 3.8.4
 */
function sm_get_sermon_summary_hash( $content ) {
	$content = sm_normalize_sermon_text( $content );

	return '' === $content ? '' : md5( $content );
}

/**
 * Records that this plugin wrote a sermon's post body.
 *
 * Keeps the last ten fingerprints, so a summary brought back by restoring a
 * revision is still recognised. The sermon's details can then change without
 * the old summary being taken for the author's text. Only pass a body this
 * plugin wrote: a recorded body is hidden, and may be overwritten.
 *
 * @param int    $post_id The sermon.
 * @param string $content The post body, as saved.
 *
 * @since 3.8.4
 */
function sm_record_sermon_summary( $post_id, $content ) {
	$hash   = sm_get_sermon_summary_hash( $content );
	$stored = get_post_meta( $post_id, '_sm_summary_hashes', true );
	$stored = is_array( $stored ) ? $stored : array();

	if ( '' === $hash || end( $stored ) === $hash ) {
		return;
	}

	$stored   = array_values( array_diff( $stored, array( $hash ) ) );
	$stored[] = $hash;

	update_post_meta( $post_id, '_sm_summary_hashes', array_slice( $stored, -10 ) );
}

/**
 * Whether a body holds nothing but the sermon's labelled details.
 *
 * Each ` | ` part must start with a label the excerpt is built from. Details
 * are a single line, so a body with line breaks was written by somebody.
 *
 * @param string $content The text to check.
 *
 * @return bool True if every part is labelled.
 *
 * @since 3.8.4
 */
function sm_is_sermon_summary_label_text( $content ) {
	if ( preg_match( '/[\r\n]/', $content ) ) {
		return false;
	}

	$labels   = array( __( 'Bible Text:', 'mattytap-sermons' ), __( 'Series:', 'mattytap-sermons' ) );
	$preacher = trim( (string) sm_get_taxonomy_field( 'wpfc_preacher', 'singular_name' ) );

	if ( '' !== $preacher ) {
		$labels[] = $preacher . ':';
	}

	foreach ( explode( ' | ', $content ) as $segment ) {
		$segment = trim( $segment );
		$matched = false;

		foreach ( $labels as $label ) {
			if ( '' !== $label && 0 === stripos( $segment, $label . ' ' ) ) {
				$matched = true;
				break;
			}
		}

		if ( ! $matched ) {
			return false;
		}
	}

	return true;
}

/**
 * Whether a body can be shown to be a summary from the sermon's current details.
 *
 * Either it is the summary those details give, or it is labelled details
 * followed by exactly the current description. The second covers a passage or
 * term that has changed since. A detail that still holds its current value
 * with more after it has been added to by somebody, so that is not a match.
 *
 * @param string  $content The post body.
 * @param WP_Post $sermon  The sermon.
 *
 * @return bool True if it matches.
 *
 * @since 3.8.4
 */
function sm_sermon_summary_matches_details( $content, $sermon ) {
	$body = sm_normalize_sermon_text( $content );

	if ( '' === $body ) {
		return false;
	}

	if ( sm_normalize_sermon_text( sm_build_sermon_excerpt( $sermon ) ) === $body ) {
		return true;
	}

	// Beyond an exact match, any markup means the body was authored.
	$content = str_replace( "\r\n", "\n", trim( $content ) );

	if ( has_blocks( $content ) || wp_strip_all_tags( $content ) !== $content ) {
		return false;
	}

	$description = wp_strip_all_tags( trim( (string) get_post_meta( $sermon->ID, 'sermon_description', true ) ) );
	$description = str_replace( "\r\n", "\n", $description );

	if ( '' === $description ) {
		return false;
	}

	// The leading space covers a sermon that had a description and no details.
	$content = ' ' . $content;
	$ending  = ' | ' . $description;

	if ( substr( $content, -strlen( $ending ) ) !== $ending ) {
		return false;
	}

	$details = trim( substr( $content, 0, -strlen( $ending ) ) );

	if ( '' === $details ) {
		return true;
	}

	if ( ! sm_is_sermon_summary_label_text( $details ) ) {
		return false;
	}

	$current = sm_normalize_sermon_text( str_replace( "\r\n", "\n", sm_build_sermon_excerpt( $sermon ) ) );
	$current = substr( $current, 0, -strlen( sm_normalize_sermon_text( $description ) ) );
	$current = array_filter( array_map( 'trim', explode( ' | ', $current ) ) );

	foreach ( explode( ' | ', sm_normalize_sermon_text( $details ) ) as $segment ) {
		foreach ( $current as $detail ) {
			$detail = rtrim( $detail, ' |' );

			if ( '' !== $detail && $segment !== $detail && 0 === strpos( $segment, $detail ) ) {
				return false;
			}
		}
	}

	return true;
}

/**
 * Whether a sermon's post body can be shown to be this plugin's own summary.
 *
 * Use this before overwriting a body, or hiding one beside a description.
 * sm_is_generated_sermon_excerpt() also accepts text that only looks like a
 * summary, which could be somebody's own.
 *
 * @param string      $content The post body.
 * @param int|WP_Post $post    The sermon it belongs to.
 *
 * @return bool True if it was recorded when saved, or matches the sermon's details.
 *
 * @since 3.8.4
 */
function sm_is_proven_sermon_summary( $content, $post ) {
	$content = trim( (string) $content );

	// The placeholder the Sermon Browser and Series Engine importers insert, waiting for an excerpt.
	if ( '%todo_render%' === $content ) {
		return true;
	}

	$sermon = get_post( $post );
	$hash   = sm_get_sermon_summary_hash( $content );

	if ( '' === $hash || ! $sermon instanceof WP_Post ) {
		return false;
	}

	$hashes = get_post_meta( $sermon->ID, '_sm_summary_hashes', true );

	if ( is_array( $hashes ) && in_array( $hash, $hashes, true ) ) {
		return true;
	}

	return sm_sermon_summary_matches_details( $content, $sermon );
}

/**
 * Records a sermon's summary before a save can change its details.
 *
 * A summary saved before 3.8.4 has no record, and can only be recognised while
 * the sermon's details still match it. Here they are still the old ones.
 *
 * @param int $post_id The post about to be updated.
 *
 * @since 3.8.4
 */
function sm_record_sermon_summary_before_update( $post_id ) {
	$sermon = get_post( $post_id );

	if ( $sermon instanceof WP_Post && 'wpfc_sermon' === $sermon->post_type && sm_sermon_summary_matches_details( $sermon->post_content, $sermon ) ) {
		sm_record_sermon_summary( $sermon->ID, $sermon->post_content );
	}
}

add_action( 'pre_post_update', 'sm_record_sermon_summary_before_update' );

/**
 * Decides whether a sermon's post body is an excerpt this plugin generated.
 *
 * Either it can be shown to be one, see sm_is_proven_sermon_summary(), or it is
 * a single line of labelled details with no description, for a row left stale
 * by a term rename. The second only goes by its shape, so use this to decide
 * what stands in for an empty description, never to overwrite a body.
 *
 * Content that passes neither test is treated as authored, so the failure this
 * risks is rendering an excerpt, never suppressing a sermon's real text.
 *
 * @param string      $content The post body to judge.
 * @param int|WP_Post $post    The sermon it belongs to.
 *
 * @return bool True if the content is a generated excerpt.
 *
 * @since 3.4.7
 */
function sm_is_generated_sermon_excerpt( $content, $post ) {
	$content = trim( (string) $content );

	if ( '' === $content ) {
		return false;
	}

	if ( sm_is_proven_sermon_summary( $content, $post ) ) {
		return true;
	}

	// The excerpt is plain text, so any markup means the body was authored.
	if ( has_blocks( $content ) || $content !== wp_strip_all_tags( $content ) ) {
		return false;
	}

	return sm_is_sermon_summary_label_text( $content );
}
