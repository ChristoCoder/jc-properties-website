<?php
// One-off: create the "jcr_card" photo size for images uploaded before it existed.  php add-card-size.php
$_SERVER['HTTP_HOST'] = '127.0.0.1:8088';
require __DIR__ . '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/image.php';

$ids  = get_posts( array( 'post_type' => 'attachment', 'post_mime_type' => 'image', 'post_status' => 'inherit', 'numberposts' => -1, 'fields' => 'ids' ) );
$done = 0;
foreach ( $ids as $id ) {
	$meta = wp_get_attachment_metadata( $id );
	if ( ! is_array( $meta ) || isset( $meta['sizes']['jcr_card'] ) ) {
		continue;
	}
	$editor = wp_get_image_editor( get_attached_file( $id ) );
	if ( is_wp_error( $editor ) ) {
		continue;
	}
	$made = $editor->multi_resize( array( 'jcr_card' => array( 'width' => 640, 'height' => 480, 'crop' => true ) ) );
	if ( $made ) {
		$meta['sizes'] = array_merge( isset( $meta['sizes'] ) ? $meta['sizes'] : array(), $made );
		wp_update_attachment_metadata( $id, $meta );
		++$done;
	}
}
echo "Added card size to {$done} of " . count( $ids ) . " images\n";
