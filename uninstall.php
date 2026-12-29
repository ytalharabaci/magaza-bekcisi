<?php
/**
 * Remove everything the plugin stored. Counters are transients and expire by themselves.
 *
 * @package MagazaBekcisi
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'magaza_bekcisi' );
delete_option( 'magaza_bekcisi_files' );
delete_option( 'magaza_bekcisi_headers' );
delete_option( 'magaza_bekcisi_version' );
delete_metadata( 'user', 0, '_magaza_bekcisi_networks', '', true );
