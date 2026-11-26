<?php
/**
 * Bande CTA — « Sections/Bande CTA » (268:42). Champs : titre ●, sous_titre, bouton.
 *
 * @package Permalliance
 */

defined( 'ABSPATH' ) || exit;

$R = PA_Section_Rendu::class;
$bouton = is_array( $r['bouton'] ?? null ) ? $r['bouton'] : [];
?>
<div class="pa-cta pa-fonce">
	<div class="pa-cta__texte">
		<h2 class="pa-titre-grille"><?php echo $R::t( $r['titre'] ?? '' ); // phpcs:ignore ?></h2>
		<?php if ( ! empty( $r['sous_titre'] ) ) : ?>
			<p class="pa-cta__sous-titre"><?php echo $R::t( $r['sous_titre'] ); // phpcs:ignore ?></p>
		<?php endif; ?>
	</div>
	<?php if ( ! empty( $bouton['libelle'] ) && $R::href( $bouton['lien'] ?? null ) ) : ?>
		<a class="pa-bouton pa-bouton--primaire"<?php echo $R::href( $bouton['lien'] ); // phpcs:ignore ?>><?php echo $R::t( $bouton['libelle'] ); // phpcs:ignore ?></a>
	<?php endif; ?>
</div>
