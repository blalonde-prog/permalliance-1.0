<?php
/**
 * Réglages des formulaires, fournis à l'extension permalliance-crm par le
 * filtre `pa_formulaire_reglages`.
 *
 * Le formulaire n'envoie que l'identifiant de la page. L'extension relit ici,
 * côté serveur, ce que la section déclare : les sujets du formulaire de contact
 * et les secteurs du dépôt de CV. Elle refuse ensuite tout sujet ou secteur
 * absent de ces listes. Rien de ceci ne voyage dans le navigateur.
 *
 * Le thème est le seul à connaître ses champs ACF : c'est pourquoi la lecture
 * vit ici et non dans l'extension.
 *
 * @package Permalliance
 */

defined( 'ABSPATH' ) || exit;

/** Route de l'extension → layout ACF de la section. */
const PA_ROUTES_LAYOUTS = [
	'contact'   => 'formulaire_contact',
	'depot-cv'  => 'formulaire_depot_cv',
	'employeur' => 'formulaire_employeur',
];

/**
 * Première section du type voulu sur la page.
 *
 * @return array<string, mixed>|null
 */
function pa_section_formulaire( int $page_id, string $layout ): ?array {
	if ( ! function_exists( 'get_field' ) ) {
		return null;
	}
	foreach ( (array) get_field( 'sections', $page_id ) as $r ) {
		if ( is_array( $r ) && $layout === ( $r['acf_fc_layout'] ?? '' ) ) {
			return $r;
		}
	}
	return null;
}

add_filter(
	'pa_formulaire_reglages',
	static function ( array $reglages, string $route, int $page_id ): array {
		$r = pa_section_formulaire( $page_id, PA_ROUTES_LAYOUTS[ $route ] ?? '' );
		if ( ! $r ) {
			return $reglages;
		}

		if ( 'formulaire_contact' === $r['acf_fc_layout'] ) {
			$reglages['sujets'] = array_values(
				array_filter( array_map( static fn( $s ) => is_array( $s ) ? trim( (string) ( $s['libelle'] ?? '' ) ) : '', (array) ( $r['sujets'] ?? [] ) ) )
			);
		}

		if ( 'formulaire_depot_cv' === $r['acf_fc_layout'] ) {
			$noms = [];
			foreach ( (array) ( $r['secteurs'] ?? [] ) as $id ) {
				$terme = get_term( (int) $id, 'poste_categorie' );
				if ( $terme instanceof WP_Term ) {
					$noms[] = $terme->name;
				}
			}
			$reglages['secteurs'] = $noms;
		}

		return $reglages;
	},
	10,
	3
);
