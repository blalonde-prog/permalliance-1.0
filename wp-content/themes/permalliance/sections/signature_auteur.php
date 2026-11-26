<?php
/**
 * Signature d'auteur — « Gabarit/Signature d'auteur » (307:1234). Champs : auteur ●, photo, nom ●, fonction, lien_linkedin.
 *
 * @package Permalliance
 */

defined( 'ABSPATH' ) || exit;

$R = PA_Section_Rendu::class;
$nom = trim( (string) ( $r['nom'] ?? '' ) );
if ( '' === $nom && ! empty( $r['auteur'] ) ) {
	$nom = (string) get_the_author_meta( 'display_name', (int) $r['auteur'] );
}
if ( '' === $nom ) {
	return;
}
$photo = $R::image( $r['photo'] ?? null, 'pa-signature__photo', 'thumbnail' );
?>
<div class="pa-signature">
	<?php echo $photo ?: '<span class="pa-signature__photo" aria-hidden="true"></span>'; // phpcs:ignore ?>
	<div class="pa-signature__identite">
		<p class="pa-signature__nom"><?php echo esc_html( $nom ); ?></p>
		<?php if ( ! empty( $r['fonction'] ) ) : ?>
			<p class="pa-signature__fonction"><?php echo $R::t( $r['fonction'] ); // phpcs:ignore ?></p>
		<?php endif; ?>
		<?php if ( ! empty( $r['lien_linkedin'] ) ) : ?>
			<a class="pa-signature__lien" href="<?php echo esc_url( (string) $r['lien_linkedin'] ); ?>" rel="noopener" target="_blank">Voir son profil LinkedIn <span aria-hidden="true">→</span></a>
		<?php endif; ?>
	</div>
</div>
