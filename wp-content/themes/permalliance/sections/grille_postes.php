<?php
/**
 * Grille de postes — « Sections/Grille de postes » (280:131). Champs : titre, source, categorie, postes, nombre, afficher_filtres, lien_voir_tout, etat_vide.
 *
 * @package Permalliance
 */

defined( 'ABSPATH' ) || exit;

$R = PA_Section_Rendu::class;
$source = in_array( $r['source'] ?? '', [ 'recents', 'categorie', 'manuel' ], true ) ? $r['source'] : 'recents';
$nombre = max( 1, min( 12, (int) ( $r['nombre'] ?? 3 ) ) );
$args   = [ 'post_type' => 'poste', 'post_status' => 'publish', 'posts_per_page' => $nombre, 'no_found_rows' => true ];

// Un poste comblé reste en ligne (sa page garde son lien) mais ne s'affiche dans aucune grille.
$args['meta_query'] = [ [ 'key' => '_pa_comble', 'compare' => 'NOT EXISTS' ] ];

if ( 'categorie' === $source && ! empty( $r['categorie'] ) ) {
	$args['tax_query'] = [ [ 'taxonomy' => 'poste_categorie', 'terms' => array_map( 'intval', (array) $r['categorie'] ) ] ];
} elseif ( 'manuel' === $source ) {
	$args['post__in']       = array_map( 'intval', (array) ( $r['postes'] ?? [] ) ) ?: [ 0 ];
	$args['orderby']        = 'post__in';
	$args['posts_per_page'] = count( $args['post__in'] );
}
if ( is_singular( 'poste' ) ) {
	$args['post__not_in'] = [ get_the_ID() ]; // « postes similaires » : jamais la fiche elle-même
}

$postes = post_type_exists( 'poste' ) ? get_posts( $args ) : [];
$lien   = $R::href( $r['lien_voir_tout'] ?? null );
?>
<?php echo $R::titre( $r['titre'] ?? '' ); // phpcs:ignore ?>
<?php if ( $postes ) : ?>
	<?php if ( ! empty( $r['afficher_filtres'] ) ) : ?>
		<?php get_template_part( 'pieces/filtres', null, [ 'objets' => $postes, 'taxonomie' => 'poste_categorie' ] ); ?>
	<?php endif; ?>
	<ul class="pa-grille pa-grille--3 pa-postes" role="list" data-pa-filtrable>
		<?php foreach ( $postes as $poste ) : ?>
			<?php get_template_part( 'pieces/carte-poste', null, [ 'poste' => $poste ] ); ?>
		<?php endforeach; ?>
	</ul>
<?php endif; ?>
<?php get_template_part( 'pieces/etat-vide', null, [ 'message' => (string) ( $r['etat_vide'] ?? '' ), 'cache' => (bool) $postes, 'type' => 'postes' ] ); ?>
<?php if ( $lien ) : ?>
	<p class="pa-voir-tout"><a class="pa-bouton"<?php echo $lien; // phpcs:ignore ?>><?php echo esc_html( (string) ( $r['lien_voir_tout']['title'] ?? '' ) ?: 'Voir tous les postes' ); ?></a></p>
<?php endif; ?>
