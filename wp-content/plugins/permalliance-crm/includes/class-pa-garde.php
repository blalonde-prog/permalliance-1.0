<?php
/**
 * Garde-fous communs aux quatre routes publiques : débit, Turnstile, IP,
 * validation du CV, messages.
 *
 * Le 19 septembre, PA_Application et PA_Demandes portaient chacune leur copie
 * de ces fonctions — dette notée à l'époque, parce que deux copies finissent
 * par diverger (c'est le mécanisme qui avait produit deux versions de
 * consentement). Elles vivent ici, une seule fois.
 *
 * MESSAGES est la seule source des phrases de refus. Le thème les lit pour sa
 * validation dans le navigateur : le navigateur et le serveur refusent la même
 * chose avec les mêmes mots, par construction.
 *
 * @package Permalliance
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

final class PA_Garde {

	/** Décision du 18 septembre 2026 : 10 Mo, comme l'annoncent les maquettes. */
	public const CV_MAX_OCTETS = 10 * 1024 * 1024;

	public const CV_MIME = [
		'application/pdf',
		'application/msword',
		'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
	];

	private const MAX_PAR_IP = 5; // envois par heure, toutes routes confondues

	/**
	 * Phrases relevées dans la spécification des états du 18 septembre 2026
	 * (section E) quand elle en donne une ; les autres sont signalées « hors
	 * spécification » et attendent une validation.
	 */
	public const MESSAGES = [
		'requis'           => 'Ce champ est obligatoire.',
		'courriel_arobase' => 'Il manque le @ dans l\'adresse.',
		'courriel_domaine' => 'Il manque le domaine après le @ — par exemple gmail.com.',
		'telephone'        => 'Un numéro canadien compte dix chiffres — il en manque %s.',
		'telephone_trop'   => 'Un numéro canadien compte dix chiffres — celui-ci en compte %s.', // calquée sur « telephone »
		'consentement'     => 'Sans cette autorisation, nous ne pouvons pas traiter votre candidature.',
		'cv_ou_linkedin'   => 'Joignez votre CV ou indiquez votre profil LinkedIn — l\'un des deux suffit.',
		'cv_format'        => '« %s » est un fichier .%s. Nous acceptons le PDF, le DOC et le DOCX — le type est lu dans le fichier, pas dans son nom.',
		'cv_taille'        => 'Ce fichier fait %s Mo, la limite est de 10 Mo.',
		// Hors spécification :
		'consentement_demande' => 'Sans cette autorisation, nous ne pouvons pas traiter votre demande.', // calquée sur « consentement »
		'url'              => 'L\'adresse du profil semble invalide.',
		'cv_echec'         => 'Le téléversement du CV a échoué. Réessayez.',
		'choix'            => 'Choisissez une option dans la liste.',
		'debit'            => 'Trop d\'envois depuis cette connexion. Réessayez dans une heure.',
		'turnstile'        => 'Vérification anti-pourriel échouée. Rechargez la page et réessayez.',
		'indisponible'     => 'Le service est momentanément indisponible. Ce que vous avez saisi est conservé : réessayez dans quelques minutes.',
	];

	private const NOMBRES = [ 1 => 'un', 'deux', 'trois', 'quatre', 'cinq', 'six', 'sept', 'huit', 'neuf' ];

	public static function message( string $cle, string ...$args ): string {
		$m = self::MESSAGES[ $cle ] ?? $cle;
		return $args ? vsprintf( $m, $args ) : $m;
	}

	// -----------------------------------------------------------------
	// CV
	// -----------------------------------------------------------------

	/**
	 * Le type réel est lu dans le fichier — jamais l'extension ni le type
	 * déclaré par le navigateur, tous deux triviaux à falsifier.
	 *
	 * @param array<string, mixed> $cv
	 * @return true|string  true, ou le message de refus
	 */
	public static function cv_valide( array $cv ): bool|string {
		if ( ( (int) ( $cv['error'] ?? UPLOAD_ERR_NO_FILE ) ) !== UPLOAD_ERR_OK ) {
			return self::message( 'cv_echec' );
		}
		$taille = (int) ( $cv['size'] ?? 0 );
		if ( $taille > self::CV_MAX_OCTETS ) {
			return self::message( 'cv_taille', self::mo( $taille ) );
		}
		$mime = mime_content_type( (string) $cv['tmp_name'] );
		if ( ! in_array( $mime, self::CV_MIME, true ) ) {
			$nom = sanitize_file_name( (string) ( $cv['name'] ?? 'fichier' ) );
			$ext = strtolower( (string) pathinfo( $nom, PATHINFO_EXTENSION ) ) ?: '?';
			return self::message( 'cv_format', $nom, $ext );
		}
		return true;
	}

	/** 12 999 999 octets → « 12,4 ». Mo binaires, virgule décimale. */
	public static function mo( int $octets ): string {
		return str_replace( '.', ',', sprintf( '%.1f', $octets / 1048576 ) );
	}

	// -----------------------------------------------------------------
	// Turnstile, débit, IP
	// -----------------------------------------------------------------

	/** Turnstile plutôt que reCAPTCHA : pas de témoin, pas d'export hors Québec. */
	public static function turnstile_ok( string $jeton, string $ip ): bool {
		$secret = pa_secret( 'PA_TURNSTILE_SECRET' );
		if ( '' === $secret ) {
			return true; // non configuré en préproduction
		}
		if ( '' === $jeton ) {
			return false;
		}

		$reponse = wp_remote_post(
			'https://challenges.cloudflare.com/turnstile/v0/siteverify',
			[
				'timeout' => 10,
				'body'    => [ 'secret' => $secret, 'response' => $jeton, 'remoteip' => $ip ],
			]
		);

		if ( is_wp_error( $reponse ) ) {
			return false;
		}

		$corps = json_decode( (string) wp_remote_retrieve_body( $reponse ), true );
		return ! empty( $corps['success'] );
	}

	private static function cle_debit( string $ip ): string {
		return 'pa_rate_' . md5( $ip . '|' . gmdate( 'YmdH' ) );
	}

	public static function debit_ok( string $ip ): bool {
		return (int) get_transient( self::cle_debit( $ip ) ) < self::MAX_PAR_IP;
	}

	public static function debit_compter( string $ip ): void {
		$cle = self::cle_debit( $ip );
		set_transient( $cle, ( (int) get_transient( $cle ) ) + 1, HOUR_IN_SECONDS );
	}

	/** L'IP sert au débit et à Turnstile ; elle n'est jamais écrite au dossier. */
	public static function ip(): string {
		foreach ( [ 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR' ] as $entete ) {
			if ( ! empty( $_SERVER[ $entete ] ) ) {
				$brut = explode( ',', (string) $_SERVER[ $entete ] )[0];
				$ip   = filter_var( trim( $brut ), FILTER_VALIDATE_IP );
				if ( $ip ) {
					return $ip;
				}
			}
		}
		return '0.0.0.0';
	}

	public static function vrai( mixed $valeur ): bool {
		return in_array( $valeur, [ true, 1, '1', 'true', 'on', 'oui' ], true );
	}

	/**
	 * Message d'erreur du courriel, ou null s'il est valide. Les deux cas
	 * nommés par la spécification d'abord, la validation de WordPress ensuite.
	 */
	public static function erreur_courriel( string $courriel ): ?string {
		if ( ! str_contains( $courriel, '@' ) ) {
			return self::message( 'courriel_arobase' );
		}
		[ , $domaine ] = explode( '@', $courriel, 2 );
		if ( ! str_contains( $domaine, '.' ) ) {
			return self::message( 'courriel_domaine' );
		}
		return is_email( $courriel ) ? null : self::message( 'courriel_domaine' );
	}

	/**
	 * Message d'erreur du téléphone, ou null. Vide accepté : l'obligation se
	 * juge ailleurs. Dix chiffres, ou onze avec l'indicatif 1.
	 */
	public static function erreur_telephone( string $tel ): ?string {
		$chiffres = preg_replace( '~\D+~', '', $tel ) ?? '';
		if ( 11 === strlen( $chiffres ) && '1' === $chiffres[0] ) {
			$chiffres = substr( $chiffres, 1 );
		}
		$n = strlen( $chiffres );
		if ( 0 === $n || 10 === $n ) {
			return null;
		}
		if ( $n < 10 ) {
			return self::message( 'telephone', self::NOMBRES[ 10 - $n ] );
		}
		return self::message( 'telephone_trop', (string) $n );
	}

	/**
	 * Réponse JSON. `champ` désigne le champ fautif quand il y en a un, pour
	 * que le thème place le message au bon endroit ; `groupe` pour l'exigence
	 * conjointe CV-ou-LinkedIn, qui n'en marque aucun.
	 *
	 * @param array<string, string> $extra
	 */
	public static function reponse( int $statut, string $message, array $extra = [] ): WP_REST_Response {
		return new WP_REST_Response( array_merge( [ 'message' => $message ], $extra ), $statut );
	}
}
