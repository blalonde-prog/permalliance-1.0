<?php
/**
 * Puces de filtres (spécification des états, section I) : aria-pressed, compteur dans la
 * puce, zéro résultat = puce désactivée et jamais masquée, résultat annoncé.
 * Filtrage dans le navigateur, sur les cartes déjà rendues (assets/js/interface.js).
 *
 * @package Permalliance
 * @var array{objets: WP_Post[], taxonomie: string} $args
 */

defined( 'ABSPATH' ) || exit;

$compte = [];
$noms   = [];
foreach ( (array) ( $args['objets'] ?? [] ) as $o ) {
	$termes = wp_get_object_terms( $o->ID, (string) $args['taxonomie'] );
	foreach ( is_wp_error( $termes ) ? [] : $termes as $t ) {
		$compte[ $t->slug ] = ( $compte[ $t->slug ] ?? 0 ) + 1;
		$noms[ $t->slug ]   = $t->name;
	}
}
if ( count( $compte ) < 2 ) {
	return; // une seule catégorie : rien à filtrer
}
$total = count( (array) $args['objets'] );
?>
<div class="pa-filtres" role="group" aria-label="Filtrer par catégorie" data-pa-filtres>
	<button type="button" class="pa-puce" aria-pressed="true" data-pa-filtre="">Tous <span class="pa-puce__compte"><?php echo (int) $total; ?></span></button>
	<?php foreach ( $compte as $slug => $n ) : ?>
		<button type="button" class="pa-puce" aria-pressed="false" data-pa-filtre="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $noms[ $slug ] ); ?> <span class="pa-puce__compte"><?php echo (int) $n; ?></span></button>
	<?php endforeach; ?>
	<p class="pa-masque" role="status" aria-live="polite" data-pa-annonce></p>
</div>
