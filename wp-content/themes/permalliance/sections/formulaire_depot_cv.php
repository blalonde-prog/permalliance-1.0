<?php
/**
 * Formulaire de dépôt de CV — « Sections/Formulaire de dépôt de CV » (351:1600). Champs : titre ●, intro, secteurs (relus par l'extension via pa_formulaire_reglages).
 * Le formulaire lui-même est rendu par l'action `pa_formulaire` (inc/formulaires.php) ;
 * ce partiel ne pose que le panneau, le titre et l'intro.
 *
 * @package Permalliance
 */

defined( 'ABSPATH' ) || exit;

$R = PA_Section_Rendu::class;
$args = [ 'post_id' => (int) ( $contexte['post_id'] ?? 0 ), 'rang' => (int) ( $contexte['rang'] ?? 0 ) ];
?>
<div class="pa-panneau-formulaire pa-panneau-formulaire--depot-cv pa-fonce pa-motif" id="formulaire-depot-cv">
	<div class="pa-panneau-formulaire__entete">
		<h2 class="pa-titre-section"><?php echo $R::t( $r['titre'] ?? '' ); // phpcs:ignore ?></h2>
		<?php if ( ! empty( $r['intro'] ) ) : ?>
			<p class="pa-chapo"><?php echo $R::t( $r['intro'] ); // phpcs:ignore ?></p>
		<?php endif; ?>
	</div>
	<?php do_action( 'pa_formulaire', 'depot-cv', $args ); ?>
</div>
