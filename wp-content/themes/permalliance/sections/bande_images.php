<?php
/**
 * Bande d'images — « Sections/Bande d'images » (347:1330). Champs : images ● (4 à 8), hauteur.
 *
 * @package Permalliance
 */

defined( 'ABSPATH' ) || exit;

$R = PA_Section_Rendu::class;
$images = array_filter( (array) ( $r['images'] ?? [] ), 'is_array' );
if ( ! $images ) {
	return;
}
$hauteur = 'compacte' === ( $r['hauteur'] ?? '' ) ? 'compacte' : 'normale';
?>
<div class="pa-bande-images pa-bande-images--<?php echo esc_attr( $hauteur ); ?>">
	<?php foreach ( $images as $img ) : ?>
		<?php echo $R::image( $img, 'pa-bande-images__image', 'medium_large' ); // phpcs:ignore ?>
	<?php endforeach; ?>
</div>
