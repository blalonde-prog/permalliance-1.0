<?php
/**
 * Écran d'administration : état de la passerelle et journal.
 *
 * Une seule page, sous « Postes ». Elle répond à trois questions : est-ce que
 * ça tourne, qu'est-ce qui a bougé au dernier passage, et qu'est-ce qui cloche
 * dans les données du CRM.
 *
 * @package Permalliance
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

final class PA_Admin {

	private const PAGE  = 'pa-passerelle';
	private const NONCE = 'pa_sync_now';

	public static function boot(): void {
		add_action( 'admin_menu', [ self::class, 'menu' ] );
		add_action( 'admin_post_pa_sync_now', [ self::class, 'sync_now' ] );
		add_action( 'admin_notices', [ self::class, 'notice' ] );
	}

	public static function menu(): void {
		add_submenu_page(
			'edit.php?post_type=' . PA_Poste::CPT,
			'Passerelle Recruit CRM',
			'Passerelle CRM',
			'manage_options',
			self::PAGE,
			[ self::class, 'render' ]
		);
	}

	/** Bandeau visible partout dans l'admin quand la passerelle est en panne. */
	public static function notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$health = PA_Log::health();
		if ( 'panne' !== $health['etat'] ) {
			return;
		}

		printf(
			'<div class="notice notice-error"><p><strong>Passerelle Recruit CRM en panne.</strong> %s <a href="%s">Voir le journal</a></p></div>',
			esc_html( $health['message'] ),
			esc_url( admin_url( 'edit.php?post_type=' . PA_Poste::CPT . '&page=' . self::PAGE ) )
		);
	}

	public static function sync_now(): void {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( self::NONCE ) ) {
			wp_die( 'Action non autorisée.' );
		}

		PA_Sync::run();

		wp_safe_redirect( admin_url( 'edit.php?post_type=' . PA_Poste::CPT . '&page=' . self::PAGE . '&fait=1' ) );
		exit;
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$health    = PA_Log::health();
		$client    = new PA_CRM_Client();
		$prochaine = wp_next_scheduled( PA_Sync::HOOK );

		$couleurs = [ 'ok' => '#0b7a3b', 'attention' => '#8a5a11', 'panne' => '#a11b1b' ];
		$libelles = [ 'ok' => 'En service', 'attention' => 'À surveiller', 'panne' => 'En panne' ];

		echo '<div class="wrap"><h1>Passerelle Recruit CRM</h1>';

		if ( isset( $_GET['fait'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>Synchronisation exécutée.</p></div>';
		}

		if ( ! $client->is_configured() ) {
			echo '<div class="notice notice-error"><p><strong>PA_CRM_TOKEN n\'est pas défini.</strong> '
				. 'Ajoutez-le dans <code>wp-config.php</code> ou dans les variables d\'environnement — jamais en base de données.</p></div>';
		}

		printf(
			'<p style="font-size:15px"><span style="display:inline-block;width:10px;height:10px;border-radius:50%%;background:%s;margin-right:8px"></span><strong>%s</strong> — %s</p>',
			esc_attr( $couleurs[ $health['etat'] ] ),
			esc_html( $libelles[ $health['etat'] ] ),
			esc_html( $health['message'] )
		);

		printf(
			'<p>Prochaine synchronisation automatique : %s</p>',
			$prochaine
				? esc_html( sprintf( 'dans %s', human_time_diff( (int) $prochaine ) ) )
				: '<em>non planifiée — réactivez l\'extension</em>'
		);

		printf(
			'<form method="post" action="%s" style="margin:18px 0">%s<input type="hidden" name="action" value="pa_sync_now">'
			. '<button class="button button-primary">Synchroniser maintenant</button></form>',
			esc_url( admin_url( 'admin-post.php' ) ),
			wp_nonce_field( self::NONCE, '_wpnonce', true, false )
		);

		self::render_table();

		echo '</div>';
	}

	private static function render_table(): void {
		$lignes = PA_Log::recent();

		if ( ! $lignes ) {
			echo '<p>Aucune synchronisation enregistrée.</p>';
			return;
		}

		echo '<h2>Journal</h2><table class="widefat striped"><thead><tr>'
			. '<th>Quand</th><th>Créés</th><th>Mis à jour</th><th>Comblés</th><th>Retirés</th>'
			. '<th>Ignorés</th><th>Durée</th><th>Notes</th></tr></thead><tbody>';

		foreach ( $lignes as $l ) {
			$notes = '';
			if ( ! empty( $l->erreur ) ) {
				$notes .= '<strong style="color:#a11b1b">' . esc_html( (string) $l->erreur ) . '</strong>';
			}
			if ( ! empty( $l->alertes ) ) {
				$notes .= ( $notes ? '<br>' : '' ) . nl2br( esc_html( (string) $l->alertes ) );
			}

			printf(
				'<tr><td>%s</td><td>%d</td><td>%d</td><td>%d</td><td>%d</td><td>%d</td><td>%s</td><td>%s</td></tr>',
				esc_html( (string) $l->cree_le ),
				(int) $l->crees,
				(int) $l->majs,
				(int) $l->combles,
				(int) $l->retires,
				(int) $l->ignores,
				esc_html( number_format_i18n( (int) $l->duree_ms / 1000, 1 ) . ' s' ),
				$notes ?: '—' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			);
		}

		echo '</tbody></table>';
	}
}
