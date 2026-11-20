<?php
/**
 * En-tête — « Organismes/En-tête » (223:58 bureau, 223:59 mobile).
 *
 * Bureau : logo · deux raccourcis · bouton « Envoyer votre CV » + menu.
 * Mobile : logo à 176 px et bouton menu ; tout le reste passe dans le panneau.
 *
 * Liens relevés sur permalliance.ca le 20 novembre 2026 ; libellés des
 * raccourcis et du bouton relevés dans Figma. Les URL restent celles du site
 * actuel (plan de refonte, section B : ne pas changer les URL en même temps
 * que la plateforme).
 *
 * @package Permalliance
 */

defined( 'ABSPATH' ) || exit;

$raccourcis = [
	[ 'Employeurs', '/pour-les-employeurs/' ],
	[ 'Postes Ouverts', '/postes-disponibles/' ],
];

$menu = [
	[ 'À propos', '/a-propos-de-notre-agence-de-recrutement/' ],
	[ 'Trouver un emploi', '/trouver-un-emploi/' ],
	[ 'Postes ouverts', '/postes-disponibles/' ],
	[ 'Employeurs', '/pour-les-employeurs/' ],
	[ 'Publications', '/blogue/' ],
	[ 'Contact', '/contact/' ],
];

$cv = [ 'Envoyer votre CV', '/trouver-un-emploi/' ];

$courant = trailingslashit( (string) wp_parse_url( home_url( add_query_arg( [] ) ), PHP_URL_PATH ) );
$aria    = static fn( string $url ): string => $courant === $url ? ' aria-current="page"' : '';
?>
<a class="pa-evitement" href="#contenu">Aller au contenu</a>
<header class="pa-entete pa-fonce" data-pa-entete>
	<div class="pa-entete__barre">
		<a class="pa-entete__logo" href="<?php echo esc_url( home_url( '/' ) ); ?>" aria-label="Permalliance — accueil">
			<?php echo pa_svg( 'logo' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</a>

		<nav class="pa-entete__raccourcis" aria-label="Raccourcis">
			<?php foreach ( $raccourcis as [ $libelle, $url ] ) : ?>
				<a href="<?php echo esc_url( home_url( $url ) ); ?>"<?php echo $aria( $url ); // phpcs:ignore ?>><?php echo esc_html( $libelle ); ?></a>
			<?php endforeach; ?>
		</nav>

		<div class="pa-entete__actions">
			<a class="pa-bouton pa-entete__cv" href="<?php echo esc_url( home_url( $cv[1] ) ); ?>">
				<?php echo pa_svg( 'televerser' ); // phpcs:ignore ?>
				<span><?php echo esc_html( $cv[0] ); ?></span>
			</a>
			<button class="pa-entete__menu" type="button" aria-expanded="false" aria-controls="pa-panneau-menu" data-pa-menu>
				<span class="pa-masque" data-pa-menu-libelle>Ouvrir le menu</span>
				<span class="pa-entete__traits" aria-hidden="true"><i></i><i></i><i></i></span>
			</button>
		</div>
	</div>
</header>

<?php
/* Le panneau est HORS de l'en-tête : le backdrop-filter de l'en-tête crée un
   bloc conteneur pour ses descendants en position fixe, qui seraient alors
   calés sur les 64 px de l'en-tête au lieu de l'écran. */
?>
<div class="pa-panneau pa-fonce" id="pa-panneau-menu" hidden data-pa-panneau>
		<nav aria-label="Menu principal">
			<ul class="pa-panneau__liens">
				<?php foreach ( $menu as [ $libelle, $url ] ) : ?>
					<li><a href="<?php echo esc_url( home_url( $url ) ); ?>"<?php echo $aria( $url ); // phpcs:ignore ?>><?php echo esc_html( $libelle ); ?></a></li>
				<?php endforeach; ?>
			</ul>
		</nav>
		<a class="pa-bouton pa-bouton--primaire pa-panneau__cv" href="<?php echo esc_url( home_url( $cv[1] ) ); ?>">
			<?php echo pa_svg( 'televerser' ); // phpcs:ignore ?>
			<span><?php echo esc_html( $cv[0] ); ?></span>
		</a>
</div>
