<?php
/**
 * Custom template functions for the Nexus Commerce theme.
 *
 * Called directly by template files (e.g. nxc_the_posts_navigation() in index.php).
 *
 * @package Nexus_Commerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

if ( ! function_exists( 'nxc_the_posts_navigation' ) ) :
	/**
	 * Prints HTML with the previous/next posts navigation for index and archive views.
	 */
	function nxc_the_posts_navigation() {
		the_posts_pagination(
			array(
				'prev_text' => esc_html__( 'Previous', 'nexus-commerce' ),
				'next_text' => esc_html__( 'Next', 'nexus-commerce' ),
			)
		);
	}
endif;