<?php
/**
 * API.
 *
 * @package SM/Core/API
 */

defined( 'ABSPATH' ) or die;

/**
 * Mattytap Sermons API.
 *
 * Handles SM-API endpoint requests.
 *
 * @since 2.7
 */
class SM_API {
	/**
	 * Init class.
	 */
	public function __construct() {
		// Add filters for wpfc_sermon post type.
		add_action( 'rest_wpfc_sermon_collection_params', array( $this, 'modify_query_params' ) );

		// Add custom data to the response.
		add_filter( 'rest_prepare_wpfc_sermon', array( $this, 'add_custom_data' ), 10, 3 );

		// Fix ordering.
		add_filter( 'rest_wpfc_sermon_query', array( $this, 'fix_ordering' ) );

		// Save custom data.
		add_action( 'rest_insert_wpfc_sermon', array( $this, 'save_custom_data' ), 10, 2 );
	}

	/**
	 * Saves custom Mattytap Sermons data passed through REST API into database.
	 *
	 * @param WP_Post         $post    Post object.
	 * @param WP_REST_Request $request The request.
	 */
	public function save_custom_data( $post, $request ) {
		if ( ! defined( 'REST_REQUEST' ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST !== true ) ) {
			return;
		}

		$params = $request->get_params();

		$previous_audio = (string) get_post_meta( $post->ID, 'sermon_audio', true );

		$keys = array(
			'sermon_audio',
			'sermon_audio_duration',
			'bible_passage',
			'sermon_description',
			'sermon_video_embed',
			'sermon_video_url',
			'sermon_bulletin',
			'sermon_date',
		);

		foreach ( $keys as $key ) {
			$data = isset( $params[ $key ] ) ? $params[ $key ] : null;

			// Some REST field names are exposed for readability, but the plugin
			// stores and renders these values under its own meta keys (the CMB2
			// field IDs). Map them so a value posted through the API lands where
			// the templates read it, rather than under a key nothing renders.
			// See #3 and #117.
			$meta_key = $key;
			if ( 'sermon_video_embed' === $key ) {
				$meta_key = 'sermon_video';
			} elseif ( 'sermon_video_url' === $key ) {
				$meta_key = 'sermon_video_link';
			} elseif ( 'sermon_audio_duration' === $key ) {
				$meta_key = '_wpfc_sermon_duration';
			}

			if ( ! $data ) {
				// A request that doesn't mention the date leaves the saved one alone. With no
				// saved date, or one sent empty, use the publish date, as the edit screen does.
				if ( 'sermon_date' === $key && ( array_key_exists( $key, $params ) || ! get_post_meta( $post->ID, 'sermon_date', true ) ) ) {
					update_post_meta( $post->ID, 'sermon_date', strtotime( $post->post_date ) );
					update_post_meta( $post->ID, 'sermon_date_auto', 1 );
				}

				continue;
			} else {
				switch ( $key ) {
					case 'sermon_audio':
					case 'sermon_video_url':
					case 'sermon_bulletin':
						$data = esc_url_raw( $data );
						break;
					case 'sermon_audio_duration':
					case 'bible_passage':
						$data = sanitize_text_field( $data );
						break;
					case 'sermon_description':
						$data = current_user_can( 'unfiltered_html' ) ? $data : wp_kses_post( $data );
						break;
					case 'sermon_video_embed':
						$data = current_user_can( 'unfiltered_html' ) ? $data : sm_kses_video_embed( $data );
						break;
					case 'sermon_date':
						$data = absint( $data );
						break;
				}
			}

			update_post_meta( $post->ID, $meta_key, $data );

			if ( 'sermon_date' === $key ) {
				update_post_meta( $post->ID, 'sermon_date_auto', 0 );
			}

			add_filter( "cmb2_override_{$meta_key}_meta_remove", '__return_true' );
			add_filter( "cmb2_override_{$meta_key}_meta_save", '__return_true' );
		}

		if ( ! empty( $params['sermon_audio'] ) ) {
			$this->save_audio_details( $post->ID, $previous_audio, ! empty( $params['sermon_audio_duration'] ) );
		}
	}

	/**
	 * Keeps a sermon's Media Library link, file size and duration in step with audio sent
	 * through the API, as the edit screen does.
	 *
	 * The player, the podcast feed and the API all use the linked file before the address, so
	 * a link left over from earlier audio keeps the old recording playing. See #117 and #118.
	 *
	 * @param int    $post_id        The sermon ID.
	 * @param string $previous_audio The audio address saved before this request.
	 * @param bool   $has_duration   Whether the request gave a duration, which is then kept.
	 *
	 * @since 3.8.10
	 */
	private function save_audio_details( $post_id, $previous_audio, $has_duration ) {
		$audio_url   = (string) get_post_meta( $post_id, 'sermon_audio', true );
		$previous_id = (int) get_post_meta( $post_id, 'sermon_audio_id', true );

		// The linked file's own address can be one WordPress can't look up, on a CDN for example.
		if ( $previous_id && wp_get_attachment_url( $previous_id ) === $audio_url ) {
			$audio_id = $previous_id;
		} else {
			$audio_id = attachment_url_to_postid( $audio_url );
		}

		if ( $audio_id !== $previous_id ) {
			update_post_meta( $post_id, 'sermon_audio_id', $audio_id ? $audio_id : '' );
		}

		// Sending the same audio again keeps what's saved, such as a duration typed by hand.
		if ( $previous_id ) {
			$changed = $audio_id !== $previous_id;
		} else {
			$changed = set_url_scheme( $audio_url, 'https' ) !== set_url_scheme( $previous_audio, 'https' );
		}

		if ( $changed ) {
			delete_post_meta( $post_id, '_wpfc_sermon_size' );

			if ( ! $has_duration ) {
				delete_post_meta( $post_id, '_wpfc_sermon_duration' );
			}
		}

		if ( $audio_id ) {
			$details = sm_get_audio_attachment_details( $audio_id );

			if ( $details['duration'] && ! $has_duration ) {
				update_post_meta( $post_id, '_wpfc_sermon_duration', $details['duration'] );
			}

			if ( $details['size'] ) {
				update_post_meta( $post_id, '_wpfc_sermon_size', $details['size'] );
			}

			return;
		}

		// Audio hosted elsewhere: ask for its size, with the edit screen's limits and address check.
		if ( ! get_post_meta( $post_id, '_wpfc_sermon_size', true ) && true === sm_validate_public_url( $audio_url ) ) {
			$response = wp_remote_head(
				$audio_url,
				array(
					'timeout'     => 2,
					'redirection' => 3,
				)
			);

			$size = is_wp_error( $response ) ? 0 : absint( wp_remote_retrieve_header( $response, 'content-length' ) );

			if ( $size ) {
				update_post_meta( $post_id, '_wpfc_sermon_size', $size );
			}
		}
	}

	/**
	 * Fixes ordering by date to use `sermon_date` meta (aka "Preached Date").
	 * Use "wpdate" for original WordPress "date" ordering.
	 *
	 * @param array $args Query parameters.
	 *
	 * @return mixed Modified arguments
	 */
	public function fix_ordering( $args ) {
		if ( 'date' === $args['orderby'] ) {
			$args['orderby']        = 'meta_value_num';
			$args['meta_key']       = 'sermon_date';
			$args['meta_value_num'] = time();
			$args['meta_compare']   = '<=';
		} elseif ( 'wpdate' === $args['orderby'] ) {
			$args['orderby'] = 'date';
		}

		return $args;
	}

	/**
	 * Currently, it only replaces "post" string with "sermon", but we can add more query parameters here if needed.
	 *
	 * @param array $query_params Query parameters.
	 *
	 * @return array Modified query params
	 */
	public function modify_query_params( $query_params ) {
		// Replace "post" to "sermon".
		$query_params['slug']['description']   = str_replace( 'post', 'sermon', $query_params['slug']['description'] );
		$query_params['status']['description'] = str_replace( 'post', 'sermon', $query_params['status']['description'] );
		$query_params['after']['description']  = str_replace( 'post', 'sermon', $query_params['after']['description'] );
		$query_params['before']['description'] = str_replace( 'post', 'sermon', $query_params['before']['description'] );

		return $query_params;
	}

	/**
	 * Add custom data to the response, such as audio, passage, etc.
	 *
	 * A password-protected sermon gets these fields empty, as core empties its content, unless the
	 * user can edit it or the request carries the right `password`, as core's own check allows.
	 *
	 * @param WP_REST_Response     $response The response object.
	 * @param WP_Post|null         $post     The sermon. Looked up from the response if not given.
	 * @param WP_REST_Request|null $request  The request.
	 *
	 * @return WP_REST_Response Modified response,
	 */
	public function add_custom_data( $response, $post = null, $request = null ) {
		$data = &$response->data;

		$post_meta = wp_parse_args( get_post_meta( $data['id'] ), array(
			'sermon_audio'          => array( '' ),
			'_wpfc_sermon_duration' => array( '' ),
			'Views'                 => array( '' ),
			'bible_passage'         => array( '' ),
			'sermon_description'    => array( '' ),
			'sermon_video'          => array( '' ),
			'sermon_video_link'     => array( '' ),
			'sermon_bulletin'       => array( '' ),
			'_thumbnail_id'         => array( '' ),
			'sermon_date_auto'      => array( '' ),
		) );

		$audio_id     = isset( $post_meta['sermon_audio_id'][0] ) ? $post_meta['sermon_audio_id'][0] : null;
		$audio_url_wp = $audio_id ? wp_get_attachment_url( intval( $audio_id ) ) : null;
		$audio_url    = $post_meta['sermon_audio'][0];

		$data['sermon_audio']          = $audio_id && $audio_url_wp ? $audio_url_wp : $audio_url;
		$data['sermon_audio_duration'] = $post_meta['_wpfc_sermon_duration'][0];
		$data['_views']                = $post_meta['Views'][0];
		$data['bible_passage']         = $post_meta['bible_passage'][0];
		$data['sermon_description']    = $post_meta['sermon_description'][0];
		$data['sermon_video_embed']    = sm_get_sermon_video_embed( $data['id'] );
		$data['sermon_video_url']      = $post_meta['sermon_video_link'][0];
		$data['sermon_bulletin']       = $post_meta['sermon_bulletin'][0];
		$data['_featured_url']         = wp_get_attachment_url( $post_meta['_thumbnail_id'][0] );

		$date = SM_Dates::get( 'U', $data['id'] );
		if ( $date ) {
			$data['sermon_date']       = intval( $date );
			$data['_sermon_date_auto'] = 1 == $post_meta['sermon_date_auto'][0] ? true : false;
		}

		if ( ! $post instanceof WP_Post ) {
			$post = get_post( $data['id'] );
		}

		if ( $this->sermon_details_locked( $post, $request ) ) {
			foreach ( array( 'sermon_audio', 'sermon_audio_duration', 'bible_passage', 'sermon_description', 'sermon_video_embed', 'sermon_video_url', 'sermon_bulletin' ) as $field ) {
				$data[ $field ] = '';
			}
		}

		return $response;
	}

	/**
	 * Whether a sermon's details are hidden from this REST request by its password.
	 *
	 * Mirrors core's check for a protected post's content: open to users who can edit the
	 * sermon, and to a request whose `password` parameter matches.
	 *
	 * @param WP_Post|null         $post    The sermon.
	 * @param WP_REST_Request|null $request The request.
	 *
	 * @return bool True to hide the details.
	 *
	 * @since 3.8.2
	 */
	private function sermon_details_locked( $post, $request ) {
		if ( ! $post instanceof WP_Post || '' === (string) $post->post_password ) {
			return false;
		}

		if ( current_user_can( 'edit_post', $post->ID ) ) {
			return false;
		}

		$password = $request instanceof WP_REST_Request ? $request->get_param( 'password' ) : null;

		return ! ( is_string( $password ) && '' !== $password && hash_equals( (string) $post->post_password, $password ) );
	}
}

new SM_API();
