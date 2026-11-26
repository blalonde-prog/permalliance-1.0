<?php
/**
 * Sommaire d'article — « Gabarit/Sommaire d'article » (307:1204). Champs : titre ●, source, entrees (texte ●, ancre ●).
 * En mode auto, les entrées viennent des H2 du contenu ; les id des H2 sont posés par
 * PA_Section_Rendu::ancres_h2(), avec la MÊME fonction ancre_de().
 *
 * @package Permalliance
 */

defined( 'ABSPATH' ) || exit;

$R = PA_Section_Rendu::class;
$entrees = [];
if ( 'manuel' === ( $r['source'] ?? 'auto' ) ) {
	foreach ( (array) ( $r['entrees'] ?? [] ) as $e ) {
		if ( is_array( $e ) && ! empty( $e['texte'] ) && ! empty( $e['ancre'] ) ) {
			$entrees[] = [ (string) $e['texte'], sanitize_title( (string) $e['ancre'] ) ];
		}
	}
} else {
	preg_match_all( '~<h2[^>]*>(.*?)</h2>~is', (string) get_post_field( 'post_content', (int) ( $contexte['post_id'] ?? 0 ) ), $m );
	foreach ( $m[1] as $h2 ) {
		$texte     = wp_strip_all_tags( $h2 );
		$entrees[] = [ $texte, $R::ancre_de( $texte ) ];
	}
}
if ( ! $entrees ) {
	return;
}
?>
<nav class="pa-sommaire" aria-labelledby="pa-sommaire-titre">
	<p class="pa-surtitre" id="pa-sommaire-titre"><?php echo $R::t( $r['titre'] ?? '' ) ?: 'Ce que vous allez lire'; // phpcs:ignore ?></p>
	<ol class="pa-sommaire__liste">
		<?php foreach ( $entrees as [ $texte, $ancre ] ) : ?>
			<li><a href="#<?php echo esc_attr( $ancre ); ?>"><?php echo esc_html( $texte ); ?></a></li>
		<?php endforeach; ?>
	</ol>
</nav>
