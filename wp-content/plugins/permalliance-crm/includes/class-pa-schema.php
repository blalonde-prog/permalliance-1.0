<?php
/**
 * Balisage JobPosting.
 *
 * Écrit par le thème, jamais par une extension SEO : laisser Rank Math ou
 * Yoast générer aussi du JobPosting produit deux blocs concurrents sur la même
 * page. Pensez à désactiver leur schéma pour ce type de contenu.
 *
 * Décisions encodées ici, prises le 30 août 2026 :
 *  · hiringOrganization.name = "confidential", conformément à la documentation
 *    Google pour une agence agissant pour un employeur anonyme ;
 *  · baseSalary est émis — la fourchette du CRM devient publique.
 *
 * @package Permalliance
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

final class PA_Schema {

	public static function boot(): void {
		add_action( 'wp_head', [ self::class, 'output' ], 5 );
		add_action( 'template_redirect', [ self::class, 'gone' ] );
	}

	/**
	 * Une fiche retirée depuis longtemps répond 410 : c'est l'un des trois
	 * moyens que Google accepte pour expirer une offre, et le seul qui
	 * convienne une fois la page vidée de son intérêt.
	 */
	public static function gone(): void {
		if ( ! is_singular( PA_Poste::CPT ) ) {
			return;
		}
		$post = get_queried_object();
		if ( $post instanceof WP_Post && 'draft' === $post->post_status ) {
			status_header( 410 );
		}
	}

	public static function output(): void {
		if ( ! is_singular( PA_Poste::CPT ) ) {
			return;
		}

		$post = get_queried_object();
		if ( ! $post instanceof WP_Post ) {
			return;
		}

		// Poste comblé : la page reste, le balisage part. C'est le deuxième
		// moyen accepté par Google, et celui qui préserve le lien.
		if ( PA_Poste::is_comble( $post->ID ) ) {
			return;
		}

		$data = self::build( $post );
		if ( ! $data ) {
			return;
		}

		printf(
			'<script type="application/ld+json">%s</script>' . "\n",
			wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE )
		);
	}

	/** @return array<string, mixed>|null */
	private static function build( WP_Post $post ): ?array {
		$titre       = get_the_title( $post );
		$description = apply_filters( 'the_content', $post->post_content );

		if ( '' === trim( $titre ) || '' === trim( wp_strip_all_tags( $description ) ) ) {
			return null; // Sans titre ni description, le balisage serait invalide.
		}

		$posted = (int) get_post_meta( $post->ID, PA_Poste::M_POSTED, true );
		$valid  = (int) get_post_meta( $post->ID, PA_Poste::M_VALID, true );

		$villes = wp_get_object_terms( $post->ID, PA_Poste::TAX_VILLE, [ 'fields' => 'names' ] );
		$ville  = is_array( $villes ) && $villes ? (string) $villes[0] : '';

		$modes = wp_get_object_terms( $post->ID, PA_Poste::TAX_MODE, [ 'fields' => 'names' ] );
		$mode  = is_array( $modes ) && $modes ? (string) $modes[0] : 'Présentiel';

		$data = [
			'@context'    => 'https://schema.org',
			'@type'       => 'JobPosting',
			'title'       => $titre,
			'description' => $description,
			'datePosted'  => gmdate( 'c', $posted ?: (int) get_post_time( 'U', true, $post ) ),
			'identifier'  => [
				'@type' => 'PropertyValue',
				'name'  => 'Permalliance',
				'value' => (string) get_post_meta( $post->ID, PA_Poste::M_CRM_SLUG, true ),
			],

			/*
			 * Google : « If the organization is hiring anonymously (for example,
			 * a staffing agency on behalf of an anonymous employer), use the
			 * confidential value for the hiringOrganization.name field. »
			 * C'est exactement le cas de Permalliance.
			 */
			'hiringOrganization' => [
				'@type' => 'Organization',
				'name'  => 'confidential',
			],

			'employmentType' => 'FULL_TIME',
			'directApply'    => true, // la candidature se termine sur cette page
		];

		if ( $valid ) {
			$data['validThrough'] = gmdate( 'c', $valid );
		}

		// jobLocation : la ville, jamais l'adresse civique du client.
		if ( 'Télétravail' !== $mode ) {
			$data['jobLocation'] = [
				'@type'   => 'Place',
				'address' => array_filter(
					[
						'@type'           => 'PostalAddress',
						'addressLocality' => $ville,
						'addressRegion'   => 'QC',
						'addressCountry'  => 'CA',
					]
				),
			];
		}

		if ( 'Présentiel' !== $mode ) {
			$data['jobLocationType']              = 'TELECOMMUTE';
			$data['applicantLocationRequirements'] = [
				'@type' => 'Country',
				'name'  => 'Canada',
			];
		}

		$salaire = PA_Poste::salaire( $post->ID );
		if ( $salaire ) {
			$data['baseSalary'] = [
				'@type'    => 'MonetaryAmount',
				'currency' => $salaire['devise'],
				'value'    => array_filter(
					[
						'@type'    => 'QuantitativeValue',
						'minValue' => $salaire['min'],
						'maxValue' => $salaire['max'] !== $salaire['min'] ? $salaire['max'] : null,
						'unitText' => $salaire['unite'],
					],
					static fn( $v ) => null !== $v
				),
			];
		}

		$exp = (int) get_post_meta( $post->ID, PA_Poste::M_EXP_MIN, true );
		if ( $exp > 0 ) {
			$data['experienceRequirements'] = [
				'@type'              => 'OccupationalExperienceRequirements',
				'monthsOfExperience' => $exp * 12,
			];
		}

		$ouvertures = (int) get_post_meta( $post->ID, PA_Poste::M_POSTES, true );
		if ( $ouvertures > 1 ) {
			$data['totalJobOpenings'] = $ouvertures;
		}

		return apply_filters( 'pa_jobposting_schema', $data, $post );
	}
}
