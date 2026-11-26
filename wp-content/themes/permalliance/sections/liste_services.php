<?php
/**
 * Liste de services — « Sections/Liste de services » (303:1326). Champs : titre ●, chapo, colonnes, items ● (icone ●, libelle ●, lien).
 *
 * @package Permalliance
 */

defined( 'ABSPATH' ) || exit;

$R = PA_Section_Rendu::class;
$colonnes = in_array( (string) ( $r['colonnes'] ?? '' ), [ '1', '2', '3' ], true ) ? (string) $r['colonnes'] : '2';
$items    = array_filter( (array) ( $r['items'] ?? [] ), 'is_array' );
?>
<div class="pa-entete-section pa-entete-section--etroite">
	<?php echo $R::titre( $r['titre'] ?? '' ); // phpcs:ignore ?>
	<?php if ( ! empty( $r['chapo'] ) ) : ?>
		<p class="pa-chapo"><?php echo $R::t( $r['chapo'] ); // phpcs:ignore ?></p>
	<?php endif; ?>
</div>
<ul class="pa-grille pa-grille--<?php echo esc_attr( $colonnes ); ?> pa-services" role="list">
	<?php foreach ( $items as $item ) : ?>
		<?php $href = $R::href( $item['lien'] ?? null ); ?>
		<li class="pa-service">
			<?php echo $R::icone( $item['icone'] ?? null ); // phpcs:ignore ?>
			<span class="pa-titre-carte">
				<?php if ( $href ) : ?><a<?php echo $href; // phpcs:ignore ?>><?php endif; ?>
				<?php echo $R::t( $item['libelle'] ?? '' ); // phpcs:ignore ?>
				<?php if ( $href ) : ?></a><?php endif; ?>
			</span>
		</li>
	<?php endforeach; ?>
</ul>
