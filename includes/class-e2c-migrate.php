<?php
/**
 * Paso de los datos de la versión de GitHub (prefijo «e2c_») a esta versión (prefijo «easy2cuba_»).
 * Se ejecuta una sola vez: al activar el plugin o la primera vez que carga tras sustituir la versión de GitHub
 * (al sustituir un plugin WordPress no vuelve a ejecutar la activación).
 *
 * Pasa: ajustes de envío y de facturas, el contador de facturas, las facturas guardadas (tipo de contenido y metadatos)
 * y los metadatos de los pedidos de Easy2Cuba (tabla de pedidos de WooCommerce y tabla clásica de metadatos).
 * Los metadatos se renombran (no se copian), para no dejar datos personales duplicados con el nombre antiguo.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Easy2Cuba_Migrate {

	const DONE = 'easy2cuba_migrated_from_github';

	/** Ajustes: nombre en la versión de GitHub => nombre en esta versión. */
	private static function options() {
		return array(
			'e2c_settings'         => 'easy2cuba_settings',
			'e2c_invoice_settings' => 'easy2cuba_invoice_settings',
		);
	}

	public static function maybe_run() {
		if ( get_option( self::DONE ) ) {
			return;
		}
		$old = 'e2c_';
		if ( false !== get_option( $old . 'settings' ) || false !== get_option( $old . 'invoice_settings' ) || false !== get_option( $old . 'fac_next' ) ) {
			self::run( $old );
		}
		update_option( self::DONE, EASY2CUBA_VERSION );
	}

	private static function run( $old ) {
		global $wpdb;

		// Ajustes: los de la versión de GitHub sustituyen a los de ejemplo que pone la activación.
		foreach ( self::options() as $from => $to ) {
			$value = get_option( $from );
			if ( false !== $value ) {
				update_option( $to, $value );
				delete_option( $from );
			}
		}

		// Contador de facturas: se sigue por el número más alto, para no repetir números.
		$counter = get_option( $old . 'fac_next' );
		if ( false !== $counter ) {
			$next = max( (int) $counter, (int) get_option( 'easy2cuba_fac_next', 1 ) );
			update_option( 'easy2cuba_fac_next', $next, false );
			delete_option( $old . 'fac_next' );
		}

		// Facturas guardadas.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- cambio de nombre en bloque, una sola vez; después se vacía la caché.
		$wpdb->update( $wpdb->posts, array( 'post_type' => 'easy2cuba_invoice' ), array( 'post_type' => $old . 'invoice' ) );

		// Metadatos de facturas y de pedidos: «_e2c_…» pasa a «_easy2cuba_…».
		$like   = $wpdb->esc_like( '_' . $old ) . '%';
		$length = strlen( '_' . $old ) + 1;
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_key = CONCAT( '_easy2cuba_', SUBSTRING( meta_key, %d ) ) WHERE meta_key LIKE %s", $length, $like ) );
		$orders_meta = $wpdb->prefix . 'wc_orders_meta';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $orders_meta ) ) ) === $orders_meta ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- tabla de pedidos de WooCommerce con el prefijo de la base de datos (%i necesita WordPress 6.2).
			$wpdb->query( $wpdb->prepare( "UPDATE {$orders_meta} SET meta_key = CONCAT( '_easy2cuba_', SUBSTRING( meta_key, %d ) ) WHERE meta_key LIKE %s", $length, $like ) );
		}
		// phpcs:enable

		// Restos de la versión de GitHub: su tarea diaria y la caché de su comprobación de versiones.
		wp_clear_scheduled_hook( $old . 'cleanup_invoices' );
		delete_site_transient( $old . 'github_release' );

		wp_cache_flush();
	}
}
