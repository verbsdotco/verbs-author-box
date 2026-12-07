<?php
/**
 * Plugin Name:       Verbs Author Box
 * Description:       Displays the assigned writer's public WordPress profile below each blog post.
 * Version:           1.2.0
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
	if ( is_singular( 'post' ) || is_author() ) {
		wp_enqueue_style( 'verbs-author-box', plugins_url( 'author-box.css', __FILE__ ), array(), '1.2.0' );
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
	wp_enqueue_script( 'verbs-author-box-profile', plugins_url( 'author-box-profile.js', __FILE__ ), array( 'jquery', 'media-editor' ), '1.2.0', true );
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
 * Return the supported profile fields and their domains.
 *
 * @return array
 */
function social_fields() {
	return array(
		'linkedin'  => array( 'LinkedIn', 'linkedin.com', 'www.linkedin.com' ),
		'github'    => array( 'GitHub', 'github.com', 'www.github.com' ),
		'x'         => array( 'X', 'x.com', 'www.x.com', 'twitter.com', 'www.twitter.com' ),
		'instagram' => array( 'Instagram', 'instagram.com', 'www.instagram.com' ),
	);
}

/**
 * Accept direct, HTTPS profile links on the named network.
 *
 * @param array $submitted Profile links keyed by network.
 * @return array
 */
function clean_social_links( $submitted ) {
	$links = array();

	foreach ( social_fields() as $key => $field ) {
		if ( ! isset( $submitted[ $key ] ) || ! is_string( $submitted[ $key ] ) ) {
			continue;
		}

		$url = esc_url_raw( $submitted[ $key ], array( 'https' ) );
		$parsed = wp_parse_url( $url );

		if ( 'https' === ( $parsed['scheme'] ?? '' ) &&
			in_array( strtolower( $parsed['host'] ?? '' ), array_slice( $field, 1 ), true ) &&
			! isset( $parsed['user'] ) && ! isset( $parsed['pass'] ) &&
			! isset( $parsed['port'] ) &&
			'' !== trim( $parsed['path'] ?? '', '/' ) ) {
			$links[ $key ] = $url;
		}
	}

	return $links;
}

function social_links( $user_id ) {
	return clean_social_links( (array) get_user_option( 'verbs_author_box_social_links', $user_id ) );
}

/**
 * Render independently of the portrait upload capability.
 *
 * @param \WP_User $user The current profile.
 */
function render_social_fields( $user ) {
	if ( ! current_user_can( 'edit_user', $user->ID ) ) {
		return;
	}

	$links = social_links( $user->ID );
	?>
	<h2><?php esc_html_e( 'Public author links', 'verbs-author-box' ); ?></h2>
	<?php wp_nonce_field( 'verbs_author_box_social_' . $user->ID, 'verbs_author_box_social_nonce', false ); ?>
	<table class="form-table" role="presentation">
		<?php foreach ( social_fields() as $key => $field ) : ?>
			<tr>
				<th scope="row"><label for="verbs-author-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $field[0] ); ?></label></th>
				<td><input type="url" class="regular-text" id="verbs-author-<?php echo esc_attr( $key ); ?>" name="verbs_author_box_social[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $links[ $key ] ?? '' ); ?>"></td>
			</tr>
		<?php endforeach; ?>
	</table>
	<?php
}

/**
 * Store the public links on the current site.
 *
 * @param int $user_id The author ID.
 */
function save_social_fields( $user_id ) {
	if ( ! current_user_can( 'edit_user', $user_id ) ||
		! isset( $_POST['verbs_author_box_social_nonce'], $_POST['verbs_author_box_social'] ) ||
		! is_string( $_POST['verbs_author_box_social_nonce'] ) ||
		! is_array( $_POST['verbs_author_box_social'] ) ||
		! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['verbs_author_box_social_nonce'] ) ), 'verbs_author_box_social_' . $user_id ) ) {
		return;
	}

	$links = clean_social_links( wp_unslash( $_POST['verbs_author_box_social'] ) );

	if ( $links ) {
		update_user_option( $user_id, 'verbs_author_box_social_links', $links );
	} else {
		delete_user_option( $user_id, 'verbs_author_box_social_links' );
	}
}

function profile_links( $author ) {
	$fields = social_fields();
	$links = array();
	$website = esc_url_raw( $author->user_url, array( 'https', 'http' ) );

	if ( $website && wp_parse_url( $website, PHP_URL_HOST ) ) {
		$links[ __( 'Website', 'verbs-author-box' ) ] = $website;
	}
	foreach ( social_links( $author->ID ) as $key => $url ) {
		$links[ $fields[ $key ][0] ] = $url;
	}
	return $links;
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

	return $content . render_profile( $author );
}

/**
 * Render the same public details in articles and on the author archive.
 *
 * @param \WP_User $author The author.
 * @param bool     $archive Whether the surrounding page has the author's name as its title.
 * @return string
 */
function render_profile( $author, $archive = false ) {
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

	$profile_class = 'verbs-author-box__profile';
	if ( $photo ) {
		$profile_class .= ' verbs-author-box__profile--with-portrait';
	}

	$box = '<aside class="verbs-author-box" aria-label="' . esc_attr( $heading ) . '"><div class="' . esc_attr( $profile_class ) . '">' . $photo . '<div>';

	if ( ! $archive ) {
		$box .= '<h2 class="verbs-author-box__heading">' . esc_html( $heading ) . '</h2>';
		$box .= '<p class="verbs-author-box__name"><a href="' . esc_url( get_author_posts_url( $author->ID ) ) . '" rel="author">' . esc_html( $author->display_name ) . '</a></p>';
	}
	if ( '' !== $bio ) {
		$box .= '<p class="verbs-author-box__bio">' . nl2br( esc_html( $bio ) ) . '</p>';
	}

	$links = profile_links( $author );
	if ( $links ) {
		$box .= '<ul class="verbs-author-box__links">';
		foreach ( $links as $label => $url ) {
			$box .= '<li><a href="' . esc_url( $url ) . '" rel="me">' . esc_html( $label ) . '</a></li>';
		}
		$box .= '</ul>';
	}

	return $box . '</div></div></aside>';
}

/**
 * Get the author on the first page of an author archive.
 *
 * @return \WP_User|null
 */
function archive_author() {
	if ( ! is_author() || is_paged() || is_feed() ) {
		return null;
	}

	$author = get_queried_object();
	return $author instanceof \WP_User && social_links( $author->ID ) ? $author : null;
}

/**
 * Add the profile immediately after the author archive heading in block themes.
 *
 * @param string $content The rendered heading.
 * @param array  $block The block attributes.
 * @return string
 */
function append_archive_profile( $content, $block ) {
	static $printed = false;
	$author = archive_author();

	if ( $printed || ! $author || 'archive' !== ( $block['attrs']['type'] ?? '' ) ) {
		return $content;
	}

	$printed = true;
	return $content . render_profile( $author, true ) . profile_schema( $author );
}

/**
 * Describe the rendered author profile at the URL used by Article schema.
 *
 * @param \WP_User $author The author shown on the page.
 * @return string
 */
function profile_schema( $author ) {
	if ( defined( 'SEOPRESS_PRO_VERSION' ) || ! apply_filters( 'verbs_author_box_profile_schema_enabled', true, $author ) ) {
		return '';
	}

	$url = get_author_posts_url( $author->ID );
	$person = array(
		'@type'  => 'Person',
		'@id'    => $url . '#person',
		'name'   => $author->display_name,
		'url'    => $url,
		'sameAs' => array_values( profile_links( $author ) ),
	);

	$bio = trim( wp_strip_all_tags( (string) $author->description ) );
	if ( '' !== $bio ) {
		$person['description'] = $bio;
	}
	$image_id = get_portrait_id( $author->ID );
	$photo = $image_id ? wp_get_attachment_image_url( $image_id, 'full' ) : '';
	if ( $photo ) {
		$person['image'] = $photo;
	}

	$schema = array(
		'@context'   => 'https://schema.org',
		'@type'      => 'ProfilePage',
		'@id'        => $url . '#profile',
		'url'        => $url,
		'mainEntity' => $person,
	);

	return '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ) . "</script>\n";
}

add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\\enqueue_styles' );
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\enqueue_profile_script' );
add_action( 'show_user_profile', __NAMESPACE__ . '\\render_portrait_field' );
add_action( 'edit_user_profile', __NAMESPACE__ . '\\render_portrait_field' );
add_action( 'personal_options_update', __NAMESPACE__ . '\\save_portrait' );
add_action( 'edit_user_profile_update', __NAMESPACE__ . '\\save_portrait' );
add_filter( 'the_content', __NAMESPACE__ . '\\append_author_box', 30 );

add_action( 'show_user_profile', __NAMESPACE__ . '\render_social_fields' );
add_action( 'edit_user_profile', __NAMESPACE__ . '\render_social_fields' );
add_action( 'personal_options_update', __NAMESPACE__ . '\save_social_fields' );
add_action( 'edit_user_profile_update', __NAMESPACE__ . '\save_social_fields' );
add_filter( 'render_block_core/query-title', __NAMESPACE__ . '\append_archive_profile', 10, 2 );
