<?php
/**
 * Logos partenaires — « Sections/Logos partenaires » (308:278). Champs : titre, logos ● (image ●, nom ●, lien), niveaux_de_gris.
 *
 * @package Permalliance
 */

defined( 'ABSPATH' ) || exit;

$R = PA_Section_Rendu::class;
$logos = array_filter( (array) ( $r['logos'] ?? [] ), static fn( $l ) => is_array( $l ) && ! empty( $l['image'] ) );
if ( ! $logos ) {
	return;
}
$gris = ! empty( $r['niveaux_de_gris'] );
?>
<?php echo $R::titre( $r['titre'] ?? '', 'h2', 'pa-titre-carte' ); // phpcs:ignore ?>
<ul class="pa-logos<?php echo $gris ? ' pa-logos--gris' : ''; ?>" role="list">
	<?php foreach ( $logos as $logo ) : ?>
		<li class="pa-logo">
			<?php $url = ! empty( $logo['lien'] ) ? esc_url( (string) $logo['lien'] ) : ''; ?>
			<?php if ( $url ) : ?><a href="<?php echo $url; // phpcs:ignore ?>" rel="noopener" target="_blank"><?php endif; ?>
			<?php
			echo wp_get_attachment_image( (int) ( $logo['image']['ID'] ?? 0 ), 'medium', false, [ 'alt' => (string) ( $logo['nom'] ?? '' ), 'loading' => 'lazy' ] ); // phpcs:ignore
			?>
			<?php if ( $url ) : ?></a><?php endif; ?>
		</li>
	<?php endforeach; ?>
</ul>
