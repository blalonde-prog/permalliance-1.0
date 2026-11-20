<?php
/**
 * Les trois routes qui manquaient : dépôt de CV, demande d'employeur, contact.
 *
 * Décision du 19 septembre 2026 : ces formulaires passent par l'extension, pas
 * par un envoi de courriel côté thème. La frontière Loi 25 reste à un seul
 * endroit, avec le débit, Turnstile et la règle « le site ne détient rien ».
 *
 * ---------------------------------------------------------------------------
 * AUCUN RÉGLAGE NE VOYAGE DANS LE NAVIGATEUR
 * ---------------------------------------------------------------------------
 * L'adresse de réception, la liste des sujets et les secteurs proposés sont
 * des champs de la section, côté serveur. Le formulaire n'envoie que
 * l'identifiant de la page (`page_id`) ; la route relit les réglages par le
 * filtre `pa_formulaire_reglages`, que le thème implémente (c'est lui qui
 * connaît ses champs ACF). Une adresse de réception dans un champ masqué
 * serait offerte aux robots, et modifiable par qui envoie.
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
			'turnstile' => [ 'type' => 'turnstile', 'requis' => true ],
		],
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
			'employeur' => self::employeur( $donnees, $reglages, $ip ),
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
	 * @return array{destinataire?:string, sujets?:string[], secteurs?:string[]}
	 */
	public static function reglages( string $route, int $page_id ): array {
		$r = apply_filters( 'pa_formulaire_reglages', [], $route, $page_id );
		return is_array( $r ) ? $r : [];
	}

	/** Adresse de réception par défaut : réglable, jamais saisie par le visiteur. */
	private static function reception_defaut(): string {
		$adresse = (string) apply_filters( 'pa_courriel_reception', (string) get_option( 'admin_email' ) );
		return is_email( $adresse ) ? $adresse : (string) get_option( 'admin_email' );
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
	// Demande d'employeur → courriel, et crochet pour le CRM
	// -----------------------------------------------------------------

	/**
	 * @param array<string, mixed> $d
	 * @param array<string, mixed> $reglages
	 */
	private static function employeur( array $d, array $reglages, string $ip ): WP_REST_Response {
		$dest = (string) ( $reglages['destinataire'] ?? '' );
		if ( ! is_email( $dest ) ) {
			$dest = self::reception_defaut();
		}

		$envoye = wp_mail(
			$dest,
			sprintf( '[Permalliance] Demande d\'employeur — %s', $d['entreprise'] ),
			self::corps(
				[
					'Entreprise'      => $d['entreprise'],
					'Personne'        => $d['prenom'] . ' ' . $d['nom'],
					'Courriel'        => $d['courriel'],
					'Téléphone'       => $d['telephone'],
					'Poste à combler' => $d['poste'],
					'Message'         => $d['message'],
				]
			),
			[ 'Reply-To: ' . $d['courriel'] ]
		);

		if ( ! $envoye ) {
			PA_Log::alert( '[employeur] Le courriel de notification n\'est pas parti.' );
			return PA_Garde::reponse( 503, PA_Garde::message( 'indisponible' ) );
		}

		/*
		 * La spécification prévoit un contact au CRM : une demande d'employeur
		 * est un début de mandat. PA_CRM_Client n'a pas de create_contact(),
		 * et le chemin d'API n'a pas été vérifié sur un enregistrement jetable.
		 * Le crochet permet de l'ajouter sans retoucher cette classe.
		 */
		do_action( 'pa_demande_employeur', $d );

		PA_Garde::debit_compter( $ip );

		return PA_Garde::reponse( 200, 'Demande transmise. Nous vous rappelons dans les 24 heures ouvrables.' );
	}

	// -----------------------------------------------------------------
	// Contact → courriel seulement
	// -----------------------------------------------------------------

	/** @param array<string, mixed> $d */
	private static function contact( array $d, string $ip ): WP_REST_Response {
		$envoye = wp_mail(
			self::reception_defaut(),
			sprintf( '[Permalliance] %s', $d['sujet'] ),
			self::corps(
				[
					'Sujet'     => $d['sujet'],
					'Personne'  => $d['prenom'] . ' ' . $d['nom'],
					'Courriel'  => $d['courriel'],
					'Téléphone' => $d['telephone'],
					'Détails'   => $d['message'],
				]
			),
			[ 'Reply-To: ' . $d['courriel'] ]
		);

		if ( ! $envoye ) {
			PA_Log::alert( '[contact] Le courriel de notification n\'est pas parti.' );
			return PA_Garde::reponse( 503, PA_Garde::message( 'indisponible' ) );
		}

		PA_Garde::debit_compter( $ip );

		return PA_Garde::reponse( 200, 'Message transmis. Nous vous répondons dans les 24 heures ouvrables.' );
	}

	/** @param array<string, string> $lignes */
	private static function corps( array $lignes ): string {
		$out = [];
		foreach ( $lignes as $libelle => $valeur ) {
			$out[] = $libelle . ' : ' . ( '' !== trim( (string) $valeur ) ? $valeur : '—' );
		}
		$out[] = '';
		$out[] = 'Envoyé depuis permalliance.ca. Aucune copie n\'est conservée sur le site.';
		return implode( "\n", $out );
	}
}
