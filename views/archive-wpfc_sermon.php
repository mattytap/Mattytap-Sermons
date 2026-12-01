<?php // phpcs:ignore
/**
 * Template used for displaying archive pages
 *
 * @package SM/Views
 */

defined( 'ABSPATH' ) or die;

get_header(); ?>

<?php wpfc_print_partial( 'content-sermon-wrapper-start' ); ?>

<?php
sm_print_template_html( render_wpfc_sorting() );

if ( have_posts() ) :

	echo wp_kses_post( apply_filters( 'archive-wpfc_sermon-before-sermons', '' ) );

	while ( have_posts() ) :
		the_post();
		wpfc_sermon_excerpt_v2(); // You can edit the content of this function in `partials/content-sermon-archive.php`.
	endwhile;

	echo wp_kses_post( apply_filters( 'archive-wpfc_sermon-after-sermons', '' ) );

	echo '<div class="sm-pagination ast-pagination">';
	sm_pagination();
	echo '</div>';
else :
	echo esc_html__( 'Sorry, but there aren\'t any posts matching your query.', 'mattytap-sermons' );
endif;
?>

<?php
if ( has_filter( 'wpfc_get_partial' ) ) {
	// Filtered markup belongs to whoever filtered it, so it keeps its escaping.
	sm_print_template_html( wpfc_get_partial( 'content-sermon-wrapper-end' ) );
} else {
	// Printed as is, like the wrapper start: kses would strip the theme's sidebar forms and scripts (#86).
	wpfc_print_partial( 'content-sermon-wrapper-end' );
}
?>

<?php
get_footer();
