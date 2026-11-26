<?php
/**
 * Texte à deux colonnes — « Sections/Texte à deux colonnes » (353:1608). Champs : titre ●, niveau, contenu ●, boutons, proportion.
 *
 * @package Permalliance
 */

defined( 'ABSPATH' ) || exit;

$R = PA_Section_Rendu::class;
$niveau     = in_array( $r['niveau'] ?? '', [ 'surtitre', 'h2', 'h3' ], true ) ? $r['niveau'] : 'h2';
$proportion = in_array( $r['proportion'] ?? '', [ 'un_tiers', 'moitie', 'deux_tiers' ], true ) ? $r['proportion'] : 'un_tiers';
$titre      = match ( $niveau ) {
	'surtitre' => $R::titre( $r['titre'] ?? '', 'h2', 'pa-surtitre' ),
	'h3'       => $R::titre( $r['titre'] ?? '', 'h3', 'pa-titre-carte' ),
	default    => $R::titre( $r['titre'] ?? '', 'h2', 'pa-titre-section' ),
};
?>
<div class="pa-deux-colonnes pa-deux-colonnes--<?php echo esc_attr( $proportion ); ?>">
	<div><?php echo $titre; // phpcs:ignore ?></div>
	<div class="pa-deux-colonnes__prose">
		<div class="pa-prose"><?php echo $R::riche( $r['contenu'] ?? '' ); // phpcs:ignore ?></div>
		<?php echo $R::boutons( $r['boutons'] ?? [] ); // phpcs:ignore ?>
	</div>
</div>
