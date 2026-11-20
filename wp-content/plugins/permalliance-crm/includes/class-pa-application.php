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
 * Aucune case pré-cochée. La version du texte affiché est transmise au CRM :
 * c'est la seule chose qui protège si le texte change et qu'une demande arrive
 * deux ans plus tard.
 *
 * @package Permalliance
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

final class PA_Application {

	public const ROUTE_NS   = 'permalliance/v1';
	public const ROUTE_PATH = '/candidature';

	/** Version du texte de consentement affiché. À incrémenter à chaque retouche. */
	public const CONSENT_VERSION = '2026-08-28';

	private const MAX_BYTES   = 8 * MB_IN_BYTES;
	private const MAX_PAR_IP  = 5;          // par heure
	private const QUEUE_TTL   = 72 * HOUR_IN_SECONDS;
	private const RETRY_HOOK  = 'pa_retry_candidatures';

	private const MIME_OK = [
		'application/pdf',
		'application/msword',
		'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
	];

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
		$ip = self::client_ip();

		if ( ! self::rate_ok( $ip ) ) {
			return self::reply( 429, 'Trop de candidatures envoyées depuis cette connexion. Réessayez dans une heure.' );
		}

		// 1. Anti-pourriel — Turnstile plutôt que reCAPTCHA : pas de témoin,
		//    donc pas de dépendance au consentement aux témoins.
		if ( ! self::turnstile_ok( (string) $request->get_param( 'turnstile' ), $ip ) ) {
			return self::reply( 400, 'Vérification anti-pourriel échouée. Rechargez la page et réessayez.' );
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
		$email  = sanitize_email( (string) $request->get_param( 'courriel' ) );
		$msg    = sanitize_textarea_field( (string) $request->get_param( 'message' ) );
		$li     = esc_url_raw( (string) $request->get_param( 'linkedin' ) );

		$consent_cand   = self::truthy( $request->get_param( 'consentement_candidature' ) );
		$consent_bassin = self::truthy( $request->get_param( 'consentement_bassin' ) );

		if ( '' === $prenom || '' === $nom ) {
			return self::reply( 422, 'Le prénom et le nom sont requis.' );
		}
		if ( ! is_email( $email ) ) {
			return self::reply( 422, 'L\'adresse courriel semble invalide.' );
		}
		if ( ! $consent_cand ) {
			return self::reply( 422, 'Sans votre consentement, nous ne pouvons pas traiter votre candidature.' );
		}

		// 4. CV : un fichier ou un profil LinkedIn, au moins l'un des deux.
		$files = $request->get_file_params();
		$cv    = $files['cv'] ?? null;
		$tmp   = null;

		if ( $cv && ! empty( $cv['tmp_name'] ) ) {
			$check = self::validate_cv( $cv );
			if ( is_string( $check ) ) {
				return self::reply( 422, $check );
			}
			$tmp = $cv['tmp_name'];
		} elseif ( '' === $li ) {
			return self::reply( 422, 'Joignez votre CV ou indiquez votre profil LinkedIn.' );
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
			'consent_ver'    => self::CONSENT_VERSION,
			'recu_le'        => time(),
			'cv_nom'         => $cv['name'] ?? '',
		];

		try {
			self::transmit( $payload, $tmp );
			self::bump_rate( $ip );
			self::notify_slack( $payload );

			return self::reply( 200, 'Candidature reçue. Merci — nous revenons vers vous si votre profil correspond.' );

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
					"Candidature déposée sur permalliance.ca\n\nPoste : %s\nBassin de talents : %s\nConsentement : version %s, %s\n\nMessage du candidat :\n%s",
					$p['poste_titre'],
					$p['consent_bassin'] ? 'accepté (conservation 3 ans)' : 'refusé (destruction à la clôture du mandat)',
					$p['consent_ver'],
					wp_date( 'j F Y à H:i', $p['recu_le'] ),
					$p['message'] ?: '—'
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
	// Validation et garde-fous
	// -----------------------------------------------------------------

	/** @param array<string, mixed> $cv @return true|string */
	private static function validate_cv( array $cv ): bool|string {
		if ( ( (int) ( $cv['error'] ?? UPLOAD_ERR_NO_FILE ) ) !== UPLOAD_ERR_OK ) {
			return 'Le téléversement du CV a échoué. Réessayez.';
		}
		if ( (int) ( $cv['size'] ?? 0 ) > self::MAX_BYTES ) {
			return 'Le CV dépasse 8 Mo.';
		}

		// Le type réel, lu dans le fichier — jamais l'extension ni le type
		// déclaré par le navigateur, tous deux triviaux à falsifier.
		$mime = mime_content_type( (string) $cv['tmp_name'] );
		if ( ! in_array( $mime, self::MIME_OK, true ) ) {
			return 'Format non accepté. Envoyez un PDF, un .doc ou un .docx.';
		}

		return true;
	}

	private static function turnstile_ok( string $token, string $ip ): bool {
		$secret = pa_secret( 'PA_TURNSTILE_SECRET' );
		if ( '' === $secret ) {
			return true; // non configuré en préproduction
		}
		if ( '' === $token ) {
			return false;
		}

		$response = wp_remote_post(
			'https://challenges.cloudflare.com/turnstile/v0/siteverify',
			[
				'timeout' => 10,
				'body'    => [ 'secret' => $secret, 'response' => $token, 'remoteip' => $ip ],
			]
		);

		if ( is_wp_error( $response ) ) {
			return false;
		}

		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		return ! empty( $body['success'] );
	}

	private static function rate_key( string $ip ): string {
		return 'pa_rate_' . md5( $ip . '|' . gmdate( 'YmdH' ) );
	}

	private static function rate_ok( string $ip ): bool {
		return (int) get_transient( self::rate_key( $ip ) ) < self::MAX_PAR_IP;
	}

	private static function bump_rate( string $ip ): void {
		$key = self::rate_key( $ip );
		set_transient( $key, ( (int) get_transient( $key ) ) + 1, HOUR_IN_SECONDS );
	}

	/** L'IP sert au débit et à Turnstile ; elle n'est jamais écrite au dossier. */
	private static function client_ip(): string {
		foreach ( [ 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR' ] as $header ) {
			if ( ! empty( $_SERVER[ $header ] ) ) {
				$raw = explode( ',', (string) $_SERVER[ $header ] )[0];
				$ip  = filter_var( trim( $raw ), FILTER_VALIDATE_IP );
				if ( $ip ) {
					return $ip;
				}
			}
		}
		return '0.0.0.0';
	}

	private static function truthy( mixed $value ): bool {
		return in_array( $value, [ true, 1, '1', 'true', 'on', 'oui' ], true );
	}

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

	private static function reply( int $status, string $message ): WP_REST_Response {
		return new WP_REST_Response( [ 'message' => $message ], $status );
	}
}
