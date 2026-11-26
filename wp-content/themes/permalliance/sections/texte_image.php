<?php
/**
 * Texte et image — « Sections/Texte et image » (295:1259). Champs : surtitre, titre ●, contenu ●, image ●, position_image, bouton. Sur mobile, le visuel passe toujours sous le texte.
 *
 * @package Permalliance
 */

defined( 'ABSPATH' ) || exit;

$R = PA_Section_Rendu::class;
$position = 'gauche' === ( $r['position_image'] ?? '' ) ? 'gauche' : 'droite';
$bouton   = is_array( $r['bouton'] ?? null ) ? [ $r['bouton'] ] : [];
?>
<div class="pa-texte-image pa-texte-image--image-<?php echo esc_attr( $position ); ?>">
	<div class="pa-texte-image__texte">
		<?php echo $R::surtitre( $r['surtitre'] ?? '' ); // phpcs:ignore ?>
		<?php echo $R::titre( $r['titre'] ?? '' ); // phpcs:ignore ?>
		<div class="pa-prose"><?php echo $R::riche( $r['contenu'] ?? '' ); // phpcs:ignore ?></div>
		<?php echo $R::boutons( $bouton ); // phpcs:ignore ?>
	</div>
	<div class="pa-texte-image__visuel"><?php echo $R::image( $r['image'] ?? null, 'pa-texte-image__image' ); // phpcs:ignore ?></div>
</div>
