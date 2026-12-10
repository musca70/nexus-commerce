<?php
/**
 * Custom header implementation for the Nexus Commerce theme.
 *
 * Defines the callbacks registered by the `custom-header` theme support in
 * inc/setup.php (nxc_header_style, nxc_admin_header_style, nxc_admin_header_image).
 * WordPress hooks `wp-head-callback` to wp_head automatically, so this file
 * MUST be loaded or every front-end request fatals.
 *
 * @package Nexus_Commerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

if ( ! function_exists( 'nxc_header_style' ) ) :
	/**
	 * Prints the inline styles for the custom header (text color / hidden text)
	 * in the front-end head.
	 */
	function nxc_header_style() {
		$header_image = get_header_image();
		$text_color   = get_header_textcolor();

		// If no custom options are set, bail early.
		if ( empty( $header_image ) && $text_color === get_theme_support( 'custom-header', 'default-text-color' ) ) {
			return;
		}

		// If we get this far, we have custom styles. Let's do this.
		?>
		<style id="nxc-header-css" type="text/css">
			<?php
			// Has the text been hidden?
			if ( ! display_header_text() ) :
				?>
				.site-title,
				.site-title a,
				.site-description {
					position: absolute;
					clip: rect(1px, 1px, 1px, 1px);
				}
				<?php
				// If the user has set a custom color for the text use that.
			else :
				?>
				.site-title a,
				.site-description {
					color: #<?php echo esc_html( $text_color ); ?>;
				}
				<?php
			endif;
			?>
		</style>
		<?php
	}
endif;

if ( ! function_exists( 'nxc_admin_header_style' ) ) :
	/**
	 * Prints the styles for the custom header preview in wp-admin.
	 */
	function nxc_admin_header_style() {
		?>
		<style id="nxc-admin-header-css" type="text/css">
			.appearance_page_custom-header #headimg {
				border: none;
			}

			#headimg {
				overflow: hidden;
			}

			#headimg h1,
			#headimg p {
				margin: 0;
			}

			#headimg h1 {
				text-decoration: none;
			}

			#headimg h1 a {
				text-decoration: none;
			}

			#headimg p {
				margin-top: 4px;
			}
		</style>
		<?php
	}
endif;

if ( ! function_exists( 'nxc_admin_header_image' ) ) :
	/**
	 * Outputs the markup for the custom header preview in wp-admin.
	 */
	function nxc_admin_header_image() {
		$text_color = get_header_textcolor();

		if ( display_header_text() ) {
			$style = sprintf( 'color: #%1$s;', esc_attr( $text_color ) );
		} else {
			$style = 'position:absolute;clip:rect(1px, 1px, 1px, 1px);';
		}
		?>
		<div id="headimg">
			<h1 class="displaying-header-text">
				<a id="name" style="<?php echo esc_attr( $style ); ?>" tabindex="-1" href="<?php echo esc_url( home_url( '/' ) ); ?>">
					<?php bloginfo( 'name' ); ?>
				</a>
			</h1>
			<p class="displaying-header-text" style="<?php echo esc_attr( $style ); ?>">
				<?php bloginfo( 'description' ); ?>
			</p>
		</div>
		<?php
	}
endif;