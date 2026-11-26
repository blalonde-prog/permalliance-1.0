<?php
/**
 * Pont entre les champs ACF et le HTML.
 *
 * Deux blocs dynamiques :
 *   · permalliance/sections      — la pile Flexible Content `sections` d'une page ou d'un article ;
 *   · permalliance/blocs-article — les blocs `blocs_article`, posés en tête (sommaire) ou en
 *                                  fin d'article (encadré, signature) selon l'attribut `emplacement`.
 *
 * Le nom du layout EST le nom du partiel : `hero` → sections/hero.php. Aucune
 * table de correspondance à tenir ; tests/test-partiels.php vérifie que les
 * deux listes coïncident.
 *
 * L'enveloppe — fond, espacement, contexte foncé, motif — est posée ICI, une
 * seule fois. Un partiel ne relit jamais `fond` ni `espacement`.
 *
 * @package Permalliance
 */

defined( 'ABSPATH' ) || exit;

final class PA_Section_Rendu {

	/** Sections dont le contenu va jusqu'aux bords (pas de colonne de 960). */
	private const PLEIN_CADRE = [ 'bande_images', 'bande_citation' ];

	public static function boot(): void {
		add_action( 'init', [ self::class, 'blocs' ] );
		add_filter( 'the_content', [ self::class, 'ancres_h2' ], 20 );
	}

	public static function blocs(): void {
		register_block_type(
			'permalliance/sections',
			[
				'api_version'     => 3,
				'title'           => 'Sections de la page',
				'category'        => 'theme',
				'supports'        => [ 'html' => false, 'inserter' => false ],
				'render_callback' => static fn() => self::pile( (int) get_the_ID() ),
			]
		);
		register_block_type(
			'permalliance/blocs-article',
			[
				'api_version'     => 3,
				'title'           => 'Blocs de l\'article',
				'category'        => 'theme',
				'attributes'      => [ 'emplacement' => [ 'type' => 'string', 'default' => 'bas' ] ],
				'supports'        => [ 'html' => false, 'inserter' => false ],
				'render_callback' => static fn( array $a ) => self::blocs_article( (int) get_the_ID(), (string) $a['emplacement'] ),
			]
		);
	}

	// -----------------------------------------------------------------
	// Pile de sections
	// -----------------------------------------------------------------

	public static function pile( int $post_id ): string {
		if ( ! function_exists( 'get_field' ) ) {
			return '';
		}
		$rangees = get_field( 'sections', $post_id );
		if ( ! is_array( $rangees ) ) {
			return '';
		}
		$html = '';
		foreach ( $rangees as $i => $r ) {
			$html .= self::section( (array) $r, $i, $post_id );
		}
		return $html;
	}

	/** Une section : enveloppe + partiel. Public pour le banc de rendu. */
	public static function section( array $r, int $rang, int $post_id = 0 ): string {
		$layout = (string) ( $r['acf_fc_layout'] ?? '' );
		$fichier = PA_THEME_DIR . '/sections/' . $layout . '.php';
		if ( ! preg_match( '~^[a-z0-9_]+$~', $layout ) || ! is_readable( $fichier ) ) {
			return '';
		}

		$fond = in_array( $r['fond'] ?? '', [ 'clair', 'vert', 'vert_motif' ], true ) ? $r['fond'] : 'clair';
		$esp  = in_array( $r['espacement'] ?? '', [ 'serre', 'normal', 'large' ], true ) ? $r['espacement'] : 'normal';

		$classes = [ 'pa-section', 'pa-section--' . $layout, 'pa-fond--' . $fond, 'pa-esp--' . $esp ];
		$classes[] = 'clair' === $fond ? 'pa-clair' : 'pa-fonce';
		if ( 'vert_motif' === $fond ) {
			$classes[] = 'pa-motif';
		}

		ob_start();
		$contexte = [ 'rang' => $rang, 'post_id' => $post_id ];
		( static function () use ( $fichier, $r, $contexte ) {
			require $fichier;
		} )();
		$interieur = trim( (string) ob_get_clean() );
		if ( '' === $interieur ) {
			return ''; // un partiel qui n'a rien à montrer ne laisse pas une bande vide
		}

		$ancre = 'texte_riche' === $layout && ! empty( $r['ancre'] ) ? ' id="' . esc_attr( sanitize_title( (string) $r['ancre'] ) ) . '"' : '';
		$plein = in_array( $layout, self::PLEIN_CADRE, true );

		return sprintf(
			'<section class="%s"%s>%s</section>',
			esc_attr( implode( ' ', $classes ) ),
			$ancre,
			$plein ? $interieur : '<div class="pa-section__contenu">' . $interieur . '</div>'
		) . "\n";
	}

	// -----------------------------------------------------------------
	// Blocs d'article
	// -----------------------------------------------------------------

	public static function blocs_article( int $post_id, string $emplacement ): string {
		if ( ! function_exists( 'get_field' ) ) {
			return '';
		}
		$voulus = 'haut' === $emplacement ? [ 'sommaire' ] : [ 'encadre_a_retenir', 'signature_auteur' ];
		$html   = '';
		foreach ( (array) get_field( 'blocs_article', $post_id ) as $r ) {
			$layout = (string) ( $r['acf_fc_layout'] ?? '' );
			if ( ! in_array( $layout, $voulus, true ) ) {
				continue;
			}
			ob_start();
			$contexte = [ 'post_id' => $post_id ];
			( static function () use ( $layout, $r, $contexte ) {
				require PA_THEME_DIR . '/sections/' . $layout . '.php';
			} )();
			$html .= (string) ob_get_clean();
		}
		return $html;
	}

	// -----------------------------------------------------------------
	// Aides communes aux partiels
	// -----------------------------------------------------------------

	/** Texte simple échappé, ou chaîne vide. */
	public static function t( mixed $v ): string {
		return is_string( $v ) ? esc_html( trim( $v ) ) : '';
	}

	/** Contenu riche (wysiwyg) : balises autorisées par WordPress pour un article. */
	public static function riche( mixed $v ): string {
		return is_string( $v ) ? wp_kses_post( wpautop( $v ) ) : '';
	}

	/** Textarea : paragraphes, sauts de ligne conservés, aucune balise. */
	public static function paragraphes( mixed $v ): string {
		return is_string( $v ) && '' !== trim( $v ) ? wpautop( esc_html( trim( $v ) ) ) : '';
	}

	/** Lignes d'une textarea « une entrée par ligne ». @return string[] */
	public static function lignes( mixed $v ): array {
		return is_string( $v ) ? array_values( array_filter( array_map( 'trim', preg_split( '~\R~u', $v ) ?: [] ) ) ) : [];
	}

	/**
	 * Lien ACF (tableau url/title/target) → attributs href, target, rel.
	 * Un lien vide rend une chaîne vide : l'appelant n'écrit alors rien.
	 */
	public static function href( mixed $lien ): string {
		if ( ! is_array( $lien ) || empty( $lien['url'] ) ) {
			return '';
		}
		$attr = ' href="' . esc_url( (string) $lien['url'] ) . '"';
		if ( '_blank' === ( $lien['target'] ?? '' ) ) {
			$attr .= ' target="_blank" rel="noopener"';
		}
		return $attr;
	}

	/**
	 * Boutons. Deux boutons = une paire : le premier prend le verre lime
	 * (décision de Bruno : le lime est réservé au primaire d'une paire).
	 *
	 * @param array<int, array{libelle?:string, lien?:array}> $boutons
	 */
	public static function boutons( mixed $boutons ): string {
		$boutons = array_values( array_filter( (array) $boutons, static fn( $b ) => is_array( $b ) && ! empty( $b['libelle'] ) && self::href( $b['lien'] ?? null ) ) );
		if ( ! $boutons ) {
			return '';
		}
		$paire = count( $boutons ) > 1;
		$html  = '<div class="pa-boutons">';
		foreach ( $boutons as $i => $b ) {
			$classe = 'pa-bouton' . ( $paire && 0 === $i ? ' pa-bouton--primaire' : '' );
			$html  .= '<a class="' . $classe . '"' . self::href( $b['lien'] ) . '>' . esc_html( (string) $b['libelle'] ) . '</a>';
		}
		return $html . '</div>';
	}

	/**
	 * Image ACF (tableau). Le texte alternatif vient de la médiathèque ; une
	 * image décorative (alt vide) reste muette pour les lecteurs d'écran.
	 */
	public static function image( mixed $img, string $classe = '', string $taille = 'large', bool $differe = true ): string {
		if ( ! is_array( $img ) || empty( $img['ID'] ) ) {
			return '';
		}
		return (string) wp_get_attachment_image(
			(int) $img['ID'],
			$taille,
			false,
			array_filter( [ 'class' => $classe, 'loading' => $differe ? 'lazy' : 'eager', 'decoding' => 'async' ] )
		);
	}

	/** Icône : un SVG de la médiathèque est inséré tel quel (assaini à l'import), sinon <img>. */
	public static function icone( mixed $img ): string {
		if ( ! is_array( $img ) || empty( $img['ID'] ) ) {
			return '';
		}
		return '<span class="pa-pastille" aria-hidden="true">' . self::image( $img, 'pa-pastille__image', 'thumbnail' ) . '</span>';
	}

	/** Identifiant d'ancre d'un intertitre. UNE fonction pour le sommaire et pour les id des H2. */
	public static function ancre_de( string $texte ): string {
		return sanitize_title( wp_strip_all_tags( $texte ) );
	}

	/** Pose un id sur chaque H2 du contenu d'article qui n'en a pas. */
	public static function ancres_h2( string $html ): string {
		if ( ! is_singular( 'post' ) || ! str_contains( $html, '<h2' ) ) {
			return $html;
		}
		return (string) preg_replace_callback(
			'~<h2(?![^>]*\bid=)([^>]*)>(.*?)</h2>~is',
			static fn( $m ) => '<h2 id="' . esc_attr( self::ancre_de( $m[2] ) ) . '"' . $m[1] . '>' . $m[2] . '</h2>',
			$html
		);
	}

	/** Titre de section, au niveau voulu, avec la classe de style. */
	public static function titre( mixed $texte, string $balise = 'h2', string $classe = 'pa-titre-section' ): string {
		$t = self::t( $texte );
		return '' === $t ? '' : sprintf( '<%1$s class="%2$s">%3$s</%1$s>', $balise, esc_attr( $classe ), $t );
	}

	public static function surtitre( mixed $texte ): string {
		$t = self::t( $texte );
		return '' === $t ? '' : '<p class="pa-surtitre">' . $t . '</p>';
	}

	/** Durée de lecture, à 200 mots par minute. */
	public static function lecture( int $post_id ): string {
		$mots = str_word_count( wp_strip_all_tags( (string) get_post_field( 'post_content', $post_id ) ) );
		return max( 1, (int) round( $mots / 200 ) ) . ' min de lecture';
	}
}

PA_Section_Rendu::boot();
