<?php
/**
 * Grille de secteurs — « Sections/Grille de secteurs » (297:1310). Champs : surtitre, titre ●, colonnes, items ● (icone ●, titre ●, description, lien).
 *
 * @package Permalliance
 */

defined( 'ABSPATH' ) || exit;

$R = PA_Section_Rendu::class;
$colonnes = in_array( (string) ( $r['colonnes'] ?? '' ), [ '2', '3', '4' ], true ) ? (string) $r['colonnes'] : '2';
$items    = array_filter( (array) ( $r['items'] ?? [] ), 'is_array' );
?>
<div class="pa-entete-section">
	<?php echo $R::surtitre( $r['surtitre'] ?? '' ); // phpcs:ignore ?>
	<?php echo $R::titre( $r['titre'] ?? '' ); // phpcs:ignore ?>
</div>
<ul class="pa-grille pa-grille--<?php echo esc_attr( $colonnes ); ?>" role="list">
	<?php foreach ( $items as $item ) : ?>
		<?php $href = $R::href( $item['lien'] ?? null ); ?>
		<li class="pa-carte-secteur pa-fonce">
			<?php echo $R::icone( $item['icone'] ?? null ); // phpcs:ignore ?>
			<h3 class="pa-titre-carte">
				<?php if ( $href ) : ?><a class="pa-lien-carte"<?php echo $href; // phpcs:ignore ?>><?php endif; ?>
				<?php echo $R::t( $item['titre'] ?? '' ); // phpcs:ignore ?>
				<?php if ( $href ) : ?></a><?php endif; ?>
			</h3>
			<?php if ( ! empty( $item['description'] ) ) : ?>
				<p class="pa-corps-s"><?php echo $R::t( $item['description'] ); // phpcs:ignore ?></p>
			<?php endif; ?>
		</li>
	<?php endforeach; ?>
</ul>
