<?php
/**
 * Cartes-listes — « Sections/Cartes-listes » (305:1222). Champs : titre ●, colonnes, items ● (numero, titre ●, liste ●).
 *
 * @package Permalliance
 */

defined( 'ABSPATH' ) || exit;

$R = PA_Section_Rendu::class;
$colonnes = '2' === (string) ( $r['colonnes'] ?? '' ) ? '2' : '3';
$items    = array_values( array_filter( (array) ( $r['items'] ?? [] ), 'is_array' ) );
?>
<div class="pa-entete-section pa-entete-section--etroite">
	<?php echo $R::titre( $r['titre'] ?? '' ); // phpcs:ignore ?>
</div>
<ul class="pa-grille pa-grille--<?php echo esc_attr( $colonnes ); ?>" role="list">
	<?php foreach ( $items as $i => $item ) : ?>
		<li class="pa-carte-liste pa-fonce">
			<span class="pa-carte-liste__numero"><?php echo '' !== trim( (string) ( $item['numero'] ?? '' ) ) ? $R::t( $item['numero'] ) : esc_html( str_pad( (string) ( $i + 1 ), 2, '0', STR_PAD_LEFT ) ); // phpcs:ignore ?></span>
			<h3 class="pa-titre-carte"><?php echo $R::t( $item['titre'] ?? '' ); // phpcs:ignore ?></h3>
			<ul class="pa-carte-liste__liste">
				<?php foreach ( $R::lignes( $item['liste'] ?? '' ) as $ligne ) : ?>
					<li><?php echo esc_html( $ligne ); ?></li>
				<?php endforeach; ?>
			</ul>
		</li>
	<?php endforeach; ?>
</ul>
