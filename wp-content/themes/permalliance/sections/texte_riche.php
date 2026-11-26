<?php
/**
 * Bloc de texte — « Sections/Bloc de texte » (292:1215). Champs : titre, contenu ●, mesure, ancre (posée par l'enveloppe en id).
 *
 * @package Permalliance
 */

defined( 'ABSPATH' ) || exit;

$R = PA_Section_Rendu::class;
$mesure = 'large' === ( $r['mesure'] ?? '' ) ? 'large' : 'etroite';
$contenu = $R::riche( $r['contenu'] ?? '' );
if ( '' === $contenu ) {
	return;
}
?>
<div class="pa-texte-riche pa-texte-riche--<?php echo esc_attr( $mesure ); ?>">
	<?php echo $R::titre( $r['titre'] ?? '', 'h2', 'pa-titre-composant' ); // phpcs:ignore ?>
	<div class="pa-prose"><?php echo $contenu; // phpcs:ignore ?></div>
</div>
