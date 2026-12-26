<?php // phpcs:ignore
/**
 * Template used for displaying single pages
 *
 * @package SM/Views
 */

defined( 'ABSPATH' ) or die;

get_header(); ?>

<?php wpfc_print_partial( 'content-sermon-wrapper-start' ); ?>

<?php

echo wp_kses_post( apply_filters( 'single-wpfc_sermon-before-sermons', '' ) );

while ( have_posts() ) :
	global $post;
	the_post();

	if ( ! post_password_required( $post ) ) {
		wpfc_sermon_single_v2(); // You can edit the content of this function in `partials/content-sermon-single.php`.
	} else {
		echo wp_kses( get_the_password_form( $post ), sm_template_allowed_html() );
	}

	if ( comments_open() || get_comments_number() ) :
		if ( ! apply_filters( 'single-wpfc_sermon-disable-comments', false ) ) {
			// Separated by type, as the themes' own templates ask; Hueman and Customizr need it (#97).
			comments_template( '', true );
		}
	endif;
endwhile;

echo wp_kses_post( apply_filters( 'single-wpfc_sermon-after-sermons', '' ) );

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
