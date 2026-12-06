<?php
/**
 * Plugin Name:       Verbs Author Box
 * Description:       Displays the assigned writer's public WordPress profile below each blog post.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Some Tech Work
 * Author URI:        https://sometech.work/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       verbs-author-box
 *
 * @package VerbsAuthorBox
 */

namespace Verbs\AuthorBox;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Load the box styles on individual posts.
 */
function enqueue_styles() {
	if ( is_singular( 'post' ) ) {
		wp_enqueue_style( 'verbs-author-box', plugins_url( 'author-box.css', __FILE__ ), array(), '1.0.0' );
	}
}

/**
 * Append the author's public profile to the main post content.
 *
 * @param string $content The rendered content of the post.
 * @return string The content with an author box when applicable.
 */
function append_author_box( $content ) {
	if ( ! is_singular( 'post' ) || is_feed() || ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}

	$post = get_post();
	if ( ! $post || get_queried_object_id() !== (int) $post->ID || post_password_required( $post ) ) {
		return $content;
	}

	// Respect an existing box supplied by Verbs or the goals.ac WordPress connector.
	if ( false !== strpos( $content, 'verbs-author-box' ) || false !== strpos( $content, 'class="goals-ac-author"' ) ) {
		return $content;
	}

	$author = get_userdata( (int) $post->post_author );
	if ( ! $author || '' === trim( $author->display_name ) ) {
		return $content;
	}

	$heading = __( 'About the author', 'verbs-author-box' );
	$bio     = trim( wp_strip_all_tags( (string) $author->description ) );
	$box     = '<aside class="verbs-author-box" aria-label="' . esc_attr( $heading ) . '">';
	$box    .= '<h2>' . esc_html( $heading ) . '</h2>';
	$box    .= '<p class="verbs-author-box__name"><a href="' . esc_url( get_author_posts_url( $author->ID ) ) . '" rel="author">';
	$box    .= esc_html( $author->display_name ) . '</a></p>';

	if ( '' !== $bio ) {
		$box .= '<p class="verbs-author-box__bio">' . nl2br( esc_html( $bio ) ) . '</p>';
	}

	return $content . $box . '</aside>';
}

add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\\enqueue_styles' );
add_filter( 'the_content', __NAMESPACE__ . '\\append_author_box', 30 );
