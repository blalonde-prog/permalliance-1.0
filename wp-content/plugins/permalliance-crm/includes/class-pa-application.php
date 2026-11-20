<?php
/**
 * Réception d'une candidature et transmission à Recruit CRM.
 *
 * ---------------------------------------------------------------------------
 * RÈGLE ABSOLUE : le site ne conserve rien.
 * ---------------------------------------------------------------------------
 * Pas de CV dans la médiathèque, pas de candidat en base, pas de journal
 * contenant des coordonnées. Le CV transite par un fichier temporaire, part
 * vers le CRM, puis est détruit — succès ou échec.
 *
 * L'UNIQUE exception est la file d'attente de secours : si Recruit CRM est
 * injoignable, on ne peut décemment pas dire « réessayez » à quelqu'un qui
 * vient de téléverser son CV. La candidature est alors chiffrée, déposée hors
 * de la racine web, retentée automatiquement, et purgée au plus tard après
 * 72 heures. Cette exception est bornée et documentée dans la politique.
 *
 * ---------------------------------------------------------------------------
 * CONSENTEMENT (Loi 25, lignes directrices 2023-1 de la CAI)
 * ---------------------------------------------------------------------------
 * Deux consentements distincts et séparément cochables :
 *   · candidature à CE poste — requis pour envoyer ;
 *   · versement au bassin de talents — facultatif, et il commande la durée de
 *     conservation (3 ans avec, destruction à la clôture du mandat sans).
 * Aucune case pré-cochée. Les textes et leur version vivent dans
 * PA_Consentements (décision du 18 septembre 2026) : la version est lue côté
 * serveur au moment de la transmission, jamais reprise du formulaire, et les
 * paragraphes intégraux sont recopiés dans la note au dossier.
 *
 * @package Permalliance
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

final class PA_Application {

	public const ROUTE_NS   = 'permalliance/v1';
	public const ROUTE_PATH = '/candidature';

	/**
	 * Paramètres lus par la route. Le thème rend exactement ces champs, ni
	 * plus ni moins (décision du 19 septembre 2026 : on ne demande que ce qui
	 * se rend). `consentement_version` est comparé, jamais consigné.
	 */
	public const CHAMPS = [
		'poste_id'                 => [ 'type' => 'masque', 'requis' => true ],
		'prenom'                   => [ 'type' => 'texte', 'requis' => true ],
		'nom'                      => [ 'type' => 'texte', 'requis' => true ],
		'courriel'                 => [ 'type' => 'courriel', 'requis' => true ],
		'linkedin'                 => [ 'type' => 'url', 'requis' => false ],
		'message'                  => [ 'type' => 'paragraphe', 'requis' => false ],
		'cv'                       => [ 'type' => 'fichier', 'requis' => false ],
		'consentement_candidature' => [ 'type' => 'case', 'requis' => true ],
		'consentement_bassin'      => [ 'type' => 'case', 'requis' => false ],
		'consentement_version'     => [ 'type' => 'masque', 'requis' => false ],
		'turnstile'                => [ 'type' => 'turnstile', 'requis' => true ],
	];

	private const QUEUE_TTL   = 72 * HOUR_IN_SECONDS;
	private const RETRY_HOOK  = 'pa_retry_candidatures';

	public static function boot(): void {
		add_action( 'rest_api_init', [ self::class, 'register_route' ] );
		add_action( self::RETRY_HOOK, [ self::class, 'process_queue' ] );

		if ( ! wp_next_scheduled( self::RETRY_HOOK ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::RETRY_HOOK );
		}
	}

	public static function register_route(): void {
		register_rest_route(
			self::ROUTE_NS,
			self::ROUTE_PATH,
			[
				'methods'             => 'POST',
				'callback'            => [ self::class, 'handle' ],
				'permission_callback' => '__return_true', // route publique, protégée plus bas
			]
		);
	}

	public static function handle( WP_REST_Request $request ): WP_REST_Response {
		$ip = PA_Garde::ip();

		if ( ! PA_Garde::debit_ok( $ip ) ) {
			return self::reply( 429, PA_Garde::message( 'debit' ) );
		}

		// 1. Anti-pourriel — Turnstile plutôt que reCAPTCHA : pas de témoin,
		//    donc pas de dépendance au consentement aux témoins.
		if ( ! PA_Garde::turnstile_ok( (string) $request->get_param( 'turnstile' ), $ip ) ) {
			return self::reply( 400, PA_Garde::message( 'turnstile' ) );
		}

		// 2. Le poste doit exister, être publié et ne pas être comblé.
		$post_id = (int) $request->get_param( 'poste_id' );
		$post    = get_post( $post_id );

		if ( ! $post || PA_Poste::CPT !== $post->post_type || 'publish' !== $post->post_status ) {
			return self::reply( 404, 'Ce poste n\'est plus affiché.' );
		}
		if ( PA_Poste::is_comble( $post_id ) ) {
			return self::reply( 409, 'Ce poste vient d\'être comblé. Consultez nos postes ouverts.' );
		}

		$job_slug = (string) get_post_meta( $post_id, PA_Poste::M_CRM_SLUG, true );
		if ( '' === $job_slug ) {
			return self::reply( 500, 'Ce poste n\'est pas relié au système de suivi. Écrivez-nous.' );
		}

		// 3. Champs et consentements.
		$prenom = sanitize_text_field( (string) $request->get_param( 'prenom' ) );
		$nom    = sanitize_text_field( (string) $request->get_param( 'nom' ) );
		// Lu tel quel pour que le message d'erreur nomme ce qui manque ;
		// erreur_courriel() exige ensuite une adresse valide.
		$email  = trim( sanitize_text_field( (string) $request->get_param( 'courriel' ) ) );
		$msg    = sanitize_textarea_field( (string) $request->get_param( 'message' ) );
		$li     = esc_url_raw( (string) $request->get_param( 'linkedin' ) );

		$consent_cand   = PA_Garde::vrai( $request->get_param( 'consentement_candidature' ) );
		$consent_bassin = PA_Garde::vrai( $request->get_param( 'consentement_bassin' ) );

		if ( '' === $prenom ) {
			return self::reply( 422, PA_Garde::message( 'requis' ), [ 'champ' => 'prenom' ] );
		}
		if ( '' === $nom ) {
			return self::reply( 422, PA_Garde::message( 'requis' ), [ 'champ' => 'nom' ] );
		}
		$err = PA_Garde::erreur_courriel( $email );
		if ( $err ) {
			return self::reply( 422, $err, [ 'champ' => 'courriel' ] );
		}
		if ( ! $consent_cand ) {
			return self::reply( 422, PA_Garde::message( 'consentement' ), [ 'champ' => 'consentement_candidature' ] );
		}

		// Version affichée : comparée, jamais consignée. Un écart signale une
		// page servie depuis un cache périmé. La candidature est transmise
		// quand même — la refuser punirait la personne pour un défaut du
		// site — mais l'écart est journalisé pour qu'on vide le cache.
		$affichee = sanitize_text_field( (string) $request->get_param( 'consentement_version' ) );
		if ( ! PA_Consentements::version_affichee_conforme( $affichee ) ) {
			PA_Log::alert(
				sprintf(
					'[consentement] Version affichée « %s » différente de la version en vigueur « %s » — vérifier le cache de page.',
					$affichee,
					PA_Consentements::VERSION
				)
			);
		}

		// 4. CV : un fichier ou un profil LinkedIn, au moins l'un des deux.
		$files = $request->get_file_params();
		$cv    = $files['cv'] ?? null;
		$tmp   = null;

		if ( $cv && ! empty( $cv['tmp_name'] ) ) {
			$check = PA_Garde::cv_valide( $cv );
			if ( is_string( $check ) ) {
				return self::reply( 422, $check, [ 'champ' => 'cv' ] );
			}
			$tmp = $cv['tmp_name'];
		} elseif ( '' === $li ) {
			// Exigence conjointe : le message va au groupe, aucun champ n'est fautif.
			return self::reply( 422, PA_Garde::message( 'cv_ou_linkedin' ), [ 'groupe' => 'cv_linkedin' ] );
		}

		$payload = [
			'prenom'         => $prenom,
			'nom'            => $nom,
			'courriel'       => $email,
			'message'        => $msg,
			'linkedin'       => $li,
			'job_slug'       => $job_slug,
			'poste_titre'    => get_the_title( $post ),
			'poste_id'       => $post_id,
			'consent_bassin' => $consent_bassin,
			'consent_ver'    => PA_Consentements::VERSION,
			'recu_le'        => time(),
			'cv_nom'         => $cv['name'] ?? '',
		];

		try {
			self::transmit( $payload, $tmp );
			PA_Garde::debit_compter( $ip );
			self::notify_slack( $payload );

			return self::reply( 200, 'Candidature transmise. Nous vous rappelons dans les 24 heures ouvrables.' );

		} catch ( Throwable $e ) {
			// Recruit CRM injoignable : on met de côté plutôt que de perdre.
			$queued = self::enqueue( $payload, $tmp );
			self::alert_admin( $e->getMessage(), $queued );

			return self::reply(
				202,
				'Candidature reçue. Un incident technique retarde son enregistrement ; elle sera traitée automatiquement, sans action de votre part.'
			);
		} finally {
			if ( $tmp && file_exists( $tmp ) ) {
				@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			}
		}
	}

	// -----------------------------------------------------------------
	// Transmission
	// -----------------------------------------------------------------

	/** @param array<string, mixed> $p */
	private static function transmit( array $p, ?string $tmp ): void {
		$client = new PA_CRM_Client();

		$candidate = $client->create_candidate(
			[
				'first_name'   => $p['prenom'],
				'last_name'    => $p['nom'],
				'email'        => $p['courriel'],
				'linkedin_url' => $p['linkedin'] ?: null,
				// Champs Loi 25 définis dans Recruit CRM.
				'custom_fields' => [
					'consent_to_contact' => 'YES',
					'consent_date'       => gmdate( 'Y-m-d', $p['recu_le'] ),
					'consent_method'     => 'Formulaire permalliance.ca',
					'consent_notes'      => sprintf(
						'Consentement version %s. Bassin de talents : %s.',
						$p['consent_ver'],
						$p['consent_bassin'] ? 'accepté' : 'refusé'
					),
					'date_sourced'       => gmdate( 'Y-m-d', $p['recu_le'] ),
				],
			]
		);

		$candidate_slug = (string) ( $candidate['slug'] ?? $candidate['data']['slug'] ?? '' );
		if ( '' === $candidate_slug ) {
			throw new RuntimeException( 'Recruit CRM n\'a pas renvoyé d\'identifiant candidat.' );
		}

		if ( $tmp && file_exists( $tmp ) ) {
			$client->upload_resume( $candidate_slug, $tmp, (string) ( $p['cv_nom'] ?: 'cv.pdf' ) );
		}

		$client->assign_candidate_to_job( $candidate_slug, $p['job_slug'] );

		$client->create_note(
			[
				'related_to'   => $candidate_slug,
				'entity_type'  => 'candidate',
				'note_content' => sprintf(
					"Candidature déposée sur permalliance.ca\n\nPoste : %s\nBassin de talents : %s\nConsentement : version %s, %s\n\nMessage du candidat :\n%s\n\n---\n%s",
					$p['poste_titre'],
					$p['consent_bassin'] ? 'accepté (conservation 3 ans)' : 'refusé (destruction à la clôture du mandat)',
					$p['consent_ver'],
					wp_date( 'j F Y à H:i', $p['recu_le'] ),
					$p['message'] ?: '—',
					PA_Consentements::pour_le_dossier( (bool) $p['consent_bassin'] )
				),
			]
		);
	}

	// -----------------------------------------------------------------
	// Notification Slack — volontairement minimale
	// -----------------------------------------------------------------

	/**
	 * Poste, prénom + initiale, heure, lien vers le dossier. Pas de
	 * coordonnées : multiplier les endroits où vivent les renseignements d'un
	 * candidat, c'est multiplier les endroits à purger dans trois ans.
	 *
	 * @param array<string, mixed> $p
	 */
	private static function notify_slack( array $p ): void {
		$hook = pa_secret( 'PA_SLACK_WEBHOOK' );
		if ( '' === $hook ) {
			return;
		}

		$initiale = mb_substr( (string) $p['nom'], 0, 1 ) . '.';

		wp_remote_post(
			$hook,
			[
				'timeout'  => 8,
				'blocking' => false,
				'headers'  => [ 'Content-Type' => 'application/json' ],
				'body'     => wp_json_encode(
					[
						'text' => sprintf(
							"*Nouvelle candidature* — %s\n%s %s · %s%s",
							$p['poste_titre'],
							$p['prenom'],
							$initiale,
							wp_date( 'H:i', $p['recu_le'] ),
							$p['consent_bassin'] ? ' · bassin accepté' : ''
						),
					]
				),
			]
		);
	}

	// -----------------------------------------------------------------
	// File d'attente de secours
	// -----------------------------------------------------------------

	private static function queue_dir(): string {
		$dir = WP_CONTENT_DIR . '/pa-file-attente';

		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
			// Ceinture et bretelles : Apache, et un index pour tout le reste.
			file_put_contents( $dir . '/.htaccess', "Require all denied\n" );
			file_put_contents( $dir . '/index.php', "<?php // Silence.\n" );
		}

		return $dir;
	}

	private static function key(): string {
		// AUTH_KEY est déjà un secret propre au site, jamais versionné.
		return hash( 'sha256', AUTH_KEY . '|pa-file-attente', true );
	}

	/** @param array<string, mixed> $p */
	private static function enqueue( array $p, ?string $tmp ): string {
		$id  = wp_generate_uuid4();
		$dir = self::queue_dir();

		if ( $tmp && file_exists( $tmp ) ) {
			$p['cv_b64'] = base64_encode( (string) file_get_contents( $tmp ) );
		}

		$plain = (string) wp_json_encode( $p );

		if ( function_exists( 'sodium_crypto_secretbox' ) ) {
			$nonce   = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$cipher  = sodium_crypto_secretbox( $plain, $nonce, self::key() );
			$content = base64_encode( $nonce . $cipher );
		} else {
			$iv      = random_bytes( 16 );
			$cipher  = (string) openssl_encrypt( $plain, 'aes-256-cbc', self::key(), OPENSSL_RAW_DATA, $iv );
			$content = base64_encode( $iv . $cipher );
		}

		file_put_contents( $dir . '/' . $id . '.enc', $content, LOCK_EX );
		sodium_memzero( $plain );

		return $id;
	}

	/** Retente les candidatures en attente, purge celles qui ont dépassé 72 h. */
	public static function process_queue(): void {
		$dir = self::queue_dir();
		foreach ( glob( $dir . '/*.enc' ) ?: [] as $file ) {

			if ( filemtime( $file ) < time() - self::QUEUE_TTL ) {
				self::shred( $file );
				self::alert_admin( 'Une candidature en attente a dépassé 72 heures et a été détruite.', basename( $file ) );
				continue;
			}

			$p = self::decrypt( $file );
			if ( ! $p ) {
				self::shred( $file );
				continue;
			}

			$tmp = null;
			if ( ! empty( $p['cv_b64'] ) ) {
				$tmp = wp_tempnam( 'pa-cv' );
				file_put_contents( $tmp, base64_decode( (string) $p['cv_b64'] ) );
				unset( $p['cv_b64'] );
			}

			try {
				self::transmit( $p, $tmp );
				self::notify_slack( $p );
				self::shred( $file );
			} catch ( Throwable $e ) {
				// On laisse en file : la prochaine passe réessaiera.
			} finally {
				if ( $tmp && file_exists( $tmp ) ) {
					@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
				}
			}
		}
	}

	/** @return array<string, mixed>|null */
	private static function decrypt( string $file ): ?array {
		$blob = base64_decode( (string) file_get_contents( $file ), true );
		if ( false === $blob ) {
			return null;
		}

		if ( function_exists( 'sodium_crypto_secretbox_open' ) ) {
			$n     = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
			$plain = sodium_crypto_secretbox_open( substr( $blob, $n ), substr( $blob, 0, $n ), self::key() );
		} else {
			$plain = openssl_decrypt( substr( $blob, 16 ), 'aes-256-cbc', self::key(), OPENSSL_RAW_DATA, substr( $blob, 0, 16 ) );
		}

		if ( ! is_string( $plain ) ) {
			return null;
		}

		$data = json_decode( $plain, true );
		return is_array( $data ) ? $data : null;
	}

	/** Écrase avant de supprimer : un unlink laisse les octets sur le disque. */
	private static function shred( string $file ): void {
		if ( ! file_exists( $file ) ) {
			return;
		}
		$size = filesize( $file ) ?: 0;
		if ( $size > 0 ) {
			file_put_contents( $file, str_repeat( "\0", $size ) );
		}
		@unlink( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}

	// -----------------------------------------------------------------
	// Alertes et réponses (débit, Turnstile, CV : voir PA_Garde)
	// -----------------------------------------------------------------

	private static function alert_admin( string $message, string $reference ): void {
		PA_Log::alert( sprintf( '[candidature] %s (réf. %s)', $message, $reference ) );

		wp_mail(
			get_option( 'admin_email' ),
			'[Permalliance] Candidature en attente',
			sprintf(
				"Une candidature n'a pas pu être transmise à Recruit CRM.\n\n%s\nRéférence : %s\n\nElle est chiffrée en file d'attente et sera retentée toutes les heures. Sans succès après 72 heures, elle sera détruite.",
				$message,
				$reference
			)
		);
	}

	/** @param array<string, string> $extra */
	private static function reply( int $status, string $message, array $extra = [] ): WP_REST_Response {
		return PA_Garde::reponse( $status, $message, $extra );
	}
}
