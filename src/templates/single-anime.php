<?php
/**
 * Template single anime dari plugin Autonime.
 * Header & footer tetap dari tema.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
get_header();
while ( have_posts() ) {
	the_post();
	echo \PXA\Application\SinglePage::render( get_the_ID() ); // phpcs:ignore
}
get_footer();
