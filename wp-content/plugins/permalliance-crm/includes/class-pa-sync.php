<?php
/**
 * Synchronisation Recruit CRM → site.
 *
 * Une passe complète : on lit tous les postes, on publie ceux qui portent le
 * drapeau et le statut Open, on marque « comblé » ceux qui l'ont perdu, et on
 * consigne tout dans le journal.
 *
 * Le site reste debout si l'API tombe : les fiches sont servies depuis la base
 * locale, et une synchro en échec ne supprime jamais rien.
 *
 * @package Permalliance
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

final class PA_Sync {

	public const HOOK  = 'pa_sync_postes';
	private const LOCK = 'pa_sync_lock';

	/** Un poste comblé garde son URL ce nombre de jours, puis passe en 410. */
	private const RETRAIT_JOURS = 45;

	public static function boot(): void {
		add_action( self::HOOK, [ self::class, 'run' ] );
		add_filter( 'cron_schedules', [ self::class, 'add_interval' ] );
	}

	/** @param array<string, array{interval:int,display:string}> $schedules */
	public static function add_interval( array $schedules ): array {
		$schedules['pa_quart_heure'] = [
			'interval' => 15 * MINUTE_IN_SECONDS,
			'display'  => 'Toutes les 15 minutes (Permalliance)',
		];
		return $schedules;
	}

	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 60, 'pa_quart_heure', self::HOOK );
		}
	}

	public static function unschedule(): void {
		$timestamp = wp_next_scheduled( self::HOOK );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, self::HOOK );
		}
	}

	/**
	 * @return array{crees:int,majs:int,combles:int,retires:int,ignores:int,alertes:string[],erreur:?string}
	 */
	public static function run(): array {
		$result = [
			'crees' => 0, 'majs' => 0, 'combles' => 0,
			'retires' => 0, 'ignores' => 0, 'alertes' => [], 'erreur' => null,
		];

		// Verrou : deux passes simultanées créeraient des doublons.
		if ( get_transient( self::LOCK ) ) {
			$result['erreur'] = 'Une synchronisation est déjà en cours.';
			return $result;
		}
		set_transient( self::LOCK, 1, 10 * MINUTE_IN_SECONDS );

		$started = microtime( true );

		try {
			$client = new PA_CRM_Client();
			if ( ! $client->is_configured() ) {
				throw new RuntimeException( 'PA_CRM_TOKEN absent.' );
			}

			$jobs = $client->get_all_jobs();
			if ( ! $jobs ) {
				// Une réponse vide est suspecte : on ne dépublie rien sur
				// cette base. Mieux vaut des fiches périmées qu'un site vide.
				throw new RuntimeException( 'Recruit CRM a renvoyé zéro poste — passe abandonnée par prudence.' );
			}

			$vus = [];

			foreach ( $jobs as $job ) {
				$crm_slug = (string) ( $job['slug'] ?? '' );
				if ( '' === $crm_slug ) {
					$result['ignores']++;
					continue;
				}

				if ( ! PA_Mapper::is_publishable( $job ) ) {
					$result['ignores']++;
					continue;
				}

				try {
					$public = PA_Mapper::to_public( $job );
				} catch ( Throwable $e ) {
					$result['ignores']++;
					$result['alertes'][] = sprintf( '%s : %s', $crm_slug, $e->getMessage() );
					continue;
				}

				if ( '' === $public['categorie'] ) {
					$result['alertes'][] = sprintf(
						'« %s » n\'a pas de catégorie dans le CRM — il n\'apparaîtra dans aucun filtre.',
						$public['titre']
					);
				}

				$outcome = self::upsert( $public );
				$vus[]   = $crm_slug;

				if ( 'cree' === $outcome ) {
					$result['crees']++;
				} elseif ( 'maj' === $outcome ) {
					$result['majs']++;
				}
			}

			$result['combles'] = self::marquer_combles( $vus );
			$result['retires'] = self::retirer_anciens();

		} catch ( Throwable $e ) {
			$result['erreur'] = $e->getMessage();
		} finally {
			delete_transient( self::LOCK );
		}

		PA_Log::record( $result, microtime( true ) - $started );

		return $result;
	}

	// -----------------------------------------------------------------

	/** @param array<string, mixed> $p @return 'cree'|'maj' */
	private static function upsert( array $p ): string {
		$existing = PA_Poste::find_by_crm_slug( $p['crm_slug'] );

		$postarr = [
			'post_type'    => PA_Poste::CPT,
			'post_status'  => 'publish',
			'post_title'   => $p['titre'],
			'post_content' => $p['description'],
			'post_excerpt' => self::excerpt( $p['description'] ),
			'post_date'    => wp_date( 'Y-m-d H:i:s', $p['date_posted'] ),
			'post_date_gmt'=> gmdate( 'Y-m-d H:i:s', $p['date_posted'] ),
		];

		if ( $existing ) {
			$postarr['ID'] = $existing->ID;
			// Le slug ne bouge plus une fois publié : une URL qui change
			// perd son référencement et casse les liens partagés.
			$post_id = wp_update_post( $postarr, true );
			$outcome = 'maj';
		} else {
			$postarr['post_name'] = PA_Poste::build_slug( $p['titre'], $p['ville'] );
			$post_id              = wp_insert_post( $postarr, true );
			$outcome              = 'cree';
		}

		if ( is_wp_error( $post_id ) ) {
			throw new RuntimeException( 'Écriture impossible : ' . $post_id->get_error_message() );
		}

		$post_id = (int) $post_id;

		update_post_meta( $post_id, PA_Poste::M_CRM_SLUG, $p['crm_slug'] );
		update_post_meta( $post_id, PA_Poste::M_EXP_MIN, $p['exp_min'] );
		update_post_meta( $post_id, PA_Poste::M_POSTES, $p['postes'] );
		update_post_meta( $post_id, PA_Poste::M_VALID, $p['valid_through'] );
		update_post_meta( $post_id, PA_Poste::M_POSTED, $p['date_posted'] );
		update_post_meta( $post_id, PA_Poste::M_SYNC_LE, time() );

		if ( $p['salaire'] ) {
			update_post_meta( $post_id, PA_Poste::M_SALAIRE, $p['salaire'] );
		} else {
			delete_post_meta( $post_id, PA_Poste::M_SALAIRE );
		}

		// Un poste réapparu dans le flux n'est plus comblé.
		delete_post_meta( $post_id, PA_Poste::M_COMBLE );
		delete_post_meta( $post_id, PA_Poste::M_COMBLE_LE );

		if ( '' !== $p['categorie'] ) {
			wp_set_object_terms( $post_id, $p['categorie'], PA_Poste::TAX_CAT );
		}
		if ( '' !== $p['ville'] ) {
			wp_set_object_terms( $post_id, $p['ville'], PA_Poste::TAX_VILLE );
		}
		wp_set_object_terms( $post_id, $p['mode'], PA_Poste::TAX_MODE );

		return $outcome;
	}

	/**
	 * Les postes absents du flux passent en « comblé ». Ils gardent leur URL,
	 * leur texte et leur position dans Google ; ils perdent leur balisage
	 * JobPosting et affichent les postes ouverts du même métier.
	 *
	 * @param string[] $vus
	 */
	private static function marquer_combles( array $vus ): int {
		$tous = get_posts(
			[
				'post_type'   => PA_Poste::CPT,
				'post_status' => 'publish',
				'numberposts' => -1,
				'fields'      => 'ids',
				'meta_query'  => [
					[ 'key' => PA_Poste::M_COMBLE, 'compare' => 'NOT EXISTS' ],
				],
			]
		);

		$compte = 0;
		foreach ( $tous as $post_id ) {
			$crm = (string) get_post_meta( (int) $post_id, PA_Poste::M_CRM_SLUG, true );
			if ( '' === $crm || in_array( $crm, $vus, true ) ) {
				continue;
			}
			update_post_meta( (int) $post_id, PA_Poste::M_COMBLE, 1 );
			update_post_meta( (int) $post_id, PA_Poste::M_COMBLE_LE, time() );
			$compte++;
		}

		return $compte;
	}

	/**
	 * Après RETRAIT_JOURS, la fiche comblée passe en brouillon : l'URL rend
	 * alors un 410 (voir PA_Schema::gone), ce que Google demande pour une
	 * offre pourvue.
	 */
	private static function retirer_anciens(): int {
		$limite = time() - ( self::RETRAIT_JOURS * DAY_IN_SECONDS );

		$vieux = get_posts(
			[
				'post_type'   => PA_Poste::CPT,
				'post_status' => 'publish',
				'numberposts' => -1,
				'fields'      => 'ids',
				'meta_query'  => [
					[ 'key' => PA_Poste::M_COMBLE, 'value' => 1 ],
					[ 'key' => PA_Poste::M_COMBLE_LE, 'value' => $limite, 'compare' => '<', 'type' => 'NUMERIC' ],
				],
			]
		);

		foreach ( $vieux as $post_id ) {
			wp_update_post( [ 'ID' => (int) $post_id, 'post_status' => 'draft' ] );
		}

		return count( $vieux );
	}

	private static function excerpt( string $html ): string {
		$text = trim( wp_strip_all_tags( $html ) );
		return wp_trim_words( $text, 32, '…' );
	}
}
