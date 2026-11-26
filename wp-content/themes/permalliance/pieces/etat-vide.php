<?php
/**
 * État vide d'une grille (spécification des états, section H) : le message saisi, puis
 * deux issues — déposer son profil, voir tous les postes. Rendu caché quand la grille a
 * du contenu : les filtres le révèlent quand ils vident la grille.
 *
 * @package Permalliance
 * @var array{message: string, cache: bool, type: string} $args
 */

defined( 'ABSPATH' ) || exit;

$message = trim( (string) ( $args['message'] ?? '' ) );
if ( '' === $message ) {
	$message = 'postes' === ( $args['type'] ?? '' ) ? 'Aucun poste ne correspond pour l\'instant.' : 'Aucun article pour l\'instant.';
}
?>
<div class="pa-vide"<?php echo ! empty( $args['cache'] ) ? ' hidden' : ''; ?> data-pa-vide>
	<p><?php echo esc_html( $message ); ?></p>
	<?php if ( 'postes' === ( $args['type'] ?? '' ) ) : ?>
		<div class="pa-boutons">
			<a class="pa-bouton pa-bouton--primaire" href="<?php echo esc_url( home_url( '/trouver-un-emploi/' ) ); ?>">Déposer votre profil</a>
			<a class="pa-bouton" href="<?php echo esc_url( home_url( '/postes-disponibles/' ) ); ?>">Voir tous les postes</a>
		</div>
	<?php endif; ?>
</div>
