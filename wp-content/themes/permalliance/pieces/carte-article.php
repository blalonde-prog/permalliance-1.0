<?php
/**
 * Carte d'article — « Organismes/Carte d'article » (230:18). Visuel 16:9, catégorie et date,
 * titre, chapô, signature, durée de lecture, lien. Créneaux de titre et de chapô fixes.
 *
 * @package Permalliance
 * @var array{article: WP_Post} $args
 */

defined( 'ABSPATH' ) || exit;

$a = $args['article'] ?? null;
if ( ! $a instanceof WP_Post ) {
	return;
}
$cats = get_the_category( $a->ID );
$url  = get_permalink( $a );
?>
<li class="pa-carte-article" data-pa-termes="<?php echo esc_attr( implode( ' ', wp_list_pluck( $cats, 'slug' ) ) ); ?>">
	<a class="pa-carte-article__visuel" href="<?php echo esc_url( $url ); ?>" tabindex="-1" aria-hidden="true">
		<?php echo get_the_post_thumbnail( $a, 'medium_large', [ 'loading' => 'lazy' ] ); ?>
	</a>
	<div class="pa-carte-article__texte">
		<p class="pa-meta"><?php echo esc_html( implode( ' · ', array_filter( [ $cats[0]->name ?? '', get_the_date( 'j F Y', $a ) ] ) ) ); ?></p>
		<h3 class="pa-titre-composant"><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( get_the_title( $a ) ); ?></a></h3>
		<p class="pa-corps-s pa-discret"><?php echo esc_html( wp_trim_words( get_the_excerpt( $a ), 24, '…' ) ); ?></p>
	</div>
	<div class="pa-carte-article__meta">
		<p class="pa-corps-s"><?php echo esc_html( get_the_author_meta( 'display_name', (int) $a->post_author ) ); ?></p>
		<p class="pa-accent pa-discret"><?php echo esc_html( PA_Section_Rendu::lecture( $a->ID ) ); ?></p>
	</div>
	<a class="pa-lien-fleche" href="<?php echo esc_url( $url ); ?>" aria-label="<?php echo esc_attr( 'Lire l\'article : ' . get_the_title( $a ) ); ?>">Lire l'article <span aria-hidden="true">→</span></a>
</li>
