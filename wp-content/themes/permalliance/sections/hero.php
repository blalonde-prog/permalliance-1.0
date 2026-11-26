<?php
/**
 * Hero — « Sections/Hero » (273:376). Fond, hauteur : enveloppe et classe. Champs : surtitre, titre ●, chapo, boutons, image.
 *
 * @package Permalliance
 */

defined( 'ABSPATH' ) || exit;

$R = PA_Section_Rendu::class;
$hauteur = in_array( $r['hauteur'] ?? '', [ 'compacte', 'normale', 'haute' ], true ) ? $r['hauteur'] : 'normale';
$image   = $R::image( $r['image'] ?? null, 'pa-hero__image', 'large', false );
?>
<div class="pa-hero pa-hero--<?php echo esc_attr( $hauteur ); ?><?php echo $image ? ' pa-hero--avec-image' : ''; ?>">
	<div class="pa-hero__texte">
		<div class="pa-hero__titres">
			<?php echo $R::surtitre( $r['surtitre'] ?? '' ); // phpcs:ignore ?>
			<h1 class="pa-hero__titre"><?php echo $R::t( $r['titre'] ?? '' ); // phpcs:ignore ?></h1>
		</div>
		<?php if ( ! empty( $r['chapo'] ) ) : ?>
			<p class="pa-hero__chapo"><?php echo $R::t( $r['chapo'] ); // phpcs:ignore ?></p>
		<?php endif; ?>
		<?php echo $R::boutons( $r['boutons'] ?? [] ); // phpcs:ignore ?>
	</div>
	<?php if ( $image ) : ?>
		<div class="pa-hero__visuel"><?php echo $image; // phpcs:ignore ?></div>
	<?php endif; ?>
</div>
