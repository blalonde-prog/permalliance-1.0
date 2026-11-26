<?php
/**
 * Thème Permalliance — amorçage.
 *
 * Les jetons (couleurs, espacements, rayons, typographie, verre) ne sont pas
 * écrits ici : ils sont générés depuis Figma par tokens/generer.py dans
 * theme.json et assets/css/jetons.css.
 *
 * @package Permalliance
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

define( 'PA_THEME_DIR', get_template_directory() );
define( 'PA_THEME_URI', get_template_directory_uri() );

/**
 * SVG en ligne, depuis assets/svg/. Décoratif par défaut : aria-hidden et
 * focusable="false". Le libellé accessible est porté par le lien qui l'entoure.
 */
function pa_svg( string $nom ): string {
	static $cache = [];
	if ( isset( $cache[ $nom ] ) ) {
		return $cache[ $nom ];
	}
	$chemin = PA_THEME_DIR . '/assets/svg/' . sanitize_file_name( $nom ) . '.svg';
	if ( ! is_readable( $chemin ) ) {
		return $cache[ $nom ] = '';
	}
	$svg = (string) file_get_contents( $chemin );
	$svg = preg_replace( '~<svg\b~', '<svg aria-hidden="true" focusable="false"', $svg, 1 ) ?? '';
	return $cache[ $nom ] = trim( $svg );
}

/** Ordre de chargement : jetons d'abord, ils nourrissent tout le reste. */
const PA_FEUILLES = [ 'jetons', 'base', 'verre', 'entete-pied', 'sections', 'formulaires' ];

add_action(
	'wp_enqueue_scripts',
	static function (): void {
		$prec = [];
		foreach ( PA_FEUILLES as $f ) {
			$chemin = "/assets/css/{$f}.css";
			wp_enqueue_style( "pa-{$f}", PA_THEME_URI . $chemin, $prec, (string) filemtime( PA_THEME_DIR . $chemin ) );
			$prec = [ "pa-{$f}" ];
		}

		wp_enqueue_script(
			'pa-interface',
			PA_THEME_URI . '/assets/js/interface.js',
			[],
			(string) filemtime( PA_THEME_DIR . '/assets/js/interface.js' ),
			[ 'strategy' => 'defer', 'in_footer' => true ]
		);

		wp_enqueue_script(
			'pa-menu',
			PA_THEME_URI . '/assets/js/menu.js',
			[],
			(string) filemtime( PA_THEME_DIR . '/assets/js/menu.js' ),
			[ 'strategy' => 'defer', 'in_footer' => true ]
		);
	}
);

/**
 * Bascule du verre de l'en-tête au défilement. En ligne et dans le <head> :
 * une requête de moins, et surtout il s'exécute avant le premier rendu —
 * sinon l'en-tête clignote au rechargement en milieu de page.
 */
add_action(
	'wp_head',
	static function (): void {
		// pa-js est posé ici, avant le rendu : sans lui, la FAQ s'afficherait
		// ouverte puis se refermerait sous les yeux du lecteur.
		echo "<script>(function(){var h=document.documentElement;h.classList.add('pa-js');function f(){h.classList.toggle('pa-defile',window.scrollY>8)}f();addEventListener('scroll',f,{passive:true})})();</script>\n";
	},
	1
);

/** Préchargement des deux fichiers de police utilisés au premier écran. */
add_action(
	'wp_head',
	static function (): void {
		foreach ( [ 'arimo-latin-wght', 'fraunces-latin-italic' ] as $f ) {
			printf(
				'<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n",
				esc_url( PA_THEME_URI . "/assets/fonts/{$f}.woff2" )
			);
		}
	},
	2
);

add_action(
	'after_setup_theme',
	static function (): void {
		add_theme_support( 'editor-styles' );
		add_editor_style( array_map( static fn( $f ) => "assets/css/{$f}.css", PA_FEUILLES ) );
		remove_theme_support( 'core-block-patterns' );
	}
);

/** En-tête et pied de page : blocs dynamiques rendus par partiels/. */
add_action(
	'init',
	static function (): void {
		foreach ( [ 'entete', 'pied-de-page' ] as $partiel ) {
			register_block_type(
				"permalliance/{$partiel}",
				[
					'api_version'     => 3,
					'title'           => 'entete' === $partiel ? 'En-tête Permalliance' : 'Pied de page Permalliance',
					'category'        => 'theme',
					'supports'        => [ 'html' => false, 'inserter' => false ],
					'render_callback' => static function () use ( $partiel ): string {
						ob_start();
						require PA_THEME_DIR . "/partiels/{$partiel}.php";
						return (string) ob_get_clean();
					},
				]
			);
		}
	}
);

/* Le site ne sert ni émojis ni générateur : deux requêtes et une empreinte de
   version de moins. */
remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
remove_action( 'wp_print_styles', 'print_emoji_styles' );
remove_action( 'wp_head', 'wp_generator' );

foreach ( glob( PA_THEME_DIR . '/inc/*.php' ) ?: [] as $fichier ) {
	require_once $fichier;
}
