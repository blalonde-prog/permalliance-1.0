<?php
/**
 * Grille d'articles — « Sections/Grille d'articles » (292:1208). Champs : titre, source, categorie, articles, nombre, afficher_filtres, exclure_vedette, etat_vide.
 *
 * @package Permalliance
 */

defined( 'ABSPATH' ) || exit;

$R = PA_Section_Rendu::class;
$source = in_array( $r['source'] ?? '', [ 'recents', 'categorie', 'manuel' ], true ) ? $r['source'] : 'recents';
$nombre = max( 1, min( 12, (int) ( $r['nombre'] ?? 3 ) ) );
$args   = [ 'post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => $nombre, 'no_found_rows' => true, 'ignore_sticky_posts' => true ];

if ( 'categorie' === $source && ! empty( $r['categorie'] ) ) {
	$args['cat'] = (int) ( is_array( $r['categorie'] ) ? reset( $r['categorie'] ) : $r['categorie'] );
} elseif ( 'manuel' === $source ) {
	$args['post__in']       = array_map( 'intval', (array) ( $r['articles'] ?? [] ) ) ?: [ 0 ];
	$args['orderby']        = 'post__in';
	$args['posts_per_page'] = count( $args['post__in'] );
}
$exclus = [];
if ( ! empty( $r['exclure_vedette'] ) && 'manuel' !== $source ) {
	$exclus = get_posts( [ 'post_type' => 'post', 'posts_per_page' => 1, 'fields' => 'ids', 'ignore_sticky_posts' => true ] );
}
if ( is_singular( 'post' ) ) {
	$exclus[] = get_the_ID(); // « À lire ensuite » : jamais l'article lui-même
}
if ( $exclus ) {
	$args['post__not_in'] = $exclus;
}
$articles = get_posts( $args );
?>
<?php echo $R::titre( $r['titre'] ?? '', 'h2', 'pa-titre-grille' ); // phpcs:ignore ?>
<?php if ( $articles ) : ?>
	<?php if ( ! empty( $r['afficher_filtres'] ) ) : ?>
		<?php get_template_part( 'pieces/filtres', null, [ 'objets' => $articles, 'taxonomie' => 'category' ] ); ?>
	<?php endif; ?>
	<ul class="pa-grille pa-grille--3 pa-articles" role="list" data-pa-filtrable>
		<?php foreach ( $articles as $article ) : ?>
			<?php get_template_part( 'pieces/carte-article', null, [ 'article' => $article ] ); ?>
		<?php endforeach; ?>
	</ul>
<?php endif; ?>
<?php get_template_part( 'pieces/etat-vide', null, [ 'message' => (string) ( $r['etat_vide'] ?? '' ), 'cache' => (bool) $articles, 'type' => 'articles' ] ); ?>
