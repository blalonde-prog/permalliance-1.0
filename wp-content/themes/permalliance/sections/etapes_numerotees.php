<?php
/**
 * Étapes numérotées — « Sections/Étapes numérotées » (293:1256). Champs : surtitre, titre ●, colonnes, etapes (titre ●, description). Numérotation automatique.
 *
 * @package Permalliance
 */

defined( 'ABSPATH' ) || exit;

$R = PA_Section_Rendu::class;
$colonnes = '2' === (string) ( $r['colonnes'] ?? '' ) ? '2' : '3';
$etapes   = array_values( array_filter( (array) ( $r['etapes'] ?? [] ), 'is_array' ) );
?>
<div class="pa-entete-section">
	<?php echo $R::surtitre( $r['surtitre'] ?? '' ); // phpcs:ignore ?>
	<?php echo $R::titre( $r['titre'] ?? '' ); // phpcs:ignore ?>
</div>
<ol class="pa-grille pa-grille--<?php echo esc_attr( $colonnes ); ?> pa-etapes">
	<?php foreach ( $etapes as $i => $etape ) : ?>
		<li class="pa-etape">
			<span class="pa-etape__numero pa-accent" aria-hidden="true"><?php echo esc_html( str_pad( (string) ( $i + 1 ), 2, '0', STR_PAD_LEFT ) ); ?></span>
			<h3 class="pa-titre-carte"><?php echo $R::t( $etape['titre'] ?? '' ); // phpcs:ignore ?></h3>
			<?php if ( ! empty( $etape['description'] ) ) : ?>
				<p class="pa-corps-s"><?php echo $R::t( $etape['description'] ); // phpcs:ignore ?></p>
			<?php endif; ?>
		</li>
	<?php endforeach; ?>
</ol>
