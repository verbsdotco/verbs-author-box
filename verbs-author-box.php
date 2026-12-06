<?php
/**
 * Plugin Name:       Verbs Author Box
 * Description:       Displays the assigned writer's public WordPress profile below each blog post.
 * Version:           1.1.0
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
		wp_enqueue_style( 'verbs-author-box', plugins_url( 'author-box.css', __FILE__ ), array(), '1.1.0' );
	}
}

/**
 * Load the Media Library picker on the two user profile screens.
 *
 * @param string $hook The current admin page.
 */
function enqueue_profile_script( $hook ) {
	if ( ! in_array( $hook, array( 'profile.php', 'user-edit.php' ), true ) || ! current_user_can( 'upload_files' ) ) {
		return;
	}

	wp_enqueue_media();
	wp_enqueue_script( 'verbs-author-box-profile', plugins_url( 'author-box-profile.js', __FILE__ ), array( 'jquery', 'media-editor' ), '1.1.0', true );
	wp_localize_script(
		'verbs-author-box-profile',
		'verbsAuthorBoxProfile',
		array(
			'title'  => __( 'Choose an author portrait', 'verbs-author-box' ),
			'button' => __( 'Use this portrait', 'verbs-author-box' ),
		)
	);
}

/**
 * Get the portrait attachment for this author on the current site.
 *
 * @param int $user_id The author ID.
 * @return int The image attachment ID, or zero.
 */
function get_portrait_id( $user_id ) {
	$attachment_id = (int) get_user_option( 'verbs_author_box_portrait', $user_id );

	return $attachment_id > 0 && wp_attachment_is_image( $attachment_id ) ? $attachment_id : 0;
}

/**
 * Add an optional portrait picker to the author's user profile.
 *
 * @param \WP_User $user The user being edited.
 */
function render_portrait_field( $user ) {
	if ( ! current_user_can( 'edit_user', $user->ID ) || ! current_user_can( 'upload_files' ) ) {
		return;
	}

	$attachment_id = get_portrait_id( $user->ID );
	$preview_url   = $attachment_id ? wp_get_attachment_image_url( $attachment_id, 'thumbnail' ) : '';
	?>
	<h2><?php esc_html_e( 'Verbs Author Box', 'verbs-author-box' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Author portrait', 'verbs-author-box' ); ?></th>
			<td id="verbs-author-box-portrait">
				<?php wp_nonce_field( 'verbs_author_box_portrait_' . $user->ID, 'verbs_author_box_portrait_nonce', false ); ?>
				<input type="hidden" name="verbs_author_box_portrait" value="<?php echo esc_attr( (string) $attachment_id ); ?>">
				<p><img width="96" height="96" alt="" <?php if ( $preview_url ) : ?>src="<?php echo esc_url( $preview_url ); ?>"<?php else : ?>hidden<?php endif; ?>></p>
				<button type="button" class="button" data-choose-portrait><?php esc_html_e( 'Choose portrait', 'verbs-author-box' ); ?></button>
				<button type="button" class="button" data-remove-portrait <?php if ( ! $attachment_id ) { echo 'hidden'; } ?>><?php esc_html_e( 'Remove portrait', 'verbs-author-box' ); ?></button>
				<p class="description"><?php esc_html_e( 'Choose a square portrait from this site’s Media Library. The photo is public on posts by this author.', 'verbs-author-box' ); ?></p>
			</td>
		</tr>
	</table>
	<?php
}

/**
 * Save the selected image on the current site after a profile update.
 *
 * @param int $user_id The user being edited.
 */
function save_portrait( $user_id ) {
	if ( ! current_user_can( 'edit_user', $user_id ) || ! current_user_can( 'upload_files' ) ) {
		return;
	}

	if ( ! isset( $_POST['verbs_author_box_portrait_nonce'], $_POST['verbs_author_box_portrait'] ) ||
		! is_string( $_POST['verbs_author_box_portrait_nonce'] ) ||
		! is_string( $_POST['verbs_author_box_portrait'] ) ||
		! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['verbs_author_box_portrait_nonce'] ) ), 'verbs_author_box_portrait_' . $user_id ) ) {
		return;
	}

	$submitted_id = sanitize_text_field( wp_unslash( $_POST['verbs_author_box_portrait'] ) );
	if ( '0' === $submitted_id ) {
		delete_user_option( $user_id, 'verbs_author_box_portrait' );
		return;
	}

	if ( preg_match( '/^[1-9][0-9]*$/D', $submitted_id ) && wp_attachment_is_image( (int) $submitted_id ) ) {
		update_user_option( $user_id, 'verbs_author_box_portrait', (int) $submitted_id );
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
	$photo   = '';
	$image   = get_portrait_id( $author->ID );

	if ( $image ) {
		$photo = wp_get_attachment_image(
			$image,
			'thumbnail',
			false,
			array(
				'class' => 'verbs-author-box__portrait',
				/* translators: %s: The author's display name. */
				'alt'   => sprintf( __( 'Portrait of %s', 'verbs-author-box' ), $author->display_name ),
			)
		);
	}

	$box     = '<aside class="verbs-author-box" aria-label="' . esc_attr( $heading ) . '">';
	$box    .= '<h2>' . esc_html( $heading ) . '</h2>';
	if ( '' !== $photo ) {
		$box .= '<div class="verbs-author-box__profile">' . $photo . '<div>';
	}
	$box    .= '<p class="verbs-author-box__name"><a href="' . esc_url( get_author_posts_url( $author->ID ) ) . '" rel="author">';
	$box    .= esc_html( $author->display_name ) . '</a></p>';

	if ( '' !== $bio ) {
		$box .= '<p class="verbs-author-box__bio">' . nl2br( esc_html( $bio ) ) . '</p>';
	}

	if ( '' !== $photo ) {
		$box .= '</div></div>';
	}

	return $content . $box . '</aside>';
}

add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\\enqueue_styles' );
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\enqueue_profile_script' );
add_action( 'show_user_profile', __NAMESPACE__ . '\\render_portrait_field' );
add_action( 'edit_user_profile', __NAMESPACE__ . '\\render_portrait_field' );
add_action( 'personal_options_update', __NAMESPACE__ . '\\save_portrait' );
add_action( 'edit_user_profile_update', __NAMESPACE__ . '\\save_portrait' );
add_filter( 'the_content', __NAMESPACE__ . '\\append_author_box', 30 );
