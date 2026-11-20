<?php
/**
 * Pied de page — « Organismes/Pied de page » (183:33 bureau, 224:426 mobile).
 *
 * Fond noir absolu (surface/pied-de-page), pleine hauteur d'écran de laptop
 * au bureau (décision de Bruno). Textes relevés dans Figma ; liens relevés sur
 * permalliance.ca le 20 novembre 2026.
 *
 * Deux défauts de la maquette sont corrigés plutôt que reproduits : les liens
 * légaux dépassent la marge droite de 54 px dans Figma ; ici ils s'alignent
 * sur 1120. Le filet est en pleine largeur.
 *
 * @package Permalliance
 */

defined( 'ABSPATH' ) || exit;

$legaux = [
	[ 'Accessibilité', '/accessibilite/' ],          // 301 depuis /accessibility-statement (plan, section B)
	[ 'Nos Logos', '/page-logos-publics/' ],          // sort de la page : question ouverte au plan
	[ 'Confidentialité', '/confidentialite/' ],
];

$linkedin = 'https://www.linkedin.com/company/permalliance/';
$annee    = wp_date( 'Y' );
?>
<footer class="pa-pied pa-fonce">
	<div class="pa-pied__haut">
		<a class="pa-pied__logo" href="<?php echo esc_url( home_url( '/' ) ); ?>" aria-label="Permalliance — accueil">
			<?php echo pa_svg( 'logo' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</a>
		<a class="pa-pied__linkedin" href="<?php echo esc_url( $linkedin ); ?>" rel="noopener" target="_blank">
			<?php echo pa_svg( 'linkedin' ); // phpcs:ignore ?>
			<span class="pa-masque">Permalliance sur LinkedIn (nouvel onglet)</span>
		</a>
	</div>

	<div class="pa-pied__milieu">
		<div class="pa-pied__heures">
			<h2 class="pa-pied__titre pa-accent">Heures d'ouverture</h2>
			<p>Lundi-Vendredi: 9h00 à 17h00<br>Samedi-Dimanche: Fermé</p>
		</div>

		<a class="pa-pied__cta" href="<?php echo esc_url( home_url( '/contact/' ) ); ?>">
			<span class="pa-pied__cta-sur">Une question ?</span>
			<span class="pa-pied__cta-titre">Parlons de<br>vos besoins</span>
			<span class="pa-pied__cta-bas">
				<span>Réponse en 24 h</span>
				<span class="pa-pied__cta-fleche" aria-hidden="true">↗</span>
			</span>
		</a>
	</div>

	<nav class="pa-pied__legaux" aria-label="Liens légaux">
		<?php foreach ( $legaux as $i => [ $libelle, $url ] ) : ?>
			<?php if ( $i > 0 ) : ?><span aria-hidden="true">|</span><?php endif; ?>
			<a href="<?php echo esc_url( home_url( $url ) ); ?>"><?php echo esc_html( $libelle ); ?></a>
		<?php endforeach; ?>
	</nav>

	<hr class="pa-pied__filet">

	<p class="pa-pied__copyright">
		© <?php echo esc_html( $annee ); ?> Permalliance inc. Tous droits réservés.<br>
		Toute reproduction, totale ou partielle, de ce site ou de ses contenus est interdite sans autorisation expresse préalable de l'éditeur.
	</p>
</footer>
