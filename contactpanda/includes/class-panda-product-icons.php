<?php
/** Product icons shared by the WordPress updater, plugin details and the software library. */
defined( 'ABSPATH' ) || exit;

final class Panda_Product_Icons_V1 {
	const PRODUCTS = array(
		'contactpanda', 'contactpanda-plus', 'contactpanda-business', 'contactpanda-license-server',
		'pandawoo-basic', 'pandawoo-flow', 'pandawoo-pro', 'pandawoo-quick',
		'panda-seasons-free', 'panda-seasons', 'pandatranslate', 'pandatranslate-multilingual',
		'pandamercury', 'pandacosmo-support', 'pandaconnect-mcp',
	);

	public static function url( $slug ) {
		if ( ! in_array( $slug, self::PRODUCTS, true ) ) return '';
		$file = 'assets/product-icons/' . $slug . '.webp';
		if ( defined( 'CONTACTPANDA_PATH' ) && is_file( CONTACTPANDA_PATH . $file ) ) {
			return CONTACTPANDA_URL . $file . '?ver=' . CONTACTPANDA_VERSION;
		}
		return plugins_url( $file, dirname( __DIR__ ) . '/plugin.php' ) . '?ver=1';
	}

	private static function apply_icon( $entry, $slug ) {
		$url = self::url( $slug );
		if ( $url && is_object( $entry ) && ! is_wp_error( $entry ) ) {
			$entry->icons = array( '1x' => $url, '2x' => $url );
		}
		return $entry;
	}

	public static function updates( $transient ) {
		if ( ! is_object( $transient ) ) return $transient;
		foreach ( array( 'response', 'no_update' ) as $section ) {
			foreach ( (array) ( $transient->$section ?? array() ) as $file => $entry ) {
				self::apply_icon( $entry, dirname( $file ) );
			}
		}
		return $transient;
	}

	public static function details( $result, $action, $args ) {
		return 'plugin_information' === $action ? self::apply_icon( $result, $args->slug ?? '' ) : $result;
	}
}

// Correct existing cached offers too, without clearing updates for other plugins.
add_filter( 'site_transient_update_plugins', array( 'Panda_Product_Icons_V1', 'updates' ), PHP_INT_MAX );
add_filter( 'plugins_api_result', array( 'Panda_Product_Icons_V1', 'details' ), PHP_INT_MAX, 3 );
