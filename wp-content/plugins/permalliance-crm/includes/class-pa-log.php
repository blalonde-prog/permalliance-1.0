<?php
/**
 * Journal de synchronisation.
 *
 * Une synchro qui tombe en panne en silence est le pire scénario : le site
 * reste en ligne, les postes se périment, et personne ne le voit. Ce journal
 * existe pour que la panne soit visible en trois secondes dans l'admin.
 *
 * Il ne contient JAMAIS de renseignements personnels : des compteurs, des
 * messages techniques, des titres de poste. Rien qui concerne un candidat.
 *
 * @package Permalliance
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

final class PA_Log {

	private const TABLE   = 'pa_sync_log';
	private const GARDE   = 200; // lignes conservées

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . self::TABLE;
	}

	public static function install_table(): void {
		global $wpdb;

		$table   = self::table();
		$collate = $wpdb->get_charset_collate();

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta(
			"CREATE TABLE {$table} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				cree_le DATETIME NOT NULL,
				duree_ms INT UNSIGNED NOT NULL DEFAULT 0,
				crees SMALLINT UNSIGNED NOT NULL DEFAULT 0,
				majs SMALLINT UNSIGNED NOT NULL DEFAULT 0,
				combles SMALLINT UNSIGNED NOT NULL DEFAULT 0,
				retires SMALLINT UNSIGNED NOT NULL DEFAULT 0,
				ignores SMALLINT UNSIGNED NOT NULL DEFAULT 0,
				erreur TEXT NULL,
				alertes TEXT NULL,
				PRIMARY KEY (id),
				KEY cree_le (cree_le)
			) {$collate};"
		);
	}

	/** @param array<string, mixed> $result */
	public static function record( array $result, float $seconds ): void {
		global $wpdb;

		$wpdb->insert(
			self::table(),
			[
				'cree_le'  => current_time( 'mysql' ),
				'duree_ms' => (int) round( $seconds * 1000 ),
				'crees'    => (int) $result['crees'],
				'majs'     => (int) $result['majs'],
				'combles'  => (int) $result['combles'],
				'retires'  => (int) $result['retires'],
				'ignores'  => (int) $result['ignores'],
				'erreur'   => $result['erreur'] ?: null,
				'alertes'  => $result['alertes'] ? implode( "\n", $result['alertes'] ) : null,
			]
		);

		update_option( 'pa_derniere_synchro', time(), false );

		if ( $result['erreur'] ) {
			update_option( 'pa_derniere_erreur', $result['erreur'], false );
		} else {
			delete_option( 'pa_derniere_erreur' );
			update_option( 'pa_derniere_synchro_ok', time(), false );
		}

		self::prune();
	}

	public static function alert( string $message ): void {
		global $wpdb;

		$wpdb->insert(
			self::table(),
			[
				'cree_le' => current_time( 'mysql' ),
				'alertes' => $message,
			]
		);
	}

	/** @return array<int, object> */
	public static function recent( int $limit = 25 ): array {
		global $wpdb;

		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", $limit ) );
	}

	private static function prune(): void {
		global $wpdb;

		$table = self::table();
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$seuil = (int) $wpdb->get_var( "SELECT id FROM {$table} ORDER BY id DESC LIMIT 1 OFFSET " . self::GARDE );
		if ( $seuil > 0 ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id <= %d", $seuil ) );
		}
		// phpcs:enable
	}

	/**
	 * Santé de la passerelle, pour la pastille de l'admin.
	 *
	 * @return array{etat:'ok'|'attention'|'panne', message:string}
	 */
	public static function health(): array {
		$derniere = (int) get_option( 'pa_derniere_synchro_ok', 0 );
		$erreur   = (string) get_option( 'pa_derniere_erreur', '' );

		if ( '' !== $erreur ) {
			return [ 'etat' => 'panne', 'message' => $erreur ];
		}
		if ( 0 === $derniere ) {
			return [ 'etat' => 'attention', 'message' => 'Aucune synchronisation réussie pour l\'instant.' ];
		}
		if ( $derniere < time() - 2 * HOUR_IN_SECONDS ) {
			return [
				'etat'    => 'attention',
				'message' => sprintf( 'Dernière synchronisation réussie il y a %s.', human_time_diff( $derniere ) ),
			];
		}

		return [
			'etat'    => 'ok',
			'message' => sprintf( 'Dernière synchronisation il y a %s.', human_time_diff( $derniere ) ),
		];
	}
}
