<?php // phpcs:ignore
/**
 * Plugin Name: Mattytap Sermons
 * Plugin URI: https://github.com/mattytap/Mattytap-Sermons
 * Description: A maintained restoration of WP-for-Church's Sermon Manager: add audio and video sermons, manage preachers, series, and more.
 * Version: 3.8.8
 * Author: Matt Fawcett (restoration); WP for Church (original)
 * Author URI: https://github.com/mattytap
 * Requires at least: 6.0
 * Requires PHP: 8.1
 * License: GPLv2
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * Text Domain: mattytap-sermons
 * Domain Path: /languages/
 *
 * @package SM/Core
 */

defined( 'ABSPATH' ) or die;

/**
 * The class that is used to initialize Mattytap Sermons.
 *
 * @author  Matt Fawcett (restoration); WP for Church (original)
 * @package SM/Core
 * @access  public
 */
class SermonManager { // phpcs:ignore

	/**
	 * Refers to a single instance of this class.
	 *
	 * @var $instance null|SermonManager The class instance.
	 */
	private static $instance = null;

	/**
	 * Construct.
	 */
	public function __construct() {
		// Define constants (PATH and URL are with a trailing slash).
		define( 'SM_PLUGIN_FILE', __FILE__ );
		define( 'SM_PATH', dirname( SM_PLUGIN_FILE ) . '/' );
		define( 'SM_BASENAME', plugin_basename( __FILE__ ) );
		define( 'SM_URL', plugin_dir_url( __FILE__ ) );
		define( 'SM_VERSION', preg_match( '/^.*Version: (.*)$/m', file_get_contents( __FILE__ ), $version ) ? trim( $version[1] ) : 'N/A' );

		// Easy way to get if output buffering is enabled. @todo - fix it, causes issues to many users.
		define( 'SM_OB_ENABLED', true );

		do_action( 'sm_before_plugin_load' );

		// Include required items.
		$this->_includes();

		// Attach actions.
		$this->_init_actions();

		// Exec stuff after load.
		do_action( 'sm_after_plugin_load' );
	}

	/**
	 * Include Mattytap Sermons files.
	 *
	 * @return void
	 */
	private function _includes() {
		/**
		 * General includes.
		 */
		include SM_PATH . 'includes/class-sm-autoloader.php'; // Autoloader.
		include SM_PATH . 'includes/sm-core-functions.php'; // Core Mattytap Sermons functions.
		include SM_PATH . 'includes/class-sm-dates.php'; // Dates operations.
		include SM_PATH . 'includes/class-sm-dates-wp.php'; // Attach to WP filters.
		include SM_PATH . 'includes/class-sm-api.php'; // API.
		include SM_PATH . 'includes/class-sm-post-types.php'; // Register post type, taxonomies, etc.
		include SM_PATH . 'includes/class-sm-install.php'; // Install and update functions.
		include SM_PATH . 'includes/class-sm-roles.php'; // Adds roles support.
		include SM_PATH . 'includes/sm-deprecated-functions.php'; // Deprecated SM functions.
		include SM_PATH . 'includes/sm-formatting-functions.php'; // Data formatting.
		include SM_PATH . 'includes/sm-views-functions.php'; // Sermon view counter.
		include SM_PATH . 'includes/class-sm-shortcodes.php'; // Shortcodes.
		include SM_PATH . 'includes/class-sm-widget-recent-sermons.php'; // Recent sermons widget.
		include SM_PATH . 'includes/sm-template-functions.php'; // Template functions.
		include SM_PATH . 'includes/sm-podcast-functions.php'; // Podcast Functions.
		include SM_PATH . 'includes/sm-pro-compat-functions.php'; // Landing for sites coming from Sermon Manager Pro.

		/**
		 * Admin only includes.
		 */
		if ( is_admin() ) {
			include SM_PATH . 'includes/admin/class-sm-admin.php'; // Admin init class.
			include SM_PATH . 'includes/admin/sm-cmb-functions.php'; // CMB2 Meta Fields functions.
			include SM_PATH . 'includes/admin/sm-term-image-functions.php'; // Taxonomy term-image picker.
			include SM_PATH . 'includes/vendor/CMB2/init.php'; // Metaboxes.
		}
	}

	/**
	 * Instead of loading options variable each time in every code snippet, let's have it in one place.
	 *
	 * @param string $name    Option name.
	 * @param string $default Default value to return if option is not set (defaults to empty string).
	 *
	 * @return mixed Returns option value or an empty string if it doesn't exist. Just like WP does.
	 */
	public static function getOption( $name = '', $default = '' ) { // phpcs:ignore
		if ( ! class_exists( 'SM_Admin_Settings' ) ) {
			include_once SM_PATH . 'includes/admin/class-sm-admin-settings.php';
		}

		return SM_Admin_Settings::get_option( $name, $default );
	}

	/**
	 * Creates or returns an instance of this class.
	 *
	 * @return SermonManager A single instance of this class.
	 */
	public static function get_instance() {
		if ( null == self::$instance ) {
			self::$instance = new self;
		}

		return self::$instance;
	}

	/**
	 * Saves whole Sermon HTML markup into post content for better search compatibility.
	 *
	 * @param int     $post_ID    Post ID.
	 * @param WP_Post $post       Post object.
	 * @param bool    $skip_check Disables check of "SM_SAVING_POST" constant.
	 *
	 * @since 2.8
	 */
	public function render_sermon_into_content( $post_ID = 0, $post = null, $skip_check = false ) {
		global $wpdb, $sm_skip_content_check;

		if ( null === $post ) {
			$post = get_post( $post_ID );
		}

		if ( 'wpfc_sermon' !== $post->post_type ) {
			return;
		}

		/*
		 * The excerpt built below is derived data. Where the post body holds
		 * anything this plugin did not generate, it is the author's own text:
		 * a site arriving from Sermon Manager 2.30.0 keeps its whole sermon
		 * there, because that release stopped writing the excerpt and left the
		 * body alone. The write at the end of this method is a direct database
		 * update with no revision behind it, so overwriting such text destroys
		 * it beyond recovery. Leave it where it is.
		 *
		 * An empty body is always safe to write to, which is what a new sermon
		 * has, and a body this plugin generated is safe to refresh, which is
		 * what keeps core search working on sites that have always used the
		 * description field.
		 */
		$existing = (string) $post->post_content;

		if ( '' !== trim( $existing ) && ! sm_is_proven_sermon_summary( $existing, $post ) ) {
			return;
		}

		if ( ! $skip_check ) {
			if ( defined( 'SM_SAVING_POST' ) ) {
				return;
			} else {
				define( 'SM_SAVING_POST', 1 );
			}
		}

		// Built by sm_build_sermon_excerpt() so the render path can recognise
		// this plugin's own excerpt and decline to show it as a description.
		$content = sm_build_sermon_excerpt( $post );

		/**
		 * Allows to modify sermon content that will be saved as "post_content".
		 *
		 * @param string  $content    Textual content (no HTML).
		 * @param int     $post_ID    ID of the sermon.
		 * @param WP_Post $post       Sermon post object.
		 * @param bool    $skip_check Basically, a way to identify if the function is being executed from the update function or not.
		 *
		 * @since 2.11.0
		 */
		$content = apply_filters( 'sm_sermon_post_content', $content, $post_ID, $post, $skip_check );
		$content = apply_filters( "sm_sermon_post_content_$post_ID", $content, $post_ID, $post, $skip_check );

		if ( ! $sm_skip_content_check ) {
			if ( ! SermonManager::getOption( 'post_content_enabled', 1 ) ) {
				$content = '';
			}
		}

		// Direct $wpdb write bypasses wp_filter_post_kses; mirror its policy
		// here so non-unfiltered_html authors can't inject script/HTML via
		// any of the meta values concatenated into $content above.
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			$content = wp_kses_post( $content );
		}

		$wpdb->query(
			$wpdb->prepare(
				"UPDATE $wpdb->posts SET `post_content` = %s WHERE `ID` = %s",
				array(
					$content,
					$post_ID,
				)
			)
		);

		// The write above bypasses WordPress, so drop its cached copy, then
		// record what the database actually holds so it's recognised later.
		clean_post_cache( $post_ID );

		$saved = get_post( $post_ID );

		if ( $saved instanceof WP_Post && $saved->post_content === $content ) {
			sm_record_sermon_summary( $post_ID, $content );
		}
	}

	/**
	 * Fixes Sermons ordering. Uses `sermon_date` meta instead of sermon's published date.
	 *
	 * @param WP_Query $query The query.
	 *
	 * @return void
	 */
	public static function fix_sermons_ordering( $query ) {
		if ( ! is_admin() && ( $query->is_main_query() ) ) {
			if ( is_post_type_archive( 'wpfc_sermon' ) || is_tax( sm_get_taxonomies() ) ) {
				$orderby = SermonManager::getOption( 'archive_orderby' );
				$order   = SermonManager::getOption( 'archive_order' );

				switch ( $orderby ) {
					case 'date_preached':
						$query->set( 'meta_key', 'sermon_date' );
						// sermon_date is stored as site-local wall time, so compare with site-local "now". See #75.
						$query->set( 'meta_value_num', current_time( 'timestamp' ) ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- Matches how sermon_date is stored.
						$query->set( 'meta_compare', '<=' );
						$query->set( 'orderby', 'meta_value_num' );
						break;
					case 'date_published':
						$query->set( 'orderby', 'date' );
						break;
					case 'title':
					case 'random':
					case 'id':
						$query->set( 'orderby', $orderby );
						break;
				}

				$query->set( 'order', strtoupper( $order ) );

				$query->set( 'posts_per_page', SermonManager::getOption( 'sermon_count', get_option( 'posts_per_page' ) ) );

				// Filter by preached month when ?wpfc_sermon_month=YYYY-MM is
				// present (the front-end "Month preached" dropdown). Appended to
				// any existing meta_query so it works whatever the sort order,
				// and queries the preached date, not the published date.
				$filter_month = sm_get_filter_month();
				if ( $filter_month ) {
					$meta_query = $query->get( 'meta_query' );
					if ( ! is_array( $meta_query ) ) {
						$meta_query = array();
					}

					$meta_query[] = sm_sermon_month_meta_query( $filter_month['year'], $filter_month['month'] );
					$query->set( 'meta_query', $meta_query );
				}

				/**
				 * Allows to filter the sermon query.
				 *
				 * @param WP_Query $query The query.
				 *
				 * @since 2.13.5
				 */
				do_action( 'sm_query', $query );
			}
		}
	}

	/**
	 * Load plugin translations
	 *
	 * Body intentionally empty: WordPress.org auto-loads translations for
	 * hosted plugins from /languages/, and switch_to_locale() triggers a
	 * change_locale action that reloads loaded text domains for the new
	 * locale. The method itself stays as a hook anchor for the
	 * after_setup_theme registration and for the two sm_switch_to_*_locale
	 * callers in includes/sm-core-functions.php.
	 *
	 * @return void
	 */
	public static function load_translations() {
	}

	/**
	 * Enqueue Mattytap Sermons scripts and styles
	 *
	 * @return void
	 */
	public static function enqueue_scripts_styles() {
		if ( defined( 'SM_SCRIPTS_STYLES_ENQUEUED' ) ) {
			return;
		}

		if ( ! ( defined( 'SM_ENQUEUE_SCRIPTS_STYLES' ) || 'wpfc_sermon' === get_post_type() || is_post_type_archive( 'wpfc_sermon' ) )
		) {
			return;
		}

		if ( ! SermonManager::getOption( 'css' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Legacy upstream script/style handle; drop-in compat with Sermon Manager.
			wp_enqueue_style( 'wpfc-sm-styles' );
			wp_enqueue_style( 'dashicons' );

			// Load theme-specific styling, if there's any.
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Legacy upstream script/style handle; drop-in compat with Sermon Manager.
			wp_enqueue_style( 'wpfc-sm-style-' . get_option( 'template' ) );

			do_action( 'sm_enqueue_css' );
			do_action( 'sm_enqueue_js' );
		}

		// Load top theme-specific styling, if there's any.
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Legacy upstream script/style handle; drop-in compat with Sermon Manager.
		wp_enqueue_style( 'wpfc-sm-style-theme' );

		switch ( SermonManager::getOption( 'player' ) ) {
			case 'mediaelement':
				wp_enqueue_style( 'wp-mediaelement' );
				wp_enqueue_script( 'wp-mediaelement' );

				break;
			case 'plyr':
				$sm_data = array(
					'debug'                    => defined( 'WP_DEBUG' ) && WP_DEBUG === true ? 1 : 0,
					'use_native_player_safari' => SermonManager::getOption( 'use_native_player_safari', false ) ? 1 : 0,
					// Plyr's own icons, served from here rather than from cdn.plyr.io.
					'icon_url'                 => SM_URL . 'assets/vendor/svg/plyr.svg',
				);
				wp_add_inline_script(
					'wpfc-sm-plyr-loader',
					'var sm_data = ' . wp_json_encode( $sm_data ) . ';',
					'before'
				);

				if ( SermonManager::getOption( 'disable_cloudflare_plyr' ) ) {
					add_filter( 'script_loader_tag', array( __CLASS__, 'filter_cloudflare_plyr_tag' ), 10, 2 );
				}

				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Legacy upstream script/style handle; drop-in compat with Sermon Manager.
				wp_enqueue_script( 'wpfc-sm-plyr' );
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Legacy upstream script/style handle; drop-in compat with Sermon Manager.
				wp_enqueue_script( 'wpfc-sm-plyr-loader' );

				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Legacy upstream script/style handle; drop-in compat with Sermon Manager.
				wp_enqueue_style( 'wpfc-sm-plyr-css' );

				break;
		}

		if ( ! apply_filters( 'verse_popup_disable', SermonManager::getOption( 'verse_popup' ) ) ) { // phpcs:ignore
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Legacy upstream script/style handle; drop-in compat with Sermon Manager.
			wp_enqueue_script( 'wpfc-sm-verse-script' );

			// Get options for JS.
			$bible_version  = SermonManager::getOption( 'verse_bible_version' );
			$bible_versions = array(
				'LBLA95',
				'NBLH',
				'NVI',
				'RVR60',
				'RVA',
			);

			if ( strpos( get_locale(), 'es_' ) === false && in_array( $bible_version, $bible_versions ) ) {
				$bible_version = 'ESV';
			}

			$verse_popup_data = array(
				'bible_version' => $bible_version,
				'language'      => strpos( get_locale(), 'es_' ) !== false ? 'es_ES' : 'en_US',
			);

			/**
			 * Allows you to filter the variables passed to the verse script.
			 *
			 * @since 2.15.9
			 */
			$verse_popup_data = apply_filters( 'sm_verse_popup_data', $verse_popup_data );

			wp_add_inline_script(
				'wpfc-sm-verse-script',
				'var verse = ' . wp_json_encode( $verse_popup_data ) . ';',
				'before'
			);
		}

		// Do not enqueue twice.
		define( 'SM_SCRIPTS_STYLES_ENQUEUED', true );
	}

	/**
	 * Append the terms of Mattytap Sermons taxonomies to the list
	 * of sermon (post) classes generated by post_class().
	 *
	 * @param array $classes An array of existing post classes.
	 * @param array $class   An array of additional classes added to the post (not needed).
	 * @param int   $post_id The post ID.
	 *
	 * @return array Modified class list.
	 */
	public static function add_additional_sermon_classes( $classes, $class, $post_id ) {
		if ( 'wpfc_sermon' !== get_post_type( $post_id ) ) {
			return $classes;
		}

		// Disable PHPCS warning.
		unset( $class );

		$additional_classes = array();

		$taxonomies = array(
			'wpfc_preacher',
			'wpfc_sermon_series',
			'wpfc_bible_book',
			'wpfc_sermon_topics',
		);

		foreach ( $taxonomies as $taxonomy ) {
			foreach ( (array) get_the_terms( $post_id, $taxonomy ) as $term ) {
				if ( empty( $term->slug ) ) {
					continue;
				}

				if ( ! in_array( $term->slug, $classes ) ) {
					$term_class = sanitize_html_class( $term->slug, $term->term_id );

					if ( is_numeric( $term_class ) || ! trim( $term_class, '-' ) ) {
						$term_class = $term->term_id;
					}

					$additional_classes[] = esc_attr( sanitize_html_class( $taxonomy . '-' . $term_class, $taxonomy . '-' . $term->term_id ) );
				}
			}
		}

		if ( is_archive() ) {
			$additional_classes[] = 'wpfc-sermon';
		} else {
			$additional_classes[] = 'wpfc-sermon-single';
		}

		/**
		 * Allows filtering of additional Mattytap Sermons classes
		 *
		 * @param array $classes The array of added classes
		 *
		 * @since 2.12.0
		 */
		$additional_classes = apply_filters( 'wpfc_sermon_classes', $additional_classes, $classes, $post_id );

		return array_merge( $additional_classes, $classes );
	}

	/**
	 * Add images sizes for Series and Speakers
	 *
	 * @return void
	 */
	public static function add_image_sizes() {
		if ( function_exists( 'add_image_size' ) ) {
			add_image_size( 'sermon_small', 75, 75, true );
			add_image_size( 'sermon_medium', 300, 200, true );
			add_image_size( 'sermon_wide', 940, 350, true );
		}
	}

	/**
	 * Inject data-cfasync="false" on Plyr script tags to opt out of Cloudflare's Rocket Loader.
	 *
	 * @since 2.15.2
	 *
	 * @param string $tag    The full <script> tag as built by WP.
	 * @param string $handle The enqueued script handle.
	 *
	 * @return string The script tag, possibly with data-cfasync="false" injected.
	 */
	public static function filter_cloudflare_plyr_tag( $tag, $handle ) {
		if ( 'wpfc-sm-plyr' !== $handle && 'wpfc-sm-plyr-loader' !== $handle ) {
			return $tag;
		}
		return str_replace( '<script ', '<script data-cfasync="false" ', $tag );
	}

	/**
	 * Registers all of the scripts and styles, without enqueueing them.
	 *
	 * It will be removed in future in favor of Script_Manager class.
	 *
	 * @since 2.15.7
	 */
	public static function register_scripts_styles() {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Legacy upstream script/style handle; drop-in compat with Sermon Manager.
		wp_register_script( 'wpfc-sm-fb-player', SM_URL . 'assets/vendor/js/facebook-video.js', array(), SM_VERSION );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Legacy upstream script/style handle; drop-in compat with Sermon Manager.
		wp_register_script( 'wpfc-sm-plyr', SM_URL . 'assets/vendor/js/plyr.polyfilled' . ( ( defined( 'WP_DEBUG' ) && WP_DEBUG === true ) ? '' : '.min' ) . '.js', array(), '3.7.8', SermonManager::getOption( 'player_js_footer' ) );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Legacy upstream script/style handle; drop-in compat with Sermon Manager.
		wp_register_script( 'wpfc-sm-plyr-loader', SM_URL . 'assets/js/plyr' . ( ( defined( 'WP_DEBUG' ) && WP_DEBUG === true ) ? '' : '.min' ) . '.js', array( 'wpfc-sm-plyr' ), SM_VERSION );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Legacy upstream script/style handle; drop-in compat with Sermon Manager.
		wp_register_script( 'wpfc-sm-verse-script', SM_URL . 'assets/vendor/js/verse.js', array(), SM_VERSION );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Legacy upstream script/style handle; drop-in compat with Sermon Manager.
		wp_register_style( 'wpfc-sm-styles', SM_URL . 'assets/css/sermon.min.css', array(), SM_VERSION );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Legacy upstream script/style handle; drop-in compat with Sermon Manager.
		wp_register_style( 'wpfc-sm-plyr-css', SM_URL . 'assets/vendor/css/plyr.min.css', array(), '3.7.8' );

		// Register theme-specific styling, if there's any.
		if ( file_exists( SM_PATH . 'assets/css/theme-specific/' . get_option( 'template' ) . '.css' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Legacy upstream script/style handle; drop-in compat with Sermon Manager.
			wp_register_style( 'wpfc-sm-style-' . get_option( 'template' ), SM_URL . 'assets/css/theme-specific/' . get_option( 'template' ) . '.css', array( 'wpfc-sm-styles' ), SM_VERSION );
		}

		// Register top theme-specific styling, if there's any.
		if ( file_exists( get_stylesheet_directory() . '/sermon.css' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Legacy upstream script/style handle; drop-in compat with Sermon Manager.
			wp_register_style( 'wpfc-sm-style-theme', get_stylesheet_directory_uri() . '/sermon.css', array( 'wpfc-sm-styles' ), SM_VERSION );
		}
	}

	/**
	 * Executes required actions.
	 *
	 * @since 2.15.13
	 */
	protected function _init_actions() {
		// Load translations.
		add_action( 'after_setup_theme', array( $this, 'load_translations' ) );
		// Register & enqueue scripts & styles.
		add_action( 'wp_enqueue_scripts', array( $this, 'register_scripts_styles' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts_styles' ) );
		add_action( 'wp_footer', array( $this, 'register_scripts_styles' ) );
		add_action( 'wp_footer', array( $this, 'enqueue_scripts_styles' ) );
		// Append custom classes to individual sermons.
		add_filter( 'post_class', array( $this, 'add_additional_sermon_classes' ), 10, 3 );
		// Add Mattytap Sermons image sizes.
		add_action( 'after_setup_theme', array( $this, 'add_image_sizes' ) );
		// Fix Sermon ordering.
		add_action( 'pre_get_posts', array( $this, 'fix_sermons_ordering' ), 90 );
		// No idea... better not touch it for now.
		add_filter( 'sermon-images-disable-public-css', '__return_true' );
		// Attach to fix WP dates.
		SM_Dates_WP::hook();
		// Render sermon HTML for search compatibility.
		add_action( 'wp_insert_post', array( $this, 'render_sermon_into_content' ), 10, 2 );
		// Remove SB Help from SM pages, since it messes up the formatting.
		// Done on current_screen rather than by adding our own callback to the
		// deprecated contextual_help hook: hooking contextual_help ourselves is
		// what makes WordPress emit the "Hook contextual_help is deprecated"
		// notice (PHP/WP 8.x admin). remove_action does not trigger it, and
		// current_screen fires before the help tabs render.
		// Unlike contextual_help, current_screen also fires outside admin
		// requests (e.g. Jetpack Sync calls set_current_screen() from wp-cron),
		// where the admin functions are not loaded, so bail if they are absent.
		add_action(
			'current_screen',
			function ( $screen ) {
				if ( ! function_exists( 'sm_get_screen_ids' ) ) {
					return;
				}

				if ( $screen && in_array( $screen->id, sm_get_screen_ids(), true ) ) {
					remove_action( 'contextual_help', 'sb_add_contextual_help' );
				}
			}
		);
		// Allow usage of remote URLs for attachments (used for images imported from SE).
		add_filter(
			'wp_get_attachment_url',
			function ( $url, $attachment_id ) {
				$db_url = get_post_meta( $attachment_id, '_wp_attached_file', true );

				if ( $db_url && wp_parse_url( $db_url, PHP_URL_SCHEME ) !== null ) {
					return $db_url;
				}

				return $url;
			},
			10,
			2
		);
		// Allows reimport after sermon deletion.
		add_action(
			'before_delete_post',
			function ( $id ) {
				if ( 'wpfc_sermon' !== get_post_type( $id ) ) {
					return;
				}

				// Optionally remove the sermon's audio attachment too. Opt-in,
				// off by default. Fires on permanent deletion only (not Trash),
				// so trashed sermons keep their audio and stay recoverable.
				if ( SermonManager::getOption( 'delete_audio_on_delete' ) ) {
					$audio_id = (int) get_post_meta( $id, 'sermon_audio_id', true );

					// An empty ID means externally hosted (URL-only) audio with
					// no Media Library attachment to delete; leave it alone.
					if ( $audio_id > 0 ) {
						$shared = new WP_Query(
							array(
								'post_type'           => 'wpfc_sermon',
								'post_status'         => 'any',
								'posts_per_page'      => 1,
								'fields'              => 'ids',
								'post__not_in'        => array( $id ),
								'meta_query'          => array(
									'sermon_audio_id_clause' => array(
										'key'   => 'sermon_audio_id',
										'value' => $audio_id,
									),
								),
								'no_found_rows'       => true,
								'ignore_sticky_posts' => true,
							)
						);

						// Only delete the file when no other sermon uses it.
						if ( ! $shared->have_posts() ) {
							wp_delete_attachment( $audio_id, true );
						}
					}
				}

				$sermons_se = get_option( '_sm_import_se_messages' );
				$sermons_sb = get_option( '_sm_import_sb_messages' );

				$sermon_messages = array( $sermons_se, $sermons_sb );

				foreach ( $sermon_messages as $offset0 => &$sermons_array ) {
					$sermons_array = empty( $sermons_array ) ? array() : $sermons_array;
					if ( count( $sermons_array ) > 0 ) {
						foreach ( $sermons_array as $offset1 => $value ) {
							if ( $value['new_id'] == $id ) {
								unset( $sermons_array[ $offset1 ] );
								update_option( 0 === $offset0 ? '_sm_import_se_messages' : '_sm_import_sb_messages', $sermons_array );

								return;
							}
						}
					}
				}
			}
		);

		// Temporary hook for importing until API is properly done.
		add_action(
			'admin_init',
			function () {
				if ( ! isset( $_GET['page'], $_GET['doimport'] ) || 'sm-import-export' !== $_GET['page'] ) {
					return;
				}

				if ( ! current_user_can( 'manage_options' ) ) {
					return;
				}

				$doimport = sanitize_key( wp_unslash( $_GET['doimport'] ) );
				check_admin_referer( 'sm_import_export_' . $doimport );

				$class = null;

				switch ( $doimport ) {
					case 'sb':
						$class = new SM_Import_SB();
						break;
					case 'se':
						$class = new SM_Import_SE();
						break;
					case 'exsm':
						$class = new SM_Export_SM();
						$class->sermon_export_wp();
						die();
						break;
					case 'sm':
						$class = new SM_Import_SM();
						break;
				}

				if ( null !== $class ) {
					$class->import();
					add_action(
						'admin_notices',
						function () use ( $class ) {
							if ( ! ! SermonManager::getOption( 'debug_import' ) ) :
								?>
								<div class="notice notice-info">
									<p>Debug info:</p>
									<pre><?php echo esc_html( get_option( 'sm_last_import_info' ) ?: 'No data available.' ); ?></pre>
								</div>
							<?php endif; ?>

							<?php if ( $class instanceof SM_Import_SM && $class->import_failed ) : ?>
								<div class="notice notice-error">
									<p><?php esc_html_e( 'Import failed. Please check that you selected a valid export file, then try again.', 'mattytap-sermons' ); ?></p>
								</div>
							<?php else : ?>
								<div class="notice notice-success">
									<p><?php esc_html_e( 'Import done!', 'mattytap-sermons' ); ?></p>
								</div>
							<?php endif; ?>
							<?php
						}
					);
				}
			}
		);

		// Execute specific update function on request.
		add_action(
			'sm_admin_settings_sanitize_option_execute_specific_unexecuted_function',
			function ( $value ) {
				// Only registered SM update routines may run; the settings
				// <select> is built from this same list, so anything else is
				// a forged request.
				if ( '' !== $value && array_key_exists( $value, sm_debug_get_update_functions() ) ) {
					if ( ! function_exists( $value ) ) {
						require_once SM_PATH . 'includes/sm-update-functions.php';
					}

					call_user_func( $value );

					?>
					<div class="notice notice-success">
						<p><code><?php echo esc_html( $value ); ?></code> executed.</p>
					</div>
					<?php
				}

				return '';
			}
		);

		// Clear all transients.
		add_action(
			'sm_admin_settings_sanitize_option_clear_transients',
			function ( $value ) {
				if ( '' !== $value ) {
					global $wpdb;

					$sql = 'DELETE FROM ' . $wpdb->options . ' WHERE ( `option_name` LIKE "_transient_%" OR `option_name` LIKE "transient_%")';
					// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Hardcoded LIKE patterns with no user input; $wpdb->options is a WP-controlled table-prefix property. No values to bind via $wpdb->prepare().
					$wpdb->query( $sql );

					?>
					<div class="notice notice-success">
						<p>Removed <?php echo (int) $wpdb->rows_affected; ?> transient fields.</p>
					</div>
					<?php
				}

				return '';
			}
		);

		// Execute all non-executed update functions on request.
		add_action(
			'sm_admin_settings_sanitize_option_execute_unexecuted_functions',
			function ( $value ) {
				if ( 'yes' === $value ) {
					foreach ( \SM_Install::$db_updates as $version => $functions ) {
						foreach ( $functions as $function ) {
							if ( ! get_option( 'wp_sm_updater_' . $function . '_done', 0 ) ) {
								$at_least_one = true;

								if ( ! function_exists( $function ) ) {
									require_once SM_PATH . 'includes/sm-update-functions.php';
								}

								call_user_func( $function );

								?>
								<div class="notice notice-success">
									<p><code><?php echo esc_html( $function ); ?></code> executed.</p>
								</div>
								<?php
							}
						}
					}

					if ( ! isset( $at_least_one ) ) {
						?>
						<div class="notice notice-success">
							<p>All update functions have already been executed.</p>
						</div>
						<?php
					}
				}

				return 'no';
			}
		);

		add_action(
			'sm_admin_settings_sanitize_option_post_content_enabled',
			function ( $value ) {
				$value = intval( $value );

				if ( $value >= 10 ) {
					global $wpdb, $sm_skip_content_check;

					$sm_skip_content_check = true;

					$sm = SermonManager::get_instance();

					// All sermons.
					$sermons = $wpdb->get_results( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE `post_type` = %s", 'wpfc_sermon' ) );

					foreach ( $sermons as $sermon ) {
						$sermon_id = $sermon->ID;

						if ( 11 === $value ) {
							$sm->render_sermon_into_content( $sermon_id, null, true );
						} elseif ( sm_is_proven_sermon_summary( get_post_field( 'post_content', $sermon_id, 'raw' ), $sermon_id ) ) {
							// Only our own summaries. This is a direct write with no revision behind it.
							$wpdb->query( $wpdb->prepare( "UPDATE $wpdb->posts SET `post_content` = '' WHERE `ID` = %d", $sermon_id ) );
							clean_post_cache( $sermon_id );
						}
					}

					$sm_skip_content_check = false;

					$value = intval( substr( $value, 1 ) );
				}

				return $value;
			}
		);

		// Remove audio ID if it's not needed.
		add_action(
			'save_post_wpfc_sermon',
			function ( $post_ID, $post, $update ) {
				if ( ! sm_is_legitimate_save( $post_ID ) ) {
					return;
				}

				if ( ! isset( $_POST['sermon_audio_id'] ) && ! isset( $_POST['sermon_audio'] ) ) {
					return;
				}

				$audio_id  = &$_POST['sermon_audio_id'];
				$audio_url = isset( $_POST['sermon_audio'] ) ? esc_url_raw( wp_unslash( $_POST['sermon_audio'] ) ) : '';

				// Attempt to get remote file size, but only against URLs that
				// pass the SSRF allow-list (public IPs, http/https only).
				if ( $audio_url && ! $audio_id && true === sm_validate_public_url( $audio_url ) ) {
					$response = wp_remote_head(
						$audio_url,
						array(
							'timeout'     => 2,
							'redirection' => 3,
						)
					);

					if ( ! is_wp_error( $response ) ) {
						$content_length = wp_remote_retrieve_header( $response, 'content-length' );
						if ( '' !== $content_length ) {
							update_post_meta( $post_ID, '_wpfc_sermon_size', $content_length ?: 0 );
						}
					}
				}

				if ( ! $audio_id ) {
					return;
				}

				$parsed_audio_url   = wp_parse_url( $audio_url, PHP_URL_HOST );
				$parsed_website_url = wp_parse_url( home_url(), PHP_URL_HOST );

				if ( $parsed_audio_url !== $parsed_website_url ) {
					$audio_id = '';
					update_post_meta( $post_ID, 'sermon_audio_id', $audio_id );
				}

				// Attempt to get audio file duration.
				if ( $audio_id ) {
					$the_file = wp_get_attachment_metadata( $audio_id );

					if ( $the_file ) {
						if ( isset( $the_file['length'] ) ) {
							$length                         = gmdate( 'H:i:s', $the_file['length'] );
							$_POST['_wpfc_sermon_duration'] = $length;
							update_post_meta( $post_ID, '_wpfc_sermon_duration', $length );
						}

						if ( isset( $the_file['filesize'] ) ) {
							$_POST['_wpfc_sermon_size'] = $the_file['filesize'];
							update_post_meta( $post_ID, '_wpfc_sermon_size', $the_file['filesize'] );
						}
					}
				}
			},
			40,
			3
		);

		// Allows user to not include themselves into views count.
		add_filter(
			'sm_views_add_view',
			function () {
				if ( ! SermonManager::getOption( 'enable_views_count_logged_in', true ) ) {
					if ( is_user_logged_in() && ( current_user_can( 'editor' ) || current_user_can( 'administrator' ) ) ) {
						return false;
					}
				}

				return true;
			}
		);

		// Keep the one-page form for sermons where the setting asks for it, as Sermon Manager 2.30.0 does.
		add_filter(
			'use_block_editor_for_post_type',
			function ( $use_block_editor, $post_type ) {
				if ( 'wpfc_sermon' === $post_type && SermonManager::getOption( 'disable_gutenberg_block_editor' ) ) {
					return false;
				}

				return $use_block_editor;
			},
			10,
			2
		);

		// Add a notice if output buffering is disabled.
		add_action(
			'admin_notices',
			function () {
				if ( ! SM_OB_ENABLED ) {
					?>
					<div class="notice notice-wpfc-php notice-warning">
						<p>
							<?php
							// translators: %s: The plugin name. Effectively "<strong>Mattytap Sermons</strong>".
							echo wp_kses_post( wp_sprintf( __( '%s requires output buffering to be turned on to display content. It is currently off. Please enable it or contact your hosting provider for help. Most of plugin functionality will be disabled until output buffering is enabled.', 'mattytap-sermons' ), '<strong>' . __( 'Mattytap Sermons', 'mattytap-sermons' ) . '</strong>' ) );
							?>
						</p>
					</div>
					<?php
				}
			}
		);

		add_action(
			'wp_ajax_sm_settings_get_select_data',
			function () {
				check_ajax_referer( 'sm_settings_nonce', 'nonce' );

				if ( ! current_user_can( 'manage_options' ) ) {
					wp_send_json_error( 'insufficient permissions', 403 );
				}

				$category   = isset( $_POST['category'] ) ? sanitize_text_field( wp_unslash( $_POST['category'] ) ) : '';
				$podcast_id = isset( $_POST['podcast_id'] ) ? absint( $_POST['podcast_id'] ) : 0;
				$option_id  = isset( $_POST['option_id'] ) ? sanitize_text_field( wp_unslash( $_POST['option_id'] ) ) : '';

				wp_send_json( apply_filters( 'sm_settings_get_select_data', array(), $category, $podcast_id, $option_id ) );
			}
		);
	}
}

// Initialize Mattytap Sermons.
SermonManager::get_instance();

// Fix shortcode pagination.
add_filter(
	'redirect_canonical',
	function ( $redirect_url ) {
		global $wp_query;

		if ( get_query_var( 'paged' ) && $wp_query->post && false !== strpos( $wp_query->post->post_content, '[sermons' ) ) {
			return false;
		}

		return $redirect_url;
	}
);
