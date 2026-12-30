<?php
/**
 * Remove everything the plugin stored. Counters are transients and expire by themselves.
 *
 * @package Kepenkale
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'kepenkale' );
delete_option( 'kepenkale_files' );
delete_option( 'kepenkale_headers' );
delete_option( 'kepenkale_version' );
delete_metadata( 'user', 0, '_kepenkale_networks', '', true );
