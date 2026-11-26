<?php
/**
 * Carte de poste — « Organismes/Carte de poste » (230:9). 313 × 400, entièrement cliquable :
 * aucun second élément interactif, nom accessible = titre puis lieu.
 *
 * Le type d'emploi (« Permanent, temps plein ») n'est pas encore enregistré par l'extension
 * (décision du 22 septembre, à faire) : la carte affiche la ville seule en attendant.
 *
 * @package Permalliance
 * @var array{poste: WP_Post} $args
 */

defined( 'ABSPATH' ) || exit;

$poste = $args['poste'] ?? null;
if ( ! $poste instanceof WP_Post ) {
	return;
}
$ville   = is_wp_error( $v = wp_get_object_terms( $poste->ID, 'poste_ville', [ 'fields' => 'names' ] ) ) ? '' : (string) ( $v[0] ?? '' );
$mode    = is_wp_error( $m = wp_get_object_terms( $poste->ID, 'poste_mode', [ 'fields' => 'names' ] ) ) ? '' : (string) ( $m[0] ?? '' );
$cats    = is_wp_error( $c = wp_get_object_terms( $poste->ID, 'poste_categorie', [ 'fields' => 'slugs' ] ) ) ? [] : $c;
$salaire = class_exists( 'PA_Poste' ) ? PA_Poste::salaire_lisible( $poste->ID ) : '';
?>
<li data-pa-termes="<?php echo esc_attr( implode( ' ', $cats ) ); ?>">
	<a class="pa-carte-poste pa-fonce" href="<?php echo esc_url( get_permalink( $poste ) ); ?>">
		<span class="pa-carte-poste__haut">
			<?php if ( $mode ) : ?><span class="pa-carte-poste__format"><?php echo esc_html( $mode ); ?></span><?php endif; ?>
			<span class="pa-titre-carte"><?php echo esc_html( get_the_title( $poste ) ); ?></span>
		</span>
		<span class="pa-carte-poste__details">
			<?php if ( $ville ) : ?><span class="pa-accent pa-carte-poste__lieu"><?php echo esc_html( $ville ); ?></span><?php endif; ?>
			<?php if ( $salaire ) : ?><span class="pa-corps-s"><?php echo esc_html( $salaire ); ?></span><?php endif; ?>
		</span>
		<span class="pa-lien-fleche pa-carte-poste__lien" aria-hidden="true">Voir le poste →</span>
	</a>
</li>
