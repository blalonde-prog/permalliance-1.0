<?php
/**
 * Article en vedette — « Sections/Article en vedette » (297:1317). Champs : source, article, etiquette.
 *
 * @package Permalliance
 */

defined( 'ABSPATH' ) || exit;

$R = PA_Section_Rendu::class;
$id = 'manuel' === ( $r['source'] ?? '' ) && ! empty( $r['article'] )
	? (int) $r['article']
	: (int) ( get_posts( [ 'post_type' => 'post', 'posts_per_page' => 1, 'fields' => 'ids', 'ignore_sticky_posts' => true ] )[0] ?? 0 );
if ( ! $id || 'publish' !== get_post_status( $id ) ) {
	return;
}
$categories = get_the_category( $id );
?>
<article class="pa-vedette">
	<a class="pa-vedette__visuel" href="<?php echo esc_url( get_permalink( $id ) ); ?>" tabindex="-1" aria-hidden="true">
		<?php echo get_the_post_thumbnail( $id, 'large', [ 'loading' => 'lazy' ] ); ?>
	</a>
	<div class="pa-vedette__texte">
		<p class="pa-surtitre"><?php echo $R::t( $r['etiquette'] ?? '' ) ?: 'En vedette'; // phpcs:ignore ?></p>
		<h2 class="pa-titre-grille"><a href="<?php echo esc_url( get_permalink( $id ) ); ?>"><?php echo esc_html( get_the_title( $id ) ); ?></a></h2>
		<p class="pa-discret"><?php echo esc_html( wp_trim_words( get_the_excerpt( $id ), 32, '…' ) ); ?></p>
		<p class="pa-meta"><?php echo esc_html( implode( ' · ', array_filter( [ $categories[0]->name ?? '', get_the_date( 'j F Y', $id ), PA_Section_Rendu::lecture( $id ) ] ) ) ); ?></p>
		<a class="pa-lien-fleche" href="<?php echo esc_url( get_permalink( $id ) ); ?>">Lire l'article <span aria-hidden="true">→</span></a>
	</div>
</article>
