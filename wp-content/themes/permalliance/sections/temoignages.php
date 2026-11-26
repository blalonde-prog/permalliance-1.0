<?php
/**
 * Témoignages — « Sections/Témoignages » (301:1240). Champs : surtitre, titre ●, colonnes, items ● (portrait ●, citation ●, nom ●, role).
 *
 * @package Permalliance
 */

defined( 'ABSPATH' ) || exit;

$R = PA_Section_Rendu::class;
$colonnes = '2' === (string) ( $r['colonnes'] ?? '' ) ? '2' : '3';
$items    = array_filter( (array) ( $r['items'] ?? [] ), 'is_array' );
?>
<div class="pa-entete-section">
	<?php echo $R::surtitre( $r['surtitre'] ?? '' ); // phpcs:ignore ?>
	<?php echo $R::titre( $r['titre'] ?? '', 'h2', 'pa-titre-affichage' ); // phpcs:ignore ?>
</div>
<ul class="pa-grille pa-grille--<?php echo esc_attr( $colonnes ); ?>" role="list">
	<?php foreach ( $items as $item ) : ?>
		<li class="pa-temoignage">
			<figure>
				<?php echo $R::image( $item['portrait'] ?? null, 'pa-temoignage__portrait', 'medium_large' ); // phpcs:ignore ?>
				<div class="pa-temoignage__plaque">
					<blockquote class="pa-temoignage__citation pa-accent"><?php echo $R::paragraphes( $item['citation'] ?? '' ); // phpcs:ignore ?></blockquote>
					<figcaption class="pa-temoignage__attribution">
						<strong><?php echo $R::t( $item['nom'] ?? '' ); // phpcs:ignore ?></strong>
						<?php if ( ! empty( $item['role'] ) ) : ?><span><?php echo $R::t( $item['role'] ); // phpcs:ignore ?></span><?php endif; ?>
					</figcaption>
				</div>
			</figure>
		</li>
	<?php endforeach; ?>
</ul>
