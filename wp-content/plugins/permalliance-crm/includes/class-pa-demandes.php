<?php
/**
 * Les trois routes qui manquaient : dépôt de CV, demande d'employeur, contact.
 *
 * Décision du 19 septembre 2026 : ces formulaires passent par l'extension, pas
 * par un envoi de courriel côté thème. La frontière Loi 25 reste à un seul
 * endroit, avec le débit, Turnstile et la règle « le site ne détient rien ».
 *
 * Décision du 20 novembre 2026 : les demandes de contact et d'employeur
 * arrivent dans Recruit CRM, sous forme de tâche assignée à Bruno avec Mélanie
 * en collaboratrice — pas par courriel. Le formulaire de contact porte une
 * case de consentement obligatoire ; le formulaire d'employeur, aucune.
 *
 * ---------------------------------------------------------------------------
 * AUCUN RÉGLAGE NE VOYAGE DANS LE NAVIGATEUR
 * ---------------------------------------------------------------------------
 * La liste des sujets et les secteurs proposés sont des champs de la
 * section, côté serveur. Le formulaire n'envoie que
 * l'identifiant de la page (`page_id`) ; la route relit les réglages par le
 * filtre `pa_formulaire_reglages`, que le thème implémente (c'est lui qui
 * connaît ses champs ACF). Une liste dans un champ masqué serait modifiable
 * par qui envoie.
 *
 * Conséquence assumée : le sujet et le secteur reçus sont revalidés contre ce
 * que la page déclare.
 *
 * @package Permalliance
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

final class PA_Demandes {

	/**
	 * Contrat des champs, route par route, relevé sur les composants Figma le
	 * 20 novembre 2026 (astérisques des maquettes). Le thème rend exactement
	 * ces champs ; tests/test-demandes.php vérifie que chaque route les lit.
	 */
	public const CHAMPS = [
		'depot-cv'  => [
			'page_id'                  => [ 'type' => 'masque', 'requis' => true ],
			'prenom'                   => [ 'type' => 'texte', 'requis' => true ],
			'nom'                      => [ 'type' => 'texte', 'requis' => true ],
			'courriel'                 => [ 'type' => 'courriel', 'requis' => true ],
			'telephone'                => [ 'type' => 'telephone', 'requis' => false ],
			'secteur'                  => [ 'type' => 'liste', 'requis' => true ],
			'linkedin'                 => [ 'type' => 'url', 'requis' => false ],
			'message'                  => [ 'type' => 'paragraphe', 'requis' => false ],
			'cv'                       => [ 'type' => 'fichier', 'requis' => false ],
			'consentement_candidature' => [ 'type' => 'case', 'requis' => true ],
			'consentement_bassin'      => [ 'type' => 'case', 'requis' => false ],
			'consentement_version'     => [ 'type' => 'masque', 'requis' => false ],
			'turnstile'                => [ 'type' => 'turnstile', 'requis' => true ],
		],
		'employeur' => [
			'page_id'    => [ 'type' => 'masque', 'requis' => true ],
			'prenom'     => [ 'type' => 'texte', 'requis' => true ],
			'nom'        => [ 'type' => 'texte', 'requis' => true ],
			'courriel'   => [ 'type' => 'courriel', 'requis' => true ],
			'telephone'  => [ 'type' => 'telephone', 'requis' => false ],
			'entreprise' => [ 'type' => 'texte', 'requis' => true ],
			'poste'      => [ 'type' => 'texte', 'requis' => false ],
			'message'    => [ 'type' => 'paragraphe', 'requis' => false ],
			'turnstile'  => [ 'type' => 'turnstile', 'requis' => true ],
		],
		'contact'   => [
			'page_id'   => [ 'type' => 'masque', 'requis' => true ],
			'prenom'    => [ 'type' => 'texte', 'requis' => true ],
			'nom'       => [ 'type' => 'texte', 'requis' => true ],
			'courriel'  => [ 'type' => 'courriel', 'requis' => true ],
			'telephone' => [ 'type' => 'telephone', 'requis' => false ],
			'sujet'     => [ 'type' => 'liste', 'requis' => true ],
			'message'   => [ 'type' => 'paragraphe', 'requis' => false ],
			'consentement_demande' => [ 'type' => 'case', 'requis' => true ],
			'consentement_version' => [ 'type' => 'masque', 'requis' => false ],
			'turnstile' => [ 'type' => 'turnstile', 'requis' => true ],
		],
	];

	/**
	 * Responsables des tâches créées au CRM. Identifiants relevés dans Recruit
	 * CRM le 20 novembre 2026 (liste des utilisateurs) : 86469 = Bruno
	 * Lalonde, 87218 = Mélanie Roy. Modifiables par le filtre
	 * `pa_crm_responsables` sans toucher au code.
	 */
	public const RESPONSABLE    = 86469;
	public const COLLABORATEURS = [ 87218 ];

	/** Types de tâche relevés dans Recruit CRM le 20 novembre 2026. */
	public const TYPE_TACHE = [
		'contact'   => 145135, // « Follow up »
		'employeur' => 242647, // « Business Development »
	];

	public static function boot(): void {
		add_action( 'rest_api_init', [ self::class, 'register_routes' ] );
	}

	public static function register_routes(): void {
		foreach ( array_keys( self::CHAMPS ) as $route ) {
			register_rest_route(
				PA_Application::ROUTE_NS,
				'/' . $route,
				[
					'methods'             => 'POST',
					'callback'            => [ self::class, 'recevoir' ],
					'permission_callback' => '__return_true', // route publique, protégée plus bas
				]
			);
		}
	}

	/**
	 * Point d'entrée commun : débit, Turnstile, page, champs. Le traitement
	 * propre à chaque route vient ensuite.
	 */
	public static function recevoir( WP_REST_Request $request ): WP_REST_Response {
		$route = trim( (string) preg_replace( '~^.*/~', '', $request->get_route() ), '/' );
		if ( ! isset( self::CHAMPS[ $route ] ) ) {
			return PA_Garde::reponse( 404, 'Formulaire inconnu.' );
		}

		$ip = PA_Garde::ip();
		if ( ! PA_Garde::debit_ok( $ip ) ) {
			return PA_Garde::reponse( 429, PA_Garde::message( 'debit' ) );
		}
		if ( ! PA_Garde::turnstile_ok( (string) $request->get_param( 'turnstile' ), $ip ) ) {
			return PA_Garde::reponse( 400, PA_Garde::message( 'turnstile' ) );
		}

		$page_id = (int) $request->get_param( 'page_id' );
		$page    = get_post( $page_id );
		if ( ! $page || 'publish' !== $page->post_status ) {
			return PA_Garde::reponse( 404, 'Ce formulaire n\'est plus en ligne. Rechargez la page.' );
		}

		$reglages = self::reglages( $route, $page_id );
		$donnees  = self::lire( $route, $request );

		$erreur = self::valider( $route, $donnees, $reglages );
		if ( $erreur ) {
			return $erreur;
		}

		return match ( $route ) {
			'depot-cv'  => self::depot_cv( $donnees, $request, $ip ),
			'employeur' => self::employeur( $donnees, $ip ),
			'contact'   => self::contact( $donnees, $ip ),
		};
	}

	// -----------------------------------------------------------------
	// Lecture et validation
	// -----------------------------------------------------------------

	/**
	 * Lit et assainit tout ce que le contrat déclare, et rien d'autre.
	 *
	 * @return array<string, mixed>
	 */
	public static function lire( string $route, WP_REST_Request $request ): array {
		$out = [];
		foreach ( self::CHAMPS[ $route ] as $nom => $def ) {
			$brut = $request->get_param( $nom );
			$out[ $nom ] = match ( $def['type'] ) {
				'courriel'   => trim( sanitize_text_field( (string) $brut ) ), // validé par erreur_courriel()
				'url'        => esc_url_raw( (string) $brut ),
				'paragraphe' => sanitize_textarea_field( (string) $brut ),
				'case'       => PA_Garde::vrai( $brut ),
				'fichier'    => null, // lu à part, par get_file_params()
				default      => sanitize_text_field( (string) $brut ),
			};
		}
		return $out;
	}

	/**
	 * @param array<string, mixed> $d
	 * @param array<string, mixed> $reglages
	 */
	private static function valider( string $route, array $d, array $reglages ): ?WP_REST_Response {
		foreach ( self::CHAMPS[ $route ] as $nom => $def ) {
			if ( ! $def['requis'] || in_array( $def['type'], [ 'masque', 'turnstile', 'case' ], true ) ) {
				continue;
			}
			if ( '' === (string) $d[ $nom ] ) {
				return PA_Garde::reponse( 422, PA_Garde::message( 'requis' ), [ 'champ' => $nom ] );
			}
		}

		$err = PA_Garde::erreur_courriel( (string) $d['courriel'] );
		if ( $err ) {
			return PA_Garde::reponse( 422, $err, [ 'champ' => 'courriel' ] );
		}
		$err = isset( $d['telephone'] ) ? PA_Garde::erreur_telephone( (string) $d['telephone'] ) : null;
		if ( $err ) {
			return PA_Garde::reponse( 422, $err, [ 'champ' => 'telephone' ] );
		}
		if ( isset( $d['consentement_candidature'] ) && ! $d['consentement_candidature'] ) {
			return PA_Garde::reponse( 422, PA_Garde::message( 'consentement' ), [ 'champ' => 'consentement_candidature' ] );
		}
		if ( isset( $d['consentement_demande'] ) && ! $d['consentement_demande'] ) {
			return PA_Garde::reponse( 422, PA_Garde::message( 'consentement_demande' ), [ 'champ' => 'consentement_demande' ] );
		}

		// Revalidation contre ce que la page déclare.
		if ( 'contact' === $route && ! in_array( $d['sujet'], (array) ( $reglages['sujets'] ?? [] ), true ) ) {
			return PA_Garde::reponse( 422, PA_Garde::message( 'choix' ), [ 'champ' => 'sujet' ] );
		}
		if ( 'depot-cv' === $route && ! in_array( $d['secteur'], (array) ( $reglages['secteurs'] ?? [] ), true ) ) {
			return PA_Garde::reponse( 422, PA_Garde::message( 'choix' ), [ 'champ' => 'secteur' ] );
		}

		return null;
	}

	/**
	 * Réglages de la section, fournis par le thème.
	 *
	 * @return array{sujets?:string[], secteurs?:string[]}
	 */
	public static function reglages( string $route, int $page_id ): array {
		$r = apply_filters( 'pa_formulaire_reglages', [], $route, $page_id );
		return is_array( $r ) ? $r : [];
	}

	/**
	 * Crée la tâche au CRM. Une seule tâche : Bruno responsable, Mélanie
	 * collaboratrice — pas deux tâches, qui seraient traitées deux fois.
	 *
	 * @param array<string, string> $lignes
	 */
	private static function tache( string $route, string $titre, array $lignes, string $consentement = '' ): void {
		$r = apply_filters(
			'pa_crm_responsables',
			[ 'responsable' => self::RESPONSABLE, 'collaborateurs' => self::COLLABORATEURS ],
			$route
		);

		$html = '<p>Reçu sur permalliance.ca le ' . esc_html( wp_date( 'j F Y à H:i' ) ) . '.</p><ul>';
		foreach ( $lignes as $libelle => $valeur ) {
			$v     = '' !== trim( (string) $valeur ) ? (string) $valeur : '—';
			$html .= '<li><strong>' . esc_html( $libelle ) . ' :</strong> ' . nl2br( esc_html( $v ) ) . '</li>';
		}
		$html .= '</ul>';
		if ( '' !== $consentement ) {
			$html .= '<hr><p>' . nl2br( esc_html( $consentement ) ) . '</p>';
		}

		( new PA_CRM_Client() )->create_task(
			[
				'title'         => $titre,
				'description'   => $html,
				'task_type_id'  => self::TYPE_TACHE[ $route ] ?? null,
				'owner_id'      => (int) $r['responsable'],
				'collaborators' => implode( ',', array_map( 'intval', (array) $r['collaborateurs'] ) ),
				'reminder'      => -1,
				'start_date'    => gmdate( 'Y-m-d\TH:i:s\Z' ),
			]
		);
	}

	// -----------------------------------------------------------------
	// Dépôt de CV → candidat au bassin, sans poste rattaché
	// -----------------------------------------------------------------

	/** @param array<string, mixed> $d */
	private static function depot_cv( array $d, WP_REST_Request $request, string $ip ): WP_REST_Response {
		$affichee = (string) $d['consentement_version'];
		if ( ! PA_Consentements::version_affichee_conforme( $affichee ) ) {
			PA_Log::alert( sprintf( '[consentement] Dépôt de CV : version affichée « %s », en vigueur « %s ».', $affichee, PA_Consentements::VERSION ) );
		}

		$files = $request->get_file_params();
		$cv    = $files['cv'] ?? null;
		$tmp   = null;

		if ( $cv && ! empty( $cv['tmp_name'] ) ) {
			$check = PA_Garde::cv_valide( $cv );
			if ( is_string( $check ) ) {
				return PA_Garde::reponse( 422, $check, [ 'champ' => 'cv' ] );
			}
			$tmp = (string) $cv['tmp_name'];
		} elseif ( '' === (string) $d['linkedin'] ) {
			// Décision du 18 septembre : l'exigence reste ; c'est la promesse
			// de la page qui se corrige (« sans CV » ≠ « sans rien »).
			return PA_Garde::reponse( 422, PA_Garde::message( 'cv_ou_linkedin' ), [ 'groupe' => 'cv_linkedin' ] );
		}

		$recu_le = time();

		try {
			$client    = new PA_CRM_Client();
			$candidate = $client->create_candidate(
				[
					'first_name'    => $d['prenom'],
					'last_name'     => $d['nom'],
					'email'         => $d['courriel'],
					'linkedin_url'  => $d['linkedin'] ?: null,
					'custom_fields' => [
						'consent_to_contact' => 'YES',
						'consent_date'       => gmdate( 'Y-m-d', $recu_le ),
						'consent_method'     => 'Formulaire permalliance.ca — dépôt de CV',
						'consent_notes'      => sprintf(
							'Consentement version %s. Bassin de talents : %s.',
							PA_Consentements::VERSION,
							$d['consentement_bassin'] ? 'accepté' : 'refusé'
						),
						'date_sourced'       => gmdate( 'Y-m-d', $recu_le ),
					],
				]
			);

			$slug = (string) ( $candidate['slug'] ?? $candidate['data']['slug'] ?? '' );
			if ( '' === $slug ) {
				throw new RuntimeException( 'Recruit CRM n\'a pas renvoyé d\'identifiant candidat.' );
			}

			if ( $tmp && file_exists( $tmp ) ) {
				$client->upload_resume( $slug, $tmp, (string) ( $cv['name'] ?? 'cv.pdf' ) );
			}

			$client->create_note(
				[
					'related_to'   => $slug,
					'entity_type'  => 'candidate',
					'note_content' => sprintf(
						"Dépôt de CV sur permalliance.ca (aucun poste rattaché)\n\nSecteur d'intérêt : %s\nTéléphone : %s\nBassin de talents : %s\nReçu le %s\n\nMessage :\n%s\n\n---\n%s",
						$d['secteur'],
						$d['telephone'] ?: '—',
						$d['consentement_bassin'] ? 'accepté (conservation 3 ans)' : 'refusé (destruction à la clôture du mandat)',
						wp_date( 'j F Y à H:i', $recu_le ),
						$d['message'] ?: '—',
						PA_Consentements::pour_le_dossier( (bool) $d['consentement_bassin'] )
					),
				]
			);
		} catch ( Throwable $e ) {
			// Pas de file d'attente ici : celle de PA_Application chiffre un
			// format propre à la candidature, et la généraliser touche au seul
			// endroit qui conserve des renseignements. On le dit franchement.
			PA_Log::alert( '[dépôt de CV] ' . $e->getMessage() );
			return PA_Garde::reponse( 503, PA_Garde::message( 'indisponible' ) );
		} finally {
			if ( $tmp && file_exists( $tmp ) ) {
				@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			}
		}

		PA_Garde::debit_compter( $ip );

		return PA_Garde::reponse( 200, 'Profil transmis. Nous vous écrivons dans les 24 heures ouvrables si un poste correspond.' );
	}

	// -----------------------------------------------------------------
	// Demande d'employeur → tâche au CRM, aucun consentement
	// -----------------------------------------------------------------

	/** @param array<string, mixed> $d */
	private static function employeur( array $d, string $ip ): WP_REST_Response {
		try {
			self::tache(
				'employeur',
				sprintf( 'Demande d\'employeur — %s', $d['entreprise'] ),
				[
					'Entreprise'      => $d['entreprise'],
					'Personne'        => $d['prenom'] . ' ' . $d['nom'],
					'Courriel'        => $d['courriel'],
					'Téléphone'       => $d['telephone'],
					'Poste à combler' => $d['poste'],
					'Message'         => $d['message'],
				]
			);
		} catch ( Throwable $e ) {
			PA_Log::alert( '[employeur] ' . $e->getMessage() );
			return PA_Garde::reponse( 503, PA_Garde::message( 'indisponible' ) );
		}

		/*
		 * La spécification du 5 septembre prévoyait aussi un CONTACT au CRM.
		 * Le crochet reste pour l'ajouter sans retoucher cette classe, une fois
		 * le chemin d'API vérifié sur un enregistrement jetable.
		 */
		do_action( 'pa_demande_employeur', $d );

		PA_Garde::debit_compter( $ip );

		return PA_Garde::reponse( 200, 'Demande transmise. Nous vous rappelons dans les 24 heures ouvrables.' );
	}

	// -----------------------------------------------------------------
	// Contact → tâche au CRM, consentement obligatoire
	// -----------------------------------------------------------------

	/** @param array<string, mixed> $d */
	private static function contact( array $d, string $ip ): WP_REST_Response {
		$affichee = (string) $d['consentement_version'];
		if ( ! PA_Consentements::version_affichee_conforme( $affichee ) ) {
			PA_Log::alert( sprintf( '[consentement] Contact : version affichée « %s », en vigueur « %s ».', $affichee, PA_Consentements::VERSION ) );
		}

		try {
			self::tache(
				'contact',
				sprintf( 'Demande de contact — %s — %s %s', $d['sujet'], $d['prenom'], $d['nom'] ),
				[
					'Sujet'     => $d['sujet'],
					'Personne'  => $d['prenom'] . ' ' . $d['nom'],
					'Courriel'  => $d['courriel'],
					'Téléphone' => $d['telephone'],
					'Détails'   => $d['message'],
				],
				PA_Consentements::pour_le_dossier_demande()
			);
		} catch ( Throwable $e ) {
			PA_Log::alert( '[contact] ' . $e->getMessage() );
			return PA_Garde::reponse( 503, PA_Garde::message( 'indisponible' ) );
		}

		PA_Garde::debit_compter( $ip );

		return PA_Garde::reponse( 200, 'Message transmis. Nous vous répondons dans les 24 heures ouvrables.' );
	}
}
