<?php
/**
 * Formulaire de candidature — « Sections/Formulaire de candidature » (280:82). Champs : titre, intro, poste.
 * Le formulaire lui-même est rendu par l'action `pa_formulaire` (inc/formulaires.php) ;
 * ce partiel ne pose que le panneau, le titre et l'intro.
 *
 * @package Permalliance
 */

defined( 'ABSPATH' ) || exit;

$R = PA_Section_Rendu::class;
$args = [ 'post_id' => (int) ( $contexte['post_id'] ?? 0 ), 'rang' => (int) ( $contexte['rang'] ?? 0 ) ];
$args['poste_id'] = (int) ( $r['poste'] ?? 0 ) ?: ( is_singular( 'poste' ) ? (int) get_the_ID() : 0 );
?>
<div class="pa-panneau-formulaire" id="formulaire-candidature">
	<div class="pa-panneau-formulaire__entete">
		<h2 class="pa-titre-section"><?php echo $R::t( $r['titre'] ?? '' ); // phpcs:ignore ?></h2>
		<?php if ( ! empty( $r['intro'] ) ) : ?>
			<p class="pa-chapo"><?php echo $R::t( $r['intro'] ); // phpcs:ignore ?></p>
		<?php endif; ?>
	</div>
	<?php do_action( 'pa_formulaire', 'candidature', $args ); ?>
</div>
