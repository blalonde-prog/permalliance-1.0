<?php
/**
 * Traduction d'une fiche Recruit CRM en contenu publiable.
 *
 * C'est la pièce critique du plugin pour la confidentialité client. Elle
 * fonctionne en LISTE BLANCHE : seuls les champs énumérés ici franchissent la
 * passerelle. Ajouter un champ est un geste délibéré ; en oublier un est sans
 * conséquence. L'inverse — une liste noire — laisse passer tout nouveau champ
 * que Recruit CRM ajoutera un jour à sa réponse.
 *
 * @package Permalliance
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

final class PA_Mapper {

	/** Seuls ces champs sont lus. Tout le reste de la réponse est ignoré. */
	public const ALLOWED = [
		'slug', 'name', 'jdText', 'createdOn', 'updatedOn',
		'city', 'state', 'country',
		'jobType', 'jobTypeLabel', 'remote',
		'annualSalaryMin', 'annualSalaryMax', 'salaryType', 'currencyCountry', 'symbol',
		'minExperienceInYears', 'maxExperienceInYears', 'qualification',
		'jobCategory', 'jobSkill', 'noOfOpenings',
		'jobStatus', 'customColumn5', 'showCompany',
	];

	/**
	 * Champs dont la présence dans un poste publié serait une fuite.
	 * Utilisée uniquement par les tests et le contrôle de cohérence : la
	 * défense réelle est la liste blanche ci-dessus.
	 */
	public const FORBIDDEN = [
		'companyName', 'companyAddress', 'companyWebsite', 'companyCity', 'companyLogo',
		'contactName', 'contactEmail', 'contactNumber', 'contactTitle', 'contactPhoto',
		'billRate', 'payRate', 'customColumn2', 'customColumn3',
	];

	/**
	 * Mode de travail. Les valeurs 0/1/2 sont celles observées dans le compte
	 * Permalliance ; la correspondance est à confirmer côté CRM avant la mise
	 * en ligne — d'où le filtre.
	 */
	private const REMOTE = [
		'0' => 'Présentiel',
		'1' => 'Télétravail',
		'2' => 'Hybride',
	];

	/** jobType Recruit CRM → employmentType schema.org */
	private const EMPLOYMENT = [
		'fulltime'      => 'FULL_TIME',
		'parttime'      => 'PART_TIME',
		'contract'      => 'CONTRACTOR',
		'selfemployed'  => 'CONTRACTOR',
		'internship'    => 'INTERN',
		'apprenticeship'=> 'INTERN',
		'freelance'     => 'CONTRACTOR',
	];

	/**
	 * Un poste est-il publiable ? Trois conditions cumulatives.
	 * Le drapeau du CRM reste le seul juge : rien n'est public par défaut.
	 */
	public static function is_publishable( array $job ): bool {
		$flag   = strtoupper( trim( (string) ( $job['customColumn5'] ?? '' ) ) );
		$status = (int) ( $job['jobStatus'] ?? -1 );

		return 'YES' === $flag && 1 === $status && '' !== trim( (string) ( $job['name'] ?? '' ) );
	}

	/**
	 * Réduit la réponse brute à ce qui a le droit d'exister sur le site.
	 *
	 * @return array<string, mixed>
	 */
	public static function to_public( array $job ): array {
		$safe = array_intersect_key( $job, array_flip( self::ALLOWED ) );

		$created = (int) ( $safe['createdOn'] ?? 0 );
		$updated = (int) ( $safe['updatedOn'] ?? 0 );

		$city    = self::clean( (string) ( $safe['city'] ?? '' ) );
		$region  = self::clean( (string) ( $safe['state'] ?? 'Québec' ) );
		$country = self::clean( (string) ( $safe['country'] ?? 'Canada' ) );

		$mode = self::REMOTE[ (string) ( $safe['remote'] ?? '0' ) ] ?? 'Présentiel';

		$out = [
			'crm_slug'     => (string) ( $safe['slug'] ?? '' ),
			'titre'        => self::clean( (string) ( $safe['name'] ?? '' ) ),
			'description'  => self::sanitize_description( (string) ( $safe['jdText'] ?? '' ) ),
			'date_posted'  => $created ?: $updated,
			'date_maj'     => $updated ?: $created,
			'ville'        => $city,
			'region'       => $region,
			'pays'         => $country,
			'mode'         => $mode,
			'categorie'    => self::normalize_category( (string) ( $safe['jobCategory'] ?? '' ) ),
			'competences'  => self::split_list( (string) ( $safe['jobSkill'] ?? '' ) ),
			'type_emploi'  => self::employment_type( (string) ( $safe['jobType'] ?? '' ) ),
			'type_libelle' => self::clean( (string) ( $safe['jobTypeLabel'] ?? '' ) ),
			'exp_min'      => max( 0, (int) ( $safe['minExperienceInYears'] ?? 0 ) ),
			'postes'       => max( 1, (int) ( $safe['noOfOpenings'] ?? 1 ) ),
			'salaire'      => self::salary( $safe ),
			'valid_through'=> self::valid_through( $updated ?: $created ),
		];

		/**
		 * Dernier filet : si un champ interdit s'est glissé dans la sortie,
		 * on refuse la fiche plutôt que de publier une fuite.
		 */
		foreach ( self::FORBIDDEN as $forbidden ) {
			if ( array_key_exists( $forbidden, $out ) ) {
				throw new RuntimeException( "Champ interdit dans la sortie publique : {$forbidden}" );
			}
		}

		return $out;
	}

	// -----------------------------------------------------------------
	// Salaire
	// -----------------------------------------------------------------

	/**
	 * Décision prise le 30 août 2026 : la fourchette est publiée.
	 * Les 11 postes ouverts du CRM en portaient une, donc aucun cas vide
	 * n'est attendu — mais le code ne le suppose pas.
	 *
	 * @return array{min:int,max:int,devise:string,unite:string}|null
	 */
	private static function salary( array $safe ): ?array {
		$min = (int) ( $safe['annualSalaryMin'] ?? 0 );
		$max = (int) ( $safe['annualSalaryMax'] ?? 0 );

		if ( $min <= 0 && $max <= 0 ) {
			return null;
		}
		if ( $min > 0 && $max > 0 && $min > $max ) {
			[ $min, $max ] = [ $max, $min ];
		}

		$unit = match ( strtolower( (string) ( $safe['salaryType'] ?? 'annual' ) ) ) {
			'hourly'  => 'HOUR',
			'daily'   => 'DAY',
			'weekly'  => 'WEEK',
			'monthly' => 'MONTH',
			default   => 'YEAR',
		};

		// `symbol` vaut « $CAD » dans le compte Permalliance : on n'en garde
		// que le code ISO, seule forme que schema.org accepte.
		$symbol   = strtoupper( (string) ( $safe['symbol'] ?? '' ) );
		$currency = preg_match( '/\b([A-Z]{3})\b/', $symbol, $m ) ? $m[1] : 'CAD';

		return [
			'min'    => $min,
			'max'    => $max ?: $min,
			'devise' => $currency,
			'unite'  => $unit,
		];
	}

	// -----------------------------------------------------------------
	// Date d'expiration
	// -----------------------------------------------------------------

	/**
	 * Recruit CRM ne porte aucune date d'expiration. On la dérive de la
	 * dernière mise à jour plutôt que de la création : l'audit a montré des
	 * postes ouverts créés sept mois plus tôt, qu'une base sur `createdOn`
	 * aurait déclarés périmés alors qu'ils sont bien actifs.
	 *
	 * La vraie solution reste un champ date dans le CRM. Ceci est le
	 * compromis en attendant.
	 */
	private static function valid_through( int $reference ): int {
		$days = (int) apply_filters( 'pa_validthrough_days', 90 );
		$days = max( 7, min( 365, $days ) );

		return ( $reference ?: time() ) + ( $days * DAY_IN_SECONDS );
	}

	// -----------------------------------------------------------------
	// Description
	// -----------------------------------------------------------------

	/**
	 * Nettoie la description publique.
	 *
	 * Deux passes :
	 *  1. Retire le bloc « pour postuler, écrivez à … » et toute adresse
	 *     courriel. Permalliance a décidé que les candidatures passent par le
	 *     formulaire ; une fiche qui invite à écrire contourne le consentement
	 *     Loi 25 et la trace au dossier.
	 *  2. Restreint le HTML à ce qu'une description doit contenir.
	 *
	 * Ce filet ne remplace pas le nettoyage des fiches dans le CRM : un filtre
	 * qui devine où couper finira par couper la mauvaise chose. Il est là pour
	 * qu'une fiche oubliée ne publie pas une adresse.
	 */
	public static function sanitize_description( string $html ): string {
		if ( '' === trim( $html ) ) {
			return '';
		}

		// 1a. Section d'appel à candidature par courriel, titre compris.
		$html = (string) preg_replace(
			'~<h[1-6][^>]*>\s*(?:pour\s+)?(?:soumettre|postuler|envoyer)[^<]{0,80}</h[1-6]>.*?(?=<h[1-6]|$)~isu',
			'',
			$html
		);

		// 1b. Liens mailto et adresses en clair, où qu'ils soient restés.
		$html = (string) preg_replace( '~<a[^>]+href=["\']mailto:[^"\']*["\'][^>]*>.*?</a>~isu', '', $html );
		$html = (string) preg_replace( '~[\w.\-+]+@[\w.\-]+\.[A-Za-z]{2,}~u', '', $html );

		// 1c. Paragraphes devenus vides après la coupe.
		$html = (string) preg_replace( '~<p[^>]*>(?:\s|&nbsp;|<br\s*/?>|<strong>\s*</strong>)*</p>~iu', '', $html );

		$allowed = [
			'p' => [], 'br' => [], 'strong' => [], 'b' => [], 'em' => [], 'i' => [],
			'ul' => [], 'ol' => [], 'li' => [],
			'h2' => [], 'h3' => [], 'h4' => [],
			'blockquote' => [], 'hr' => [],
		];

		// Le <h1> de la fiche CRM répète le titre du poste : le gabarit pose
		// déjà un h1, on rétrograde pour ne pas en avoir deux.
		$html = (string) preg_replace( '~<(/?)h1([^>]*)>~i', '<$1h2$2>', $html );

		return trim( wp_kses( $html, $allowed ) );
	}

	// -----------------------------------------------------------------
	// Normalisation
	// -----------------------------------------------------------------

	/**
	 * L'audit a trouvé « administration » et « Administration »,
	 * « comptabilité » et « Finance et comptabilité », et trois fiches sans
	 * catégorie. On normalise ici pour que la taxonomie du site tienne, tout
	 * en signalant les cas vides dans le journal de synchronisation.
	 */
	public static function normalize_category( string $raw ): string {
		$raw = self::clean( $raw );
		if ( '' === $raw ) {
			return '';
		}

		$key = strtolower( remove_accents( $raw ) );
		$key = trim( preg_replace( '~[^a-z]+~', ' ', $key ) ?? '' );

		$map = [
			'administration'          => 'Administration',
			'comptabilite'            => 'Finance et comptabilité',
			'finance et comptabilite' => 'Finance et comptabilité',
			'logistique'              => 'Logistique',
			'mecanique'               => 'Mécanique',
			'atelier mecanique'       => 'Mécanique',
			'ventes'                  => 'Ventes',
			'estimation'              => 'Estimation',
		];

		$map = apply_filters( 'pa_categories_map', $map );

		return $map[ $key ] ?? ucfirst( $raw );
	}

	private static function employment_type( string $raw ): string {
		$key = strtolower( preg_replace( '~[^a-z]+~i', '', $raw ) ?? '' );
		return self::EMPLOYMENT[ $key ] ?? 'FULL_TIME';
	}

	/** @return string[] */
	private static function split_list( string $raw ): array {
		$parts = array_map( 'trim', explode( ',', $raw ) );
		return array_values( array_filter( $parts, static fn( $p ) => '' !== $p ) );
	}

	private static function clean( string $value ): string {
		return trim( wp_strip_all_tags( html_entity_decode( $value, ENT_QUOTES, 'UTF-8' ) ) );
	}
}
