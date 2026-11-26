<?php
/**
 * Encadré À retenir — « Gabarit/Encadré À retenir » (307:1219). Champs : titre ●, points ● (texte ●, 3 à 5).
 *
 * @package Permalliance
 */

defined( 'ABSPATH' ) || exit;

$R = PA_Section_Rendu::class;
$points = array_filter( array_map( static fn( $p ) => is_array( $p ) ? trim( (string) ( $p['texte'] ?? '' ) ) : '', (array) ( $r['points'] ?? [] ) ) );
if ( ! $points ) {
	return;
}
?>
<aside class="pa-a-retenir pa-fonce" aria-labelledby="pa-a-retenir-titre">
	<p class="pa-surtitre" id="pa-a-retenir-titre"><?php echo $R::t( $r['titre'] ?? '' ) ?: 'À retenir'; // phpcs:ignore ?></p>
	<ul class="pa-a-retenir__liste">
		<?php foreach ( $points as $point ) : ?>
			<li><?php echo esc_html( $point ); ?></li>
		<?php endforeach; ?>
	</ul>
</aside>
