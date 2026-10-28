<?php
/**
 * LOCAL ONLY. Exports the party members (groups, people, photos) from localhost into the launch
 * plugin's content (tools/launch/imp-launch/content/people.json + images/).
 *
 *   docker cp tools/build-launch-bundle.php local-wordpress-703-wordpress-1:/tmp/
 *   docker exec local-wordpress-703-wordpress-1 php /tmp/build-launch-bundle.php
 *   docker cp local-wordpress-703-wordpress-1:/tmp/imp-launch-content/. tools/launch/imp-launch/content/
 */

require '/var/www/html/wp-load.php';

if ( 'local' !== wp_get_environment_type() ) {
	exit( "Local only.\n" );
}

use IMP\Admin\Person_Post_Type as People;

$out = '/tmp/imp-launch-content';
wp_mkdir_p( $out . '/images' );
array_map( 'unlink', glob( $out . '/images/*' ) );

$data = array( 'groups' => array(), 'people' => array() );
foreach ( get_terms( array( 'taxonomy' => People::TAXONOMY, 'hide_empty' => false ) ) as $term ) {
	$data['groups'][] = array(
		'name'   => $term->name,
		'order'  => (int) get_term_meta( $term->term_id, People::TERM_ORDER, true ),
		'mobile' => (string) get_term_meta( $term->term_id, People::TERM_MOBILE, true ),
	);
}
foreach ( get_posts( array( 'post_type' => People::POST_TYPE, 'numberposts' => -1, 'orderby' => 'menu_order', 'order' => 'ASC' ) ) as $person ) {
	$photo = '';
	$thumb = get_post_thumbnail_id( $person );
	if ( $thumb ) {
		$photo = basename( get_attached_file( $thumb ) );
		copy( get_attached_file( $thumb ), $out . '/images/' . $photo );
	}
	$meta = array();
	foreach ( People::META_FIELDS as $key => $meta_key ) {
		$meta[ $key ] = (string) get_post_meta( $person->ID, $meta_key, true );
	}
	$data['people'][] = array(
		'name'   => $person->post_title,
		'order'  => $person->menu_order,
		'meta'   => $meta,
		'groups' => wp_get_object_terms( $person->ID, People::TAXONOMY, array( 'fields' => 'names' ) ),
		'photo'  => $photo,
	);
}
file_put_contents( $out . '/people.json', wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT ) );
printf( "groups %d, people %d, photos %d\n", count( $data['groups'] ), count( $data['people'] ), count( glob( $out . '/images/*' ) ) );
