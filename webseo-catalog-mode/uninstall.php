<?php
/**
 * Uninstall handler for WebSEO Catalog Mode.
 *
 * @package WebSEO_Catalog_Mode
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'webseo_catalog_mode_settings' );
