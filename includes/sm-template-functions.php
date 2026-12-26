<?php
/**
 * Template functions, used when displaying content on frontend.
 *
 * @package SM/Core/Templating
 */

// Exit if accessed directly.
defined( 'ABSPATH' ) or die;

/**
 * Allowed HTML for view-template output passed through wp_kses().
 *
 * Extends wp_kses_allowed_html( 'post' ) with the markup the plugin's view
 * templates emit that the default table would strip: data-* attributes for
 * the Plyr player branches, the onchange handler on the sorting-widget
 * select, and the Facebook embed div attributes.
 *
 * @since 3.1
 */
function sm_template_allowed_html() {
	$allowed = wp_kses_allowed_html( 'post' );

	if ( ! isset( $allowed['select'] ) || ! is_array( $allowed['select'] ) ) {
		$allowed['select'] = array();
	}
	$allowed['select']['onchange']     = true;
	$allowed['select']['name']         = true;
	$allowed['select']['id']           = true;
	$allowed['select']['title']        = true;
	$allowed['select']['autocomplete'] = true;
	$allowed['select']['disabled']     = true;

	$allowed['option'] = array(
		'value'    => true,
		'selected' => true,
		'disabled' => true,
		'label'    => true,
	);

	$allowed['form'] = array(
		'action' => true,
		'method' => true,
		'id'     => true,
		'class'  => true,
	);

	// The last four are on WordPress's own password form.
	$allowed['input'] = array(
		'type'             => true,
		'name'             => true,
		'value'            => true,
		'id'               => true,
		'class'            => true,
		'size'             => true,
		'required'         => true,
		'spellcheck'       => true,
		'aria-describedby' => true,
	);

	$allowed['noscript'] = array();

	if ( ! isset( $allowed['div'] ) || ! is_array( $allowed['div'] ) ) {
		$allowed['div'] = array();
	}
	$allowed['div']['data-plyr-provider']   = true;
	$allowed['div']['data-plyr-embed-id']   = true;
	$allowed['div']['data-plyr_seek']       = true;
	$allowed['div']['data-href']            = true;
	$allowed['div']['data-width']           = true;
	$allowed['div']['data-allowfullscreen'] = true;

	if ( ! isset( $allowed['audio'] ) || ! is_array( $allowed['audio'] ) ) {
		$allowed['audio'] = array();
	}
	$allowed['audio']['controls']       = true;
	$allowed['audio']['preload']        = true;
	$allowed['audio']['data-plyr_seek'] = true;

	if ( ! isset( $allowed['video'] ) || ! is_array( $allowed['video'] ) ) {
		$allowed['video'] = array();
	}
	$allowed['video']['controls']       = true;
	$allowed['video']['preload']        = true;
	$allowed['video']['poster']         = true;
	$allowed['video']['data-plyr_seek'] = true;

	if ( ! isset( $allowed['source'] ) || ! is_array( $allowed['source'] ) ) {
		$allowed['source'] = array();
	}
	$allowed['source']['src']    = true;
	$allowed['source']['type']   = true;
	$allowed['source']['media']  = true;
	$allowed['source']['srcset'] = true;

	// The legacy sermon_video meta stores pasted embed codes, so sermon
	// templates must let provider iframes (YouTube, Vimeo, etc.) through.
	$allowed['iframe'] = array(
		'src'             => true,
		'width'           => true,
		'height'          => true,
		'title'           => true,
		'frameborder'     => true,
		'allow'           => true,
		'allowfullscreen' => true,
		'loading'         => true,
		'referrerpolicy'  => true,
		'class'           => true,
		'id'              => true,
	);

	return $allowed;
}

/**
 * Print template HTML through wp_kses(), keeping what follows a noscript element.
 *
 * Since WordPress 7.2 wp_kses() stops at the first noscript start tag, even
 * where the allowed list includes noscript, and drops the rest. That cut off
 * the archive filters after the first dropdown. So there, each stretch of
 * HTML between noscript elements is filtered by itself. Nothing inside a
 * noscript element is printed: one holding a submit button is written again
 * from fixed markup with its label escaped, and any other is left out.
 * Earlier versions of WordPress get the same wp_kses() call as before.
 *
 * @since 3.8.5
 *
 * @param string $html The HTML to print.
 */
function sm_print_template_html( $html ) {
	$html   = (string) $html;
	$pieces = false;

	if ( function_exists( 'wp_sanitize_html_kses' ) && false !== stripos( $html, '<noscript' ) ) {
		// Comments, scripts and the like are skipped whole, so noscript written inside one is not a split point.
		$pieces = preg_split(
			'~(?:<!--.*?-->|<(script|style|textarea|title|iframe)\b.*?</\1\s*>)(*SKIP)(*FAIL)|<noscript\b[^>]*>(.*?)</noscript\s*>~is',
			$html,
			-1,
			PREG_SPLIT_DELIM_CAPTURE
		);
	}

	if ( ! is_array( $pieces ) ) {
		echo wp_kses( $html, sm_template_allowed_html() );

		return;
	}

	// Each split adds two captures: an unused one, then what the noscript element held.
	foreach ( $pieces as $index => $piece ) {
		if ( 0 === $index % 3 ) {
			echo wp_kses( $piece, sm_template_allowed_html() );
		} elseif ( 2 === $index % 3 && preg_match( '~<input\b[^>]*\btype\s*=\s*["\']?submit\b[^>]*>~i', $piece, $button ) ) {
			$label = preg_match( '~\bvalue\s*=\s*(["\'])(.*?)\1~is', $button[0], $value ) ? $value[2] : 'Submit';

			echo '<noscript><div><input type="submit" value="' . esc_attr( $label ) . '"/></div></noscript>';
		}
	}
}

/**
 * Allowed HTML for a sermon's description, as written by its author.
 *
 * The core post list plus provider iframes, so a pasted embed code or an
 * auto-embedded video URL survives output escaping. Deliberately narrower
 * than sm_template_allowed_html(), whose template-only additions (such as
 * the onchange handler on select) have no place in author content. The
 * iframe attributes are taken from that function so they are defined once.
 *
 * @since 3.4.8
 */
function sm_description_allowed_html() {
	$allowed           = wp_kses_allowed_html( 'post' );
	$template          = sm_template_allowed_html();
	$allowed['iframe'] = $template['iframe'];

	return $allowed;
}

/**
 * Filter a sermon's video embed code for a user who may not post unfiltered HTML.
 *
 * WordPress withholds unfiltered_html from Authors and Contributors, so script
 * in their post content is stripped on save. The Video Embed Code field
 * (sermon_video) must follow the same rule. This keeps the markup video
 * providers use, including iframes, and removes script and event handlers.
 * Every path that writes or prints the field calls this, so the rule is
 * defined once.
 *
 * @since 3.4.9
 *
 * @param string $embed The embed code.
 *
 * @return string The filtered embed code.
 */
function sm_kses_video_embed( $embed ) {
	return wp_kses( (string) $embed, sm_description_allowed_html() );
}

/**
 * Return a sermon's video embed code, safe to print.
 *
 * The value is filtered on save for users without unfiltered_html. This also
 * filters it on output when the sermon's author lacks that capability, which
 * covers values stored before 3.4.9. It is a drop-in replacement for
 * get_wpfc_sermon_meta( 'sermon_video' ), so callers run do_shortcode() on the
 * result as the templates always have. Third-party code should call this
 * rather than printing the raw sermon_video meta.
 *
 * @since 3.4.9
 *
 * @param int|WP_Post|null $post The sermon. Defaults to the current post.
 *
 * @return string The embed code, or an empty string when there is none.
 */
function sm_get_sermon_video_embed( $post = null ) {
	$post = get_post( $post );

	if ( ! $post ) {
		return '';
	}

	$embed = get_wpfc_sermon_meta( 'sermon_video', $post );

	if ( ! $embed ) {
		return '';
	}

	if ( ! user_can( (int) $post->post_author, 'unfiltered_html' ) ) {
		$embed = sm_kses_video_embed( $embed );
	}

	return $embed;
}

/**
 * Append the archive-layout modifier class to the Sermon Manager container.
 *
 * The Display > Archive "Archive layout" setting (classic|compact|grid) is
 * applied purely as a CSS modifier class on the existing wpfc-sermon-container
 * wrapper, via the wrapper's sm_templates_additional_classes filter. Classic
 * adds nothing, so existing markup and styling are untouched on upgrade; the
 * compact and grid rules live in assets/css/sermon.css scoped to these classes.
 *
 * @since 3.1.4
 *
 * @param array $classes Existing container classes.
 *
 * @return array The classes with the layout modifier appended when not classic.
 */
function sm_archive_layout_container_class( $classes ) {
	// The single sermon page uses the same wrapper, and a layout is for lists only.
	if ( is_singular( 'wpfc_sermon' ) ) {
		return $classes;
	}

	$layout = SermonManager::getOption( 'archive_layout', 'classic' );

	if ( in_array( $layout, array( 'compact', 'grid' ), true ) ) {
		$classes[] = 'wpfc-sermon-layout-' . $layout;
	}

	return $classes;
}

add_filter( 'sm_templates_additional_classes', 'sm_archive_layout_container_class' );

/**
 * Whether sermon pages are being drawn by a block theme's own templates.
 *
 * Block themes have no header.php, sidebar.php or footer.php, so the plugin's
 * PHP views would fall back to WordPress's long-deprecated theme-compat files.
 * On a block theme the plugin instead leaves template choice to WordPress (the
 * theme's template, or one the site built in the Site Editor) and renders as
 * Theme Compatibility does. "Force Plugin Views" keeps the old behaviour.
 *
 * Returns false until the theme is set up, and in the admin.
 *
 * @since 3.6.0
 *
 * @return bool True on the front end of a block theme.
 */
function sm_is_block_theme_rendering() {
	if ( is_admin() || ! did_action( 'setup_theme' ) || ! function_exists( 'wp_is_block_theme' ) ) {
		return false;
	}

	return wp_is_block_theme() && ! SermonManager::getOption( 'force_layouts' );
}

/**
 * Block themes render as though Theme Compatibility were ticked.
 *
 * Applied to the option's value on the front end only, so the Settings screen
 * still shows and saves what the site chose, and partials a theme has copied
 * pick it up too.
 *
 * @since 3.6.0
 *
 * @param mixed $value The short-circuit value, false to carry on.
 *
 * @return mixed 'yes' on a block theme, otherwise unchanged.
 */
function sm_block_theme_compatibility_option( $value ) {
	return sm_is_block_theme_rendering() ? 'yes' : $value;
}

add_filter( 'pre_option_sermonmanager_theme_compatibility', 'sm_block_theme_compatibility_option' );

/**
 * Reads Theme Compatibility as on, while a sermon card renders inside a theme's search result.
 *
 * @since 3.8.0
 *
 * @return string Always 'yes'.
 */
function sm_theme_compatibility_yes() {
	return 'yes';
}

/**
 * The slug of the block template drawing this page, when WordPress says.
 *
 * WordPress 6.3 and later record it; earlier versions return an empty string.
 *
 * @since 3.6.0
 *
 * @return string The template slug, e.g. "single" or "single-wpfc_sermon".
 */
function sm_current_block_template_slug() {
	global $_wp_current_template_id;

	if ( empty( $_wp_current_template_id ) || ! is_string( $_wp_current_template_id ) ) {
		return '';
	}

	$parts = explode( '//', $_wp_current_template_id );

	return (string) end( $parts );
}

/**
 * Whether the site has laid this sermon page out itself with a block template.
 *
 * A template made for sermons (single-wpfc_sermon, archive-wpfc_sermon or a
 * sermon taxonomy) places its own blocks, so the plugin doesn't add its sermon
 * view into the content block as well.
 *
 * @since 3.6.0
 *
 * @return bool True when the template in use is sermon-specific.
 */
function sm_block_template_is_sermon_specific() {
	if ( ! sm_is_block_theme_rendering() ) {
		return false;
	}

	$slug = sm_current_block_template_slug();

	return 0 === strpos( $slug, 'single-wpfc_sermon' )
		|| 0 === strpos( $slug, 'archive-wpfc_sermon' )
		|| 0 === strpos( $slug, 'taxonomy-wpfc_' );
}

/**
 * Whether the theme already shows this sermon's featured image.
 *
 * True on a block theme whose template holds a Featured Image block and the
 * sermon has a featured image, and on Twenty Nineteen, Twenty Ten, Twenty
 * Eleven and Twenty Seventeen when their header is showing the image. The sermon view
 * then leaves its own image out rather than show it twice.
 *
 * @since 3.6.0
 * @since 3.8.0 Twenty Ten, Twenty Eleven and Twenty Seventeen.
 *
 * @return bool True when the theme shows the featured image itself.
 */
function sm_theme_shows_featured_image() {
	global $_wp_current_template_content;

	if ( sm_is_block_theme_rendering() ) {
		// Without a featured image the block shows nothing, and the view's series-image fallback is still wanted.
		return has_post_thumbnail()
			&& is_string( $_wp_current_template_content )
			&& false !== strpos( $_wp_current_template_content, '<!-- wp:post-featured-image' );
	}

	return sm_twentynineteen_shows_sermon_header() || sm_classic_header_shows_sermon_image();
}

/**
 * Whether Twenty Ten's, Twenty Eleven's or Twenty Seventeen's header shows this sermon's featured image.
 *
 * Each theme's own test, from its header.php: Twenty Ten and Twenty Eleven use a featured
 * image at least as wide as its header image; Twenty Seventeen shows it below
 * the header on singles.
 *
 * @since 3.8.0
 *
 * @return bool True when the theme's header shows the featured image.
 */
function sm_classic_header_shows_sermon_image() {
	if ( ! is_singular( 'wpfc_sermon' ) ) {
		return false;
	}

	switch ( get_option( 'template' ) ) {
		case 'twentyten':
		case 'twentyeleven':
			$post_id = get_queried_object_id();
			// Twenty Eleven skips the whole header image block when the header image is removed; Twenty Ten doesn't.
			if ( ! has_post_thumbnail( $post_id ) || ( 'twentyeleven' === get_option( 'template' ) && ! get_header_image() ) ) {
				return false;
			}
			$width = (int) get_theme_support( 'custom-header', 'width' );
			$image = wp_get_attachment_image_src( get_post_thumbnail_id( $post_id ), array( $width, $width ) );

			return $image && $image[1] >= $width;
		case 'twentyseventeen':
			return function_exists( 'twentyseventeen_should_show_featured_image' ) && twentyseventeen_should_show_featured_image();
	}

	return false;
}

/**
 * Whether Twenty Nineteen's header is showing this sermon's title and image.
 *
 * On a singular page with a featured image, Twenty Nineteen puts both in its
 * site header, ahead of the sermon view.
 *
 * @since 3.6.0
 *
 * @return bool True on a Twenty Nineteen single sermon with a featured image.
 */
function sm_twentynineteen_shows_sermon_header() {
	return 'twentynineteen' === get_option( 'template' )
		&& is_singular( 'wpfc_sermon' )
		&& function_exists( 'twentynineteen_can_show_post_thumbnail' )
		&& twentynineteen_can_show_post_thumbnail();
}

/**
 * Whether a block renders a post's content through the content filter.
 *
 * The Excerpt block counts too: with no hand-written excerpt, WordPress builds
 * one by running the content filter over the post body.
 *
 * @since 3.6.0
 *
 * @param array $parsed_block The block.
 *
 * @return bool True for the Post Content and Post Excerpt blocks.
 */
function sm_is_post_content_block( $parsed_block ) {
	return isset( $parsed_block['blockName'] ) && in_array( $parsed_block['blockName'], array( 'core/post-content', 'core/post-excerpt' ), true );
}

/**
 * Tracks when a Post Content or Post Excerpt block is rendering.
 *
 * @since 3.6.0
 *
 * @param string|null $pre_render   The pre-rendered content, null to carry on.
 * @param array       $parsed_block The block being rendered.
 *
 * @return string|null Unchanged.
 */
function sm_post_content_block_start( $pre_render, $parsed_block ) {
	if ( sm_is_post_content_block( $parsed_block ) ) {
		$GLOBALS['sm_post_content_depth'] = ( isset( $GLOBALS['sm_post_content_depth'] ) ? $GLOBALS['sm_post_content_depth'] : 0 ) + 1;
	}

	return $pre_render;
}

/**
 * Tracks when a Post Content or Post Excerpt block has finished rendering.
 *
 * @since 3.6.0
 *
 * @param string $block_content The rendered block.
 * @param array  $parsed_block  The block that was rendered.
 *
 * @return string Unchanged.
 */
function sm_post_content_block_end( $block_content, $parsed_block ) {
	if ( sm_is_post_content_block( $parsed_block ) && ! empty( $GLOBALS['sm_post_content_depth'] ) ) {
		--$GLOBALS['sm_post_content_depth'];
	}

	return $block_content;
}

add_filter( 'pre_render_block', 'sm_post_content_block_start', 10, 2 );
add_filter( 'render_block', 'sm_post_content_block_end', 10, 2 );

/**
 * Whether a sermon's content or excerpt block is rendering on a block theme.
 *
 * Lets the sermon view render there when in_the_loop() alone would refuse:
 * on a single sermon when another block has ended the main loop, and on
 * archives where WordPress before 6.2 runs the Query Loop outside the main
 * loop. On a single sermon only the viewed sermon's own content counts.
 *
 * @since 3.6.0
 *
 * @return bool True inside a sermon's content or excerpt block on a sermon page.
 */
function sm_in_sermon_post_content_block() {
	if ( ! sm_is_block_theme_rendering() || empty( $GLOBALS['sm_post_content_depth'] ) ) {
		return false;
	}

	if ( is_singular() ) {
		return is_singular( 'wpfc_sermon' ) && get_the_ID() === get_queried_object_id();
	}

	return is_archive() || is_search();
}

/**
 * Whether Kubio is printing the viewed sermon's content.
 *
 * Kubio's single template calls the_content() without the_post(), so
 * in_the_loop() never turns true and the sermon view was left out (#89).
 * Only the viewed sermon counts, and only in the page body, so content
 * filters run from the page head (SEO plugins) are left alone.
 *
 * @since 3.8.0
 *
 * @return bool True while Kubio prints a single sermon's content.
 */
function sm_kubio_sermon_content() {
	return 'kubio' === get_option( 'template' )
		&& is_singular( 'wpfc_sermon' )
		&& get_the_ID() === get_queried_object_id()
		&& did_action( 'wp_body_open' )
		&& ! doing_action( 'wp_head' );
}

if ( ! SermonManager::getOption( 'disable_layouts', false ) ) {
	/**
	 * Include template files.
	 */
	if ( ! SermonManager::getOption( 'theme_compatibility' ) ) {
		add_filter(
			'template_include',
			function ( $template ) {
				// Block themes keep the template WordPress chose. See sm_is_block_theme_rendering().
				if ( sm_is_block_theme_rendering() ) {
					return $template;
				}

				return sm_get_views_path( $template );
			}
		);
	}

	/**
	 * Replaces default the_content and/or the_excerpt with proper sermon content.
	 *
	 * @param string $content The default content.
	 *
	 * @return string The modified content if it's Sermon related data.
	 */
	function add_wpfc_sermon_content( $content ) {
		// A sermon template the site built itself places its own blocks.
		if ( sm_block_template_is_sermon_specific() ) {
			return $content;
		}

		if ( 'wpfc_sermon' === get_post_type() && ( in_the_loop() == true || sm_in_sermon_post_content_block() || sm_kubio_sermon_content() ) ) {
			$editor_content = $content;

			/*
			 * WordPress is building an excerpt from the content: a theme or the
			 * Post Excerpt block called get_the_excerpt(). Core strips the tags
			 * from whatever comes back, which would flatten the sermon view into
			 * one run-on line, so give it plain text instead: the description,
			 * or where there is none, the preached date, passage, preacher and
			 * series (#101). Feeds are left as they were.
			 */
			if ( doing_filter( 'get_the_excerpt' ) && ! is_feed() ) {
				$description = strip_shortcodes( sm_get_sermon_description_raw() );

				if ( '' !== trim( wp_strip_all_tags( $description ) ) ) {
					return $description;
				}

				$summary = array_filter( array( (string) sm_get_the_date(), sm_build_sermon_excerpt( get_the_ID() ) ) );

				return implode( ' | ', $summary );
			}

			if ( ! is_feed() && ( is_archive() || is_search() ) ) {
				/*
				 * The theme's own template draws search results, title and image
				 * included, whatever the setting. So the card takes the form it has
				 * with Theme Compatibility on, rather than repeat them (#100).
				 */
				$theme_draws_result = is_search() && ! SermonManager::getOption( 'theme_compatibility' );

				if ( $theme_draws_result ) {
					add_filter( 'pre_option_sermonmanager_theme_compatibility', 'sm_theme_compatibility_yes', 20 );
				}

				$content = wpfc_sermon_excerpt_v2( true );

				if ( $theme_draws_result ) {
					remove_filter( 'pre_option_sermonmanager_theme_compatibility', 'sm_theme_compatibility_yes', 20 );
				}
			} elseif ( is_singular() && is_main_query() ) {
				// Core has put its password form in $content; keep it, as our own template does.
				if ( post_password_required() ) {
					return $content;
				}

				$content = wpfc_sermon_single_v2( true );

				/*
				 * Append the editor body only when the description field holds
				 * something of its own. Where it is empty the sermon template
				 * has already rendered this same body as the description, via
				 * sm_get_sermon_description_raw(), so appending it here would
				 * show it twice. The same goes for a body that is a copy of
				 * the description, as Sermon Manager 2.30.0's "Sync Now" leaves,
				 * and for the summary this plugin saves there for search.
				 */
				$has_description = '' !== trim( (string) get_post_meta( get_the_ID(), 'sermon_description', true ) );

				if ( $has_description && '' !== trim( wp_strip_all_tags( $editor_content ) ) && ! sm_sermon_body_repeats_description() && ! sm_is_proven_sermon_summary( get_post()->post_content, get_post() ) ) {
					$content .= "\n" . '<div class="wpfc-sermon-editor-content">' . wp_kses_post( $editor_content ) . '</div>';
				}
			}
		}

		return $content;
	}

	add_filter( 'the_content', 'add_wpfc_sermon_content' );
	if ( ! SermonManager::getOption( 'disable_the_excerpt' ) ) {
		add_filter( 'the_excerpt', 'add_wpfc_sermon_content' );
	}
}

/**
 * Render sermon sorting/filtering.
 *
 * @param array $args Display options. See the 'sermon_sort_fields' shortcode for array items.
 *
 * @return string The HTML.
 *
 * @see   WPFC_Shortcodes->displaySermonSorting()
 *
 * @since 2.5.0 added $args
 */
function render_wpfc_sorting( $args = array() ) {
	// Action is not needed anymore, yay!
	// Left here so filters below have the argument value.
	$action = '';

	// Filters HTML fields data.
	$filters = apply_filters(
		'render_wpfc_sorting_filters',
		array(
			array(
				'className' => 'sortPreacher',
				'taxonomy'  => 'wpfc_preacher',
				'title'     => sm_get_taxonomy_field( 'wpfc_preacher', 'singular_name' ),
			),
			array(
				'className' => 'sortSeries',
				'taxonomy'  => 'wpfc_sermon_series',
				'title'     => __( 'Series', 'mattytap-sermons' ),
			),
			array(
				'className' => 'sortTopics',
				'taxonomy'  => 'wpfc_sermon_topics',
				'title'     => __( 'Topic', 'mattytap-sermons' ),
			),
			array(
				'className' => 'sortBooks',
				'taxonomy'  => 'wpfc_bible_book',
				'title'     => __( 'Book', 'mattytap-sermons' ),
			),
			array(
				'className' => 'sortServiceTypes',
				'taxonomy'  => 'wpfc_service_type',
				'title'     => sm_get_taxonomy_field( 'wpfc_service_type', 'singular_name' ),
			),
		)
	);

	$visibility_mapping = apply_filters(
		'render_wpfc_sorting_visibility_mapping',
		array(
			'wpfc_sermon_topics' => 'hide_topics',
			'wpfc_sermon_series' => 'hide_series',
			'wpfc_preacher'      => 'hide_preachers',
			'wpfc_bible_book'    => 'hide_books',
			'wpfc_service_type'  => 'hide_service_types',
			'wpfc_dates'         => 'hide_dates',
		)
	);

	// Save orig args for filters.
	$orig_args = $args;

	$default = array(
		'id'                  => 'wpfc_sermon_sorting',
		'classes'             => '',
		'series_filter'       => '',
		'service_type_filter' => '',
		'series'              => '',
		'preachers'           => '',
		'topics'              => '',
		'books'               => '',
		'visibility'          => 'suggest',
		'hide_topics'         => SermonManager::getOption( 'topic_filtering', 'yes' ) ? '' : 'yes',
		'hide_series'         => SermonManager::getOption( 'series_filtering', 'yes' ) ? '' : 'yes',
		'hide_preachers'      => SermonManager::getOption( 'preacher_filtering', 'yes' ) ? '' : 'yes',
		'hide_books'          => SermonManager::getOption( 'book_filtering', 'yes' ) ? '' : 'yes',
		'hide_service_types'  => SermonManager::getOption( 'service_type_filtering' ) ? '' : 'yes',
		'hide_dates'          => SermonManager::getOption( 'month_filtering' ) ? '' : 'yes',
		'hide_filters'        => ! SermonManager::getOption( 'hide_filters' ),
		'action'              => 'none',
	);
	$args    = $args + $default;

	// Populate the action field.
	switch ( $args['action'] ) {
		case 'home':
			$args['action'] = get_home_url();
			break;
		case 'site':
			$args['action'] = get_site_url();
			break;
		case 'none':
		default:
			if ( get_query_var( 'paged' ) === 0 ) {
				$args['action'] = '';
			} else {
				// A paged URL often has no query string; str_replace() deprecates a null search on PHP 8.1+.
				$pagenum_link   = get_pagenum_link();
				$pagenum_query  = wp_parse_url( $pagenum_link, PHP_URL_QUERY );
				$args['action'] = is_string( $pagenum_query ) ? str_replace( $pagenum_query, '', $pagenum_link ) : $pagenum_link;
			}
			break;
	}

	/**
	 * Allows to filter filtering args.
	 *
	 * @param array  $args               The args.
	 * @param array  $orig_args          The unmodified args.
	 * @param string $action             The form URL.
	 * @param array  $filters            Filters HTML form data. i.e. no idea.
	 * @param array  $visibility_mapping Taxonomy slug -> args parameter name
	 *
	 * @since 2.15.0 - add other args, except $args.
	 *
	 * @since 2.13.5
	 */
	$args = apply_filters( 'sm_render_wpfc_sorting_args', $args, $orig_args, $action, $filters, $visibility_mapping );

	$hide_filters = $args['hide_filters'];

	/**
	 * Allows to skip rendering of filtering completely.
	 *
	 * @param bool   $hide_filters       True to show, false to hide. Default as it is defined in settings.
	 * @param array  $args               The args.
	 * @param array  $orig_args          The unmodified args.
	 * @param string $action             The form URL.
	 * @param array  $filters            Filters HTML form data. i.e. no idea.
	 * @param array  $visibility_mapping Taxonomy slug -> args parameter name
	 *
	 * @since 2.13.5
	 * @since 2.15.0 - add other parameters, except $hide_filters.
	 */
	if ( apply_filters( 'sm_render_wpfc_sorting', $hide_filters, $args, $orig_args, $action, $filters, $visibility_mapping ) ) {
		$content = wpfc_get_partial(
			'content-sermon-filtering',
			array(
				'action'             => $action,
				'filters'            => $filters,
				'visibility_mapping' => $visibility_mapping,
				'args'               => $args,
			)
		);
	} else {
		$content = '';
	}

	/**
	 * Allows to filter the output of filter rendering.
	 *
	 * @param string $content            The original content.
	 * @param array  $args               The args.
	 * @param array  $orig_args          The unmodified args.
	 * @param string $action             The form URL.
	 * @param array  $filters            Filters HTML form data. i.e. no idea.
	 * @param array  $visibility_mapping Taxonomy slug -> args parameter name
	 *
	 * @since 2.15.0
	 */
	return apply_filters( 'render_wpfc_sorting_output', $content, $args, $orig_args, $action, $filters, $visibility_mapping );
}

/**
 * Echo sermon meta key content from inside a loop.
 *
 * @param string $meta_key The meta key name.
 * @param string $before   Content before key value.
 * @param string $after    Content after key value.
 */
function wpfc_sermon_meta( $meta_key = '', $before = '', $after = '' ) {
	echo wp_kses_post( $before ) . esc_html( get_wpfc_sermon_meta( $meta_key ) ) . wp_kses_post( $after );
}

/**
 * Return single sermon meta key content from inside a loop.
 *
 * @param string       $meta_key The meta key name.
 * @param WP_Post|null $post     The sermon post object.
 *
 * @return mixed|null The meta key content/null if it's blank.
 */
function get_wpfc_sermon_meta( $meta_key = '', $post = null ) {
	if ( null === $post ) {
		global $post;
	}

	// In block templates the global $post can be null; fall back to get_the_ID().
	$post_id = $post instanceof WP_Post ? $post->ID : get_the_ID();

	if ( ! $post_id ) {
		return null;
	}

	$data = get_post_meta( $post_id, $meta_key, true );
	if ( '' !== $data ) {
		return $data;
	}

	return null;
}

/**
 * Pass sermon content through WordPress functions, to render shortcodes, etc.
 *
 * @param string $meta_key Sermon meta key.
 * @param int    $post_id  Post ID.
 *
 * @return string The processed content
 */
function process_wysiwyg_output( $meta_key, $post_id = 0 ) {
	$post_id = $post_id ? $post_id : get_the_ID();

	return sm_process_wysiwyg_string( get_post_meta( $post_id, $meta_key, true ) );
}

/**
 * Runs the WYSIWYG output pipeline over a string.
 *
 * Holds what `process_wysiwyg_output()` has always done once the meta value has
 * been read, so the same pipeline can be applied to content that did not come
 * from a meta field. `process_wysiwyg_output()` keeps its signature and its
 * behaviour, and remains the entry point for callers that have a meta key.
 *
 * @param string $content The content to process.
 *
 * @return string The processed content.
 *
 * @since 3.4.6
 */
function sm_process_wysiwyg_string( $content ) {
	global $wp_embed;

	$content = $wp_embed->autoembed( $content );
	$content = $wp_embed->run_shortcode( $content );
	$content = wpautop( $content );
	$content = do_shortcode( $content );

	return $content;
}

/**
 * Render sermon description.
 *
 * @param string $before Content before description.
 * @param string $after  Content after description.
 * @param bool   $return True to return, false to echo (default).
 *
 * @return string The HTML, if $return is set to true
 */
function wpfc_sermon_description( $before = '', $after = '', $return = false ) {
	$description = sm_do_sermon_blocks( sm_get_sermon_description_raw( get_the_ID() ) );
	$output      = $before . wpautop( sm_process_wysiwyg_string( $description ) ) . $after;

	if ( ! $return ) {
		echo wp_kses( $output, sm_description_allowed_html() );
	}

	return $output;
}

/**
 * Finds the video ID in a YouTube link.
 *
 * Knows the watch, youtu.be, embed, live, Shorts and older /v/ forms, wherever the
 * ID sits among the other parameters.
 *
 * @param string $url The YouTube link.
 *
 * @return string The 11-character ID, or an empty string if the link hasn't got one.
 *
 * @since 3.8.8
 */
function sm_get_youtube_video_id( $url ) {
	$pattern = '~(?:youtu\.be/|youtube(?:-nocookie)?\.com/(?:(?:embed|live|shorts|v)/|watch/?\?(?:[^#]*&(?:amp;|#0?38;)?)?v=))([\w-]{11})(?![\w-])~i';

	if ( ! preg_match( $pattern, $url, $matches ) ) {
		return '';
	}

	// Playlist and channel embeds have a word of the same length where the ID would be.
	return in_array( $matches[1], array( 'videoseries', 'live_stream' ), true ) ? '' : $matches[1];
}

/**
 * Renders the video player.
 *
 * @param string   $url  The URL of the video file.
 * @param int|bool $seek Allows seeking to specific second in audio file. Pass an int to override auto detection or
 *                       false to disable auto detection.
 *
 * @return string Video player HTML.
 * @since 2.12.3 added $seek
 *
 * @since 2.11.0
 */
function wpfc_render_video( $url = '', $seek = true ) {
	if ( ! is_string( $url ) || trim( $url ) === '' ) {
		return '';
	}

	if ( strpos( $url, 'facebook.' ) !== false ) {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Legacy upstream script handle; drop-in compat with Sermon Manager.
		wp_enqueue_script( 'wpfc-sm-fb-player' );

		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );

		return '<div class="fb-video" data-href="' . esc_url( $url ) . '" data-width="' . ( isset( $query['width'] ) ? ( is_numeric( $query['width'] ) ? $query['width'] : '600' ) : '600' ) . '" data-allowfullscreen="' . ( isset( $query['fullscreen'] ) ? ( 'yes' === $query['width'] ? 'true' : 'false' ) : 'true' ) . '"></div>';
	}

	$player = strtolower( SermonManager::getOption( 'player' ) ?: 'plyr' );

	if ( strtolower( 'WordPress' ) === $player ) {
		$attr = array(
			'src'     => $url,
			'preload' => 'none',
		);

		$output = wp_video_shortcode( $attr );

		// A direct file at a URL with no extension WordPress recognises comes
		// back as a bare link, with no player. Fall back to the browser's own
		// player, which goes by the type the file is served with (#109).
		if ( ! is_string( $output ) || false === strpos( $output, '<video' ) ) {
			$player = 'none';
		}
	}

	if ( strtolower( 'WordPress' ) !== $player ) {
		$is_youtube_long  = strpos( strtolower( $url ), 'youtube.com' );
		$is_youtube_short = strpos( strtolower( $url ), 'youtu.be' );
		$is_youtube       = $is_youtube_long || $is_youtube_short;
		$is_vimeo         = strpos( strtolower( $url ), 'vimeo.com' );
		$extra_settings   = '';
		$output           = '';

		if ( is_numeric( $seek ) || true === $seek ) {
			if ( is_numeric( $seek ) ) {
				$seconds = $seek;
			} else {
				$seconds = wpfc_get_media_url_seconds( $url );
			}

			// Sanitation just in case.
			$extra_settings = 'data-plyr_seek=\'' . intval( $seconds ) . '\'';
		}

		// Read before the seek is removed, which can take the ID with it.
		$youtube_id = $is_youtube ? sm_get_youtube_video_id( $url ) : '';

		// Remove seek from URL.
		$url = preg_replace( '/(\?|#|&)t.*$/', '', $url );

		if ( 'plyr' === $player && ( $is_youtube || $is_vimeo ) ) {
			// Plyr can't read every form of YouTube link, live and Shorts links among
			// them, so give it the one form it always can (#66).
			$embed_url = $youtube_id ? 'https://www.youtube.com/watch?v=' . $youtube_id : $url;

			$output .= '<div data-plyr-provider="' . ( $is_youtube ? 'youtube' : 'vimeo' ) . '" data-plyr-embed-id="' . esc_url( $embed_url ) . '" class="plyr__video-embed wpfc-sermon-video-player video-' . ( $is_youtube ? 'youtube' : 'vimeo' ) . ( 'mediaelement' === $player ? 'mejs__player' : '' ) . '" ' . $extra_settings . '></div>';
		} else {
			// Browser HTML5 has no script player, and a YouTube or Vimeo link
			// is a web page that no video tag can play. Use WordPress's own
			// embed for those, the provider's plain player, cached as for an
			// embed in post content (#109).
			$embed = false;
			if ( 'none' === $player && ( $is_youtube || $is_vimeo ) && isset( $GLOBALS['wp_embed'] ) ) {
				$embed = $GLOBALS['wp_embed']->shortcode( array(), $url );
				if ( ! is_string( $embed ) || false === strpos( $embed, '<iframe' ) ) {
					$embed = false;
				}
			}

			if ( $embed ) {
				$output .= '<div class="wpfc-sermon-video-player video-' . ( $is_youtube ? 'youtube' : 'vimeo' ) . '">' . $embed . '</div>';
			} else {
				$output .= '<video controls preload="metadata" class="wpfc-sermon-video-player ' . ( 'mediaelement' === $player ? 'mejs__player' : '' ) . '" ' . $extra_settings . '>';
				$output .= '<source src="' . esc_url( $url ) . '">';
				$output .= '</video>';
			}
		}
	}

	/**
	 * Allows changing of the video player to any HTML.
	 *
	 * @param string $output Video player HTML.
	 * @param string $url    Video source URL.
	 */
	return apply_filters( 'sm_video_player', $output, $url );
}

/**
 * Renders the audio player.
 *
 * @param int|string $source The ID of the sermon, or alternatively, the URL or the attachment ID of the audio file.
 * @param int        $seek   Seek to specific second in audio file.
 *
 * @return string|false Audio player HTML or false if sermon has no audio.
 * @since 2.15.15 The sermon can be used as first parameter
 *
 * @since 2.12.3 added $seek
 */
function wpfc_render_audio( $source = '', $seek = null ) {
	// For later filtering.
	$source_orig = $source;

	// Check if it's a sermon or attachment ID.
	if ( is_numeric( $source ) ) {
		$object = get_post( $source );

		if ( ! $object ) {
			return false;
		}

		switch ( $object->post_type ) {
			case 'wpfc_sermon':
				$sermon_audio_id     = get_wpfc_sermon_meta( 'sermon_audio_id' );
				$sermon_audio_url    = get_wpfc_sermon_meta( 'sermon_audio' );
				$sermon_audio_url_wp = $sermon_audio_id ? wp_get_attachment_url( intval( $sermon_audio_id ) ) : false;

				$source = $sermon_audio_id && $sermon_audio_url_wp ? $sermon_audio_url_wp : $sermon_audio_url;
				break;
			case 'attachment':
				$source = wp_get_attachment_url( $object->ID );
				break;
		}
	}

	// Check if set.
	if ( ! $source ) {
		return false;
	}

	// Get the current player.
	$player = strtolower( SermonManager::getOption( 'player' ) ?: 'plyr' );

	switch ( strtolower( $player ) ) {
		case 'wordpress': // phpcs:ignore
			$attr = array(
				'src'     => $source,
				'preload' => 'none',
			);

			$output = wp_audio_shortcode( $attr );
			break;
		default:
			$extra_settings = '';

			if ( is_numeric( $seek ) ) {
				// Sanitation just in case.
				$extra_settings = 'data-plyr_seek=\'' . intval( $seek ) . '\'';
			}

			$output = '';

			$output .= '<audio controls preload="metadata" class="wpfc-sermon-player ' . ( 'mediaelement' === $player ? 'mejs__player' : '' ) . '" ' . $extra_settings . '>';
			$output .= '<source src="' . esc_url( $source ) . '" type="audio/mp3">';
			$output .= '</audio>';

			break;
	}

	/**
	 * Allows changing of the audio player to any HTML.
	 *
	 * @param string     $output      Audio player HTML.
	 * @param string     $source      Audio source URL.
	 * @param int|string $source_orig The original source parameter.
	 *
	 * @since 2.15.15 Added $source_orig.
	 */
	return apply_filters( 'sm_audio_player', $output, $source, $source_orig );
}

/**
 * Render sermon attachments HTML.
 *
 * @return string
 */
function wpfc_sermon_attachments() {
	if ( ! get_wpfc_sermon_meta( 'sermon_notes' ) && ! get_wpfc_sermon_meta( 'sermon_bulletin' ) && ! get_wpfc_sermon_meta( 'sermon_notes_multiple' ) && ! get_wpfc_sermon_meta( 'sermon_bulletin_multiple' ) ) {
		return '';
	}

	$output = wpfc_get_partial( 'content-sermon-attachments' );

	/**
	 * Allows to filter the output of sermon attachments HTML.
	 *
	 * @param string $output The HTML.
	 *
	 * @since 2.11.3
	 */
	return apply_filters( 'sm_attachments_html', $output );
}

/**
 * Renders updates single sermon view.
 *
 * @param bool    $return True to return output, false to echo (default).
 * @param WP_Post $post   WP_Post instance of the sermon.
 *
 * @return string The HTML if $return is set to true.
 */
function wpfc_sermon_single_v2( $return = false, $post = null ) {
	if ( null === $post ) {
		global $post;
	} else {
		// Save global $post value for later restoration. Just in case.
		$new_post = $post;
		$old_post = $GLOBALS['post'];
		$post     = $new_post;
	}

	// Get the partial.
	$output = wpfc_get_partial( 'content-sermon-single' );

	/**
	 * Allows you to modify the sermon HTML on single sermon pages.
	 *
	 * @param string  $output The HTML that will be outputted.
	 * @param WP_Post $post   The sermon.
	 *
	 * @since 2.12.0
	 */
	$output = apply_filters( 'wpfc_sermon_single_v2', $output, $post );

	// Restore the global $post value. Just in case.
	$GLOBALS['post'] = ! empty( $GLOBALS['post'] ) ? ! empty( $old_post ) ? $old_post : $post : null;

	if ( ! $return ) {
		echo $output; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $output is the content-sermon-single partial with audio/video player markup; per-site escapers applied inside the partial. wp_kses_post would strip iframes.
	}

	return $output;
}

/**
 * Renders updated archive sermon view.
 *
 * @param bool  $return True to return output, false to echo (default).
 * @param array $args   Passed from shortcode.
 *
 * @return string The HTML if $return is set to true.
 */
function wpfc_sermon_excerpt_v2( $return = false, $args = array() ) {
	global $post;

	$args += array(
		'image_size' => 'post-thumbnail',
	);

	// Get the partial.
	$output = wpfc_get_partial( 'content-sermon-archive', $args );

	/**
	 * Allows you to modify the sermon HTML on archive pages.
	 *
	 * @param string  $output The HTML that will be outputted.
	 * @param WP_Post $post   The sermon.
	 * @param array   $args   Rendering arguments. Passed from shortcode.
	 *
	 * @since 2.12.0
	 */
	$output = apply_filters( 'wpfc_sermon_excerpt_v2', $output, $post, $args );

	if ( ! $return ) {
		echo wp_kses_post( sm_get_month_heading( $post, $args ) );
		echo $output; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $output is the content-sermon-archive partial with audio player markup; per-site escapers applied inside the partial. wp_kses_post would strip player tags.
	}

	return $output;
}

/**
 * Build <option> fields for <select> element.
 *
 * @param string $taxonomy Taxonomy name.
 * @param string $default  Force a default value regardless the query var.
 *
 * @return string HTML <option> fields
 *
 * @since 2.5.0 added $default
 */
function wpfc_get_term_dropdown( $taxonomy, $default = '' ) {
	// Reset var.
	$html = '';

	$terms = get_terms(
		array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false, // todo: add option to disable/enable this globally.
		)
	);

	if ( 'wpfc_bible_book' === $taxonomy && SermonManager::getOption( 'sort_bible_books', true ) ) {
		// Book order.
		$books = array(
			'Genesis',
			'Exodus',
			'Leviticus',
			'Numbers',
			'Deuteronomy',
			'Joshua',
			'Judges',
			'Ruth',
			'1 Samuel',
			'2 Samuel',
			'1 Kings',
			'2 Kings',
			'1 Chronicles',
			'2 Chronicles',
			'Ezra',
			'Nehemiah',
			'Esther',
			'Job',
			'Psalms',
			'Proverbs',
			'Ecclesiastes',
			'Song of Songs',
			'Isaiah',
			'Jeremiah',
			'Lamentations',
			'Ezekiel',
			'Daniel',
			'Hosea',
			'Joel',
			'Amos',
			'Obadiah',
			'Jonah',
			'Micah',
			'Nahum',
			'Habakkuk',
			'Zephaniah',
			'Haggai',
			'Zechariah',
			'Malachi',
			'Matthew',
			'Mark',
			'Luke',
			'John',
			'Acts',
			'Romans',
			'1 Corinthians',
			'2 Corinthians',
			'Galatians',
			'Ephesians',
			'Philippians',
			'Colossians',
			'1 Thessalonians',
			'2 Thessalonians',
			'1 Timothy',
			'2 Timothy',
			'Titus',
			'Philemon',
			'Hebrews',
			'James',
			'1 Peter',
			'2 Peter',
			'1 John',
			'2 John',
			'3 John',
			'Jude',
			'Revelation',
			'Topical',
		);

		$ordered_terms   = array();
		$unordered_terms = array();

		// Assign every book a number.
		foreach ( $terms as $term ) {
			if ( array_search( $term->name, $books ) !== false ) {
				$ordered_terms[ array_search( $term->name, $books ) ] = $term;
			} else {
				$unordered_terms[] = $term;
			}
		}

		// Order the numbers (books).
		ksort( $ordered_terms );

		$terms = array_merge( $ordered_terms, $unordered_terms );
	}

	$current_slug = get_query_var( $taxonomy ) ?: ( isset( $_GET[ $taxonomy ] ) ? $_GET[ $taxonomy ] : '' );

	foreach ( $terms as $term ) {
		$html .= '<option value="' . $term->slug . '" ' . ( ( '' === $default ? $current_slug === $term->slug : $default === $term->slug ) ? 'selected' : '' ) . '>' . $term->name . '</option>';
	}

	/**
	 * Allows you to filter the dropdown options (HTML).
	 *
	 * @var string $html         The existing HTML.
	 * @var array  $taxonomy     The taxonomy that is being used.
	 * @var string $default      The forced default value. See function PHPDoc.
	 * @var array  $terms        The array of terms, books will already be ordered.
	 * @var string $current_slug The term that is being requested.
	 *
	 * @since 2.15.12
	 */
	return apply_filters( 'wpfc_get_term_dropdown', $html, $taxonomy, $default, $terms, $current_slug );
}

/**
 * Build <option> fields for the preached-month <select>.
 *
 * Lists only the months that actually have published sermons (from the
 * `sermon_date` meta), newest first, each labelled "March 2023".
 *
 * @param string $selected Currently selected 'Y-m' value. Defaults to the
 *                         value from the current request.
 *
 * @return string HTML <option> fields.
 *
 * @since 3.2.0
 */
function wpfc_get_month_dropdown( $selected = '' ) {
	if ( '' === $selected ) {
		$current  = sm_get_filter_month();
		$selected = $current ? $current['ym'] : '';
	}

	$html = '';

	foreach ( sm_get_sermon_months() as $ym ) {
		$label = sm_get_sermon_month_label( $ym );

		if ( '' === $label ) {
			continue;
		}

		$html .= '<option value="' . esc_attr( $ym ) . '"' . selected( $selected, $ym, false ) . '>' . esc_html( $label ) . '</option>';
	}

	/**
	 * Allows you to filter the preached-month dropdown options (HTML).
	 *
	 * @param string $html     The existing options HTML.
	 * @param string $selected The selected 'Y-m' value.
	 *
	 * @since 3.2.0
	 */
	return apply_filters( 'wpfc_get_month_dropdown', $html, $selected );
}

/**
 * Whether sermons should be grouped under month headings in the current context.
 *
 * Enabled by the "Group sermons by month" display setting or a
 * group_by_month="yes" shortcode attribute, and only when sermons are ordered
 * by preached date (headings would be meaningless in any other order).
 *
 * @param array $args Rendering args. For the shortcode, 'orderby' is already
 *                    resolved ('meta_value_num' means preached date).
 *
 * @return bool
 *
 * @since 3.2.0
 */
function sm_group_by_month_enabled( $args = array() ) {
	if ( isset( $args['group_by_month'] ) && '' !== $args['group_by_month'] ) {
		$enabled = in_array( $args['group_by_month'], array( 'yes', '1', 1, true ), true );
	} else {
		$enabled = 'yes' === SermonManager::getOption( 'archive_group_by_month', 'no' );
	}

	if ( ! $enabled ) {
		return false;
	}

	if ( isset( $args['orderby'] ) && '' !== $args['orderby'] ) {
		return 'meta_value_num' === $args['orderby'];
	}

	return 'date_preached' === SermonManager::getOption( 'archive_orderby', 'date_preached' );
}

/**
 * Reset the month-grouping tracker at the start of a sermon loop.
 *
 * Hooked to loop_start so each archive or shortcode run starts a fresh sequence
 * of headings. Non-sermon loops are ignored so an unrelated query cannot split
 * a run in two.
 *
 * @param WP_Query|null $query The query starting its loop.
 *
 * @since 3.2.0
 */
function sm_reset_month_grouping( $query = null ) {
	if ( $query instanceof WP_Query ) {
		$post_type = $query->get( 'post_type' );
		$is_sermon = ( 'wpfc_sermon' === $post_type )
			|| ( is_array( $post_type ) && in_array( 'wpfc_sermon', $post_type, true ) )
			|| $query->is_post_type_archive( 'wpfc_sermon' )
			|| $query->is_tax( sm_get_taxonomies() );

		if ( ! $is_sermon ) {
			return;
		}
	}

	$GLOBALS['sm_grouping_last_month'] = null;
}

add_action( 'loop_start', 'sm_reset_month_grouping' );

/**
 * Month heading HTML for a sermon, when grouping is on and the month has changed.
 *
 * Returns '' when grouping is off, when this sermon shares the previous one's
 * preached month, or when no preached date is set. The month is read from the
 * displayed preached date so a heading always matches the dates on the cards
 * beneath it.
 *
 * @param int|WP_Post|null $post The sermon. Default current post.
 * @param array            $args Rendering args (shortcode context).
 *
 * @return string
 *
 * @since 3.2.0
 */
function sm_get_month_heading( $post = null, $args = array() ) {
	if ( ! sm_group_by_month_enabled( $args ) ) {
		return '';
	}

	$key = sm_get_the_date( 'Y-m', $post );
	if ( ! $key ) {
		return '';
	}

	if ( isset( $GLOBALS['sm_grouping_last_month'] ) && $GLOBALS['sm_grouping_last_month'] === $key ) {
		return '';
	}

	$GLOBALS['sm_grouping_last_month'] = $key;

	$label   = sm_get_the_date( 'F Y', $post );
	$heading = '<h2 class="wpfc-sermon-month-heading">' . esc_html( $label ) . '</h2>';

	/**
	 * Filters the month grouping heading HTML.
	 *
	 * @param string           $heading The heading HTML.
	 * @param string           $label   The localised "F Y" label.
	 * @param int|WP_Post|null $post    The sermon.
	 *
	 * @since 3.2.0
	 */
	return apply_filters( 'sm_month_heading', $heading, $label, $post );
}

/**
 * Allows user to override the partial file for rendering by placing it in either:
 * - `/wp-contents/themes/<theme_name>/partials/<partial_name>.php`
 * - `/wp-contents/themes/<theme_name>/template-parts/<partial_name>.php`
 * - `/wp-contents/themes/<theme_name>/<partial_name>.php`
 *
 * @param string $name File name of the partial file to load. Can include `.php`, but not required.
 * @param array  $args Array of variable => content, to use in the partial.
 *
 * @return string The contents of the partial.
 *
 * @since 2.13.0
 */
function wpfc_get_partial( $name = '', $args = array() ) {
	if ( '' === $name ) {
		$content = '';
	} else {
		$partial                      = null;
		$GLOBALS['wpfc_partial_args'] = $args;

		if ( false === strpos( $name, '.php' ) ) {
			$name .= '.php';
		}

		foreach (
			array(
				'partials/',
				'template-parts/',
				'',
			) as $path
		) {
			$partial = locate_template( $path . $name );

			if ( $partial ) {
				break;
			}
		}

		if ( SM_OB_ENABLED ) {
			ob_start();

			if ( $partial ) {
				load_template( $partial, false );
			} else {
				if ( file_exists( SM_PATH . 'views/partials/' . $name ) ) {
					load_template( SM_PATH . 'views/partials/' . $name, false );
				} elseif ( current_user_can( 'manage_options' ) || ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ) {
					echo '<p><b>Mattytap Sermons</b>: Failed loading partial "<i>' . esc_html( str_replace( '.php', '', $name ) ) . '</i>", file does not exist.</p>';
				}
			}

			$content = ob_get_clean();
		} else {
			$content = '';
		}
	}

	/**
	 * Allows to filter the partial content.
	 *
	 * @param string $content The partial content.
	 * @param string $name    The partial file name.
	 *
	 * @since 2.13.0
	 */
	return apply_filters( 'wpfc_get_partial', $content, $name );
}

/**
 * Renders a partial straight to output, without capturing it into a string.
 *
 * Companion to {@see wpfc_get_partial()}, which buffers the partial and returns
 * it so the caller can pass it through wp_kses(). That capture-then-filter
 * pattern is wrong for a self-escaping partial that prints an inline <script>:
 * `content-sermon-wrapper-start` emits the Uncode theme init call via
 * wp_print_inline_script_tag(), and a blanket wp_kses() at the call site strips
 * it (see #45). Every value such a partial outputs is already escaped at its own
 * echo, so rendering it directly is fully escaped without a second filter and
 * without suppressing an escaping warning.
 *
 * The theme-override resolution mirrors wpfc_get_partial() exactly.
 *
 * @param string $name File name of the partial file to load. Can include `.php`, but not required.
 * @param array  $args Array of variable => content, to use in the partial.
 *
 * @since 3.1.5
 */
function wpfc_print_partial( $name = '', $args = array() ) {
	if ( '' === $name ) {
		return;
	}

	$GLOBALS['wpfc_partial_args'] = $args;

	if ( false === strpos( $name, '.php' ) ) {
		$name .= '.php';
	}

	$partial = null;

	foreach (
		array(
			'partials/',
			'template-parts/',
			'',
		) as $path
	) {
		$partial = locate_template( $path . $name );

		if ( $partial ) {
			break;
		}
	}

	if ( $partial ) {
		load_template( $partial, false );
	} elseif ( file_exists( SM_PATH . 'views/partials/' . $name ) ) {
		load_template( SM_PATH . 'views/partials/' . $name, false );
	} elseif ( current_user_can( 'manage_options' ) || ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ) {
		echo '<p><b>Mattytap Sermons</b>: Failed loading partial "<i>' . esc_html( str_replace( '.php', '', $name ) ) . '</i>", file does not exist.</p>';
	}
}

/**
 * Returns SM template path.
 *
 * @param string $template The template.
 *
 * @return string The template path.
 *
 * @since 2.13.4
 */
function sm_get_views_path( $template = '' ) {
	$force_views = SermonManager::getOption( 'force_layouts' );

	if ( is_singular( 'wpfc_sermon' ) ) {
		$default_file = 'single-wpfc_sermon.php';
	} elseif ( is_tax( get_object_taxonomies( 'wpfc_sermon' ) ) ) {
		$term = get_queried_object();

		if ( is_tax(
			array(
				'wpfc_preacher',
				'wpfc_sermon_series',
				'wpfc_sermon_topics',
				'wpfc_bible_book',
				'wpfc_service_type',
			)
		) ) {
			$default_file = 'taxonomy-' . $term->taxonomy . '.php';

			if ( ! file_exists( get_stylesheet_directory() . '/' . $default_file ) && ! $force_views ) {
				$default_file = 'archive-wpfc_sermon.php';
			}
		} else {
			$default_file = 'archive-wpfc_sermon.php';
		}
	} elseif ( is_post_type_archive( 'wpfc_sermon' ) ) {
		$default_file = 'archive-wpfc_sermon.php';
	} else {
		$default_file = '';
	}

	if ( $default_file ) {
		if ( file_exists( get_stylesheet_directory() . '/' . $default_file ) && ! $force_views ) {
			return get_stylesheet_directory() . '/' . $default_file;
		}

		return SM_PATH . 'views/' . $default_file;
	}

	return $template;
}

/**
 * Renders the pagination in views files.
 *
 * @since 2.15.14
 */
function sm_pagination() {
	if ( SermonManager::getOption( 'use_prev_next_pagination' ) ) {
		posts_nav_link();
	} else {
		if ( function_exists( 'wp_pagenavi' ) ) :
			wp_pagenavi();
		elseif ( function_exists( 'oceanwp_pagination' ) ) :
			oceanwp_pagination();
		elseif ( function_exists( 'pagination' ) ) :
			pagination();
		elseif ( function_exists( 'mfn_pagination' ) ) :
			echo mfn_pagination(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 3rd-party theme (BeTheme) pagination function returning navigation HTML.
		elseif ( function_exists( 'presscore_complex_pagination' ) ) :
			presscore_complex_pagination( $GLOBALS['wp_query'] );
		elseif ( function_exists( 'cro_paging' ) ) :
			cro_paging();
		elseif ( function_exists( 'twentynineteen_the_posts_navigation' ) ) :
			twentynineteen_the_posts_navigation();
		elseif ( function_exists( 'exodoswp_pagination' ) ) :
			echo '<div class="modeltheme-pagination-holder col-md-12"><div class="modeltheme-pagination pagination">';
			exodoswp_pagination();
			echo '</div></div>';
		else :
			the_posts_pagination();
		endif;
	}
}
