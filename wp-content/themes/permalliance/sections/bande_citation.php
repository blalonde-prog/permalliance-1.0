<?php
/**
 * Bande citation — « Sections/Bande citation » (346:1422). Champs : citation ●, auteur ●, role, image, position_image. Plein cadre.
 *
 * @package Permalliance
 */

defined( 'ABSPATH' ) || exit;

$R = PA_Section_Rendu::class;
if ( empty( $r['citation'] ) ) {
	return;
}
$position = 'droite' === ( $r['position_image'] ?? '' ) ? 'droite' : 'gauche';
$image    = $R::image( $r['image'] ?? null );
?>
<figure class="pa-citation pa-citation--image-<?php echo esc_attr( $position ); ?><?php echo $image ? '' : ' pa-citation--sans-image'; ?>">
	<?php if ( $image ) : ?>
		<div class="pa-citation__visuel"><?php echo $image; // phpcs:ignore ?></div>
	<?php endif; ?>
	<div class="pa-citation__texte">
		<svg class="pa-citation__guillemet" viewBox="0 0 57 51" aria-hidden="true" focusable="false"><path fill="currentColor" d="M0 51V31.4C0 13.6 8.9 3.1 24.6 0l2.6 6.6C18.6 9.3 14.3 15.2 13.8 24h12.4v27H0Zm30.8 0V31.4C30.8 13.6 39.7 3.1 55.4 0L58 6.6C49.4 9.3 45.1 15.2 44.6 24H57v27H30.8Z"/></svg>
		<blockquote class="pa-citation__citation"><?php echo $R::paragraphes( $r['citation'] ); // phpcs:ignore ?></blockquote>
		<figcaption class="pa-citation__attribution">—<br><?php echo $R::t( $r['auteur'] ?? '' ); // phpcs:ignore ?><?php echo ! empty( $r['role'] ) ? ', ' . $R::t( $r['role'] ) : ''; // phpcs:ignore ?></figcaption>
	</div>
</figure>
