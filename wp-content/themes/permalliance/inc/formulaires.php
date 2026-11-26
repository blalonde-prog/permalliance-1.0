<?php
/**
 * Les quatre formulaires — rendus sur l'action `pa_formulaire`, que les
 * partiels de section déclenchent dans leur panneau.
 *
 * Partage des rôles :
 * - l'extension permalliance-crm fixe le CONTRAT (quels champs, lesquels
 *   sont obligatoires), les phrases de refus (PA_Garde::MESSAGES) et les
 *   textes de consentement (PA_Consentements) ;
 * - le thème fixe la PRÉSENTATION relevée sur les organismes Figma le
 *   26 novembre 2026 : libellés, textes indicatifs, rangées, bouton.
 *   Candidature 232:42, dépôt de CV 348:1551, employeur 359:2224, contact 281:588.
 *
 * tests/test-formulaires.php vérifie que le rendu porte exactement les champs
 * du contrat, dans les deux sens. Aucun texte de consentement n'est écrit ici :
 * sans l'extension, aucun formulaire ne s'affiche.
 *
 * @package Permalliance
 */

defined( 'ABSPATH' ) || exit;

final class PA_Formulaires {

	/** Définition commune d'un champ ; chaque formulaire peut remplacer libellé et indice. */
	private const CHAMPS = [
		'prenom'     => [ 'libelle' => 'Prénom', 'type' => 'text', 'auto' => 'given-name' ],
		'nom'        => [ 'libelle' => 'Nom', 'type' => 'text', 'auto' => 'family-name' ],
		'courriel'   => [ 'libelle' => 'Courriel', 'type' => 'email', 'auto' => 'email' ],
		'telephone'  => [ 'libelle' => 'Téléphone', 'type' => 'tel', 'auto' => 'tel-national', 'indice' => '(438) 000-0000' ],
		'linkedin'   => [ 'libelle' => 'Profil LinkedIn', 'type' => 'text', 'auto' => 'url', 'mode' => 'url', 'indice' => 'linkedin.com/in/…' ],
		'entreprise' => [ 'libelle' => 'Entreprise', 'type' => 'text', 'auto' => 'organization', 'indice' => 'Nom de votre entreprise' ],
		'poste'      => [ 'libelle' => 'Poste à combler', 'type' => 'text', 'auto' => 'off', 'indice' => 'Ex. superviseur de production' ],
		'secteur'    => [ 'libelle' => 'Secteur d\'intérêt', 'type' => 'liste' ],
		'sujet'      => [ 'libelle' => 'Sujet de votre demande', 'type' => 'liste' ],
		'message'    => [ 'libelle' => 'Message', 'type' => 'paragraphe' ],
		'cv'         => [ 'libelle' => 'Votre CV — facultatif', 'type' => 'fichier' ],
	];

	/**
	 * Par formulaire : route, rangées au bureau (une rangée = une ligne de
	 * colonnes égales ; au mobile tout s'empile), remplacements, consentement,
	 * bouton. `bouton.style` : `primaire` (lime) ou `verre` (verre de la
	 * surface, libellé lime) — relevé sur chaque organisme.
	 */
	public const FORMULAIRES = [
		'candidature' => [
			'rangees'      => [ [ 'prenom', 'nom', 'courriel' ], [ 'linkedin' ], [ 'message' ], [ 'cv' ] ],
			'textes'       => [
				'courriel' => [ 'indice' => 'vous@courriel.ca' ],
				'message'  => [ 'libelle' => 'Parlez-nous de vous', 'indice' => 'Ce que vous cherchez, ce que vous savez faire, ce qui vous ferait changer d\'emploi.' ],
			],
			'consentement' => 'cases',
			'bouton'       => [ 'libelle' => 'Envoyer ma candidature', 'style' => 'primaire' ],
		],
		'depot-cv'    => [
			'rangees'      => [ [ 'prenom', 'nom' ], [ 'courriel', 'telephone' ], [ 'secteur', 'linkedin' ], [ 'message' ], [ 'cv' ] ],
			'textes'       => [
				'courriel' => [ 'indice' => 'vous@courriel.ca' ],
				'message'  => [ 'indice' => 'Dites-nous le type d\'emploi que vous cherchez, et ce qui compte pour vous.' ],
			],
			'consentement' => 'cases',
			'bouton'       => [ 'libelle' => 'Trouver un emploi', 'style' => 'verre' ],
		],
		'employeur'   => [
			'rangees'      => [ [ 'prenom', 'nom' ], [ 'courriel', 'telephone' ], [ 'entreprise', 'poste' ], [ 'message' ] ],
			'textes'       => [
				'courriel' => [ 'indice' => 'vous@entreprise.ca' ],
				'message'  => [ 'indice' => 'Le poste à combler, le secteur, l\'échéance.' ],
			],
			'consentement' => null, // décision du 20 novembre 2026
			'bouton'       => [ 'libelle' => 'Envoyer', 'style' => 'verre' ],
		],
		'contact'     => [
			'rangees'      => [ [ 'prenom', 'nom' ], [ 'courriel' ], [ 'telephone' ], [ 'sujet' ], [ 'message' ] ],
			'textes'       => [
				'courriel'  => [ 'indice' => 'vous@entreprise.ca' ],
				'telephone' => [ 'indice' => 'Si vous préférez être appelé' ],
				'message'   => [ 'libelle' => 'Détails', 'indice' => 'Au besoin — poste à combler, secteur, échéance…' ],
			],
			'consentement' => 'demande', // décision du 20 novembre 2026 ; absente de Figma jusqu'à la retouche
			'bouton'       => [ 'libelle' => 'Envoyer', 'style' => 'primaire' ],
		],
	];

	/** Le groupe CV-ou-LinkedIn : seule exigence conjointe du site (décision du 18 septembre 2026). */
	public const GROUPE_CV = 'cv_linkedin';

	private static bool $script = false;

	public static function boot(): void {
		add_action( 'pa_formulaire', [ self::class, 'afficher' ], 10, 2 );
	}

	/** L'extension est-elle là ? Sans elle, ni contrat, ni route, ni consentement. */
	public static function extension_active(): bool {
		return class_exists( 'PA_Application' ) && class_exists( 'PA_Demandes' ) && class_exists( 'PA_Garde' ) && class_exists( 'PA_Consentements' );
	}

	/**
	 * Contrat de la route : paramètres lus par l'extension.
	 *
	 * @return array<string, array{type:string, requis:bool}>
	 */
	public static function contrat( string $type ): array {
		if ( 'candidature' === $type ) {
			return PA_Application::CHAMPS;
		}
		return PA_Demandes::CHAMPS[ $type ] ?? [];
	}

	public static function route( string $type ): string {
		$chemin = 'candidature' === $type ? PA_Application::ROUTE_PATH : '/' . $type;
		return rest_url( PA_Application::ROUTE_NS . $chemin );
	}

	/** @param array<string, mixed> $args post_id, rang, poste_id (candidature) */
	public static function afficher( string $type, array $args = [] ): void {
		if ( ! isset( self::FORMULAIRES[ $type ] ) ) {
			return;
		}
		if ( ! self::extension_active() ) {
			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<p class="pa-formulaire__absent">' . esc_html__( 'Formulaire masqué : l\'extension Permalliance CRM n\'est pas active.', 'permalliance' ) . '</p>';
			}
			return;
		}

		$masques = [];
		if ( 'candidature' === $type ) {
			$poste = (int) ( $args['poste_id'] ?? 0 );
			if ( ! $poste ) {
				if ( current_user_can( 'edit_posts' ) ) {
					echo '<p class="pa-formulaire__absent">' . esc_html__( 'Formulaire masqué : aucun poste n\'est relié à cette section.', 'permalliance' ) . '</p>';
				}
				return;
			}
			$masques['poste_id'] = $poste;
		} else {
			$masques['page_id'] = (int) ( $args['post_id'] ?? 0 );
		}

		echo self::rendu( $type, $masques ); // phpcs:ignore WordPress.Security.EscapeOutput -- échappé champ par champ
		self::script();
	}

	/**
	 * Le HTML du formulaire. Séparé de afficher() pour le banc.
	 *
	 * @param array<string, int|string> $masques
	 */
	public static function rendu( string $type, array $masques ): string {
		$f       = self::FORMULAIRES[ $type ];
		$contrat = self::contrat( $type );
		$id      = 'pa-' . $type;
		$page_id = (int) ( $masques['page_id'] ?? 0 );
		$reglages = 'candidature' === $type ? [] : PA_Demandes::reglages( $type, $page_id );

		$h  = sprintf(
			'<form class="pa-formulaire pa-formulaire--%1$s" id="%2$s" action="%3$s" method="post" enctype="multipart/form-data" novalidate data-pa-formulaire="%1$s">',
			esc_attr( $type ),
			esc_attr( $id ),
			esc_url( self::route( $type ) )
		);
		$h .= '<div class="pa-resume" tabindex="-1" role="alert" hidden data-pa-resume><p class="pa-resume__titre"></p><ul class="pa-resume__liste"></ul></div>';

		foreach ( $masques as $nom => $valeur ) {
			$h .= sprintf( '<input type="hidden" name="%s" value="%s">', esc_attr( $nom ), esc_attr( (string) $valeur ) );
		}
		if ( $f['consentement'] ) {
			$h .= sprintf( '<input type="hidden" name="consentement_version" value="%s">', esc_attr( PA_Consentements::VERSION ) );
		}

		// Champs.
		$h .= '<div class="pa-formulaire__champs">';
		foreach ( $f['rangees'] as $rangee ) {
			if ( in_array( 'linkedin', $rangee, true ) && isset( $contrat['cv'] ) ) {
				$h .= self::groupe( $id );
			}
			$h .= '<div class="pa-rangee pa-rangee--' . count( $rangee ) . '">';
			foreach ( $rangee as $nom ) {
				$h .= self::champ( $type, $id, $nom, $contrat[ $nom ] ?? [ 'requis' => false ], $reglages );
			}
			$h .= '</div>';
		}
		$h .= '</div>';

		// Consentements : textes de l'extension, mot pour mot.
		if ( 'cases' === $f['consentement'] ) {
			$h .= '<div class="pa-consentements">';
			foreach ( PA_Consentements::cases() as $c ) {
				$h .= self::consentement( $id, $c, 'consentement' );
			}
			$h .= '</div>';
		} elseif ( 'demande' === $f['consentement'] ) {
			$h .= '<div class="pa-consentements">' . self::consentement( $id, PA_Consentements::case_demande(), 'consentement_demande' ) . '</div>';
		}

		// Anti-pourriel : rendu seulement quand la clé de site existe (préproduction : rien).
		$cle = function_exists( 'pa_secret' ) ? pa_secret( 'PA_TURNSTILE_SITEKEY' ) : '';
		if ( '' !== $cle ) {
			$h .= sprintf(
				'<div class="pa-turnstile"><div class="cf-turnstile" data-sitekey="%s" data-response-field-name="turnstile" data-language="fr" data-theme="%s"></div></div>',
				esc_attr( $cle ),
				'depot-cv' === $type ? 'dark' : 'light'
			);
		}

		// Bandeau d'échec, puis envoi.
		$h .= '<div class="pa-bandeau" role="alert" hidden data-pa-bandeau><p class="pa-bandeau__texte"></p></div>';
		$classe = 'primaire' === $f['bouton']['style'] ? 'pa-bouton pa-bouton--primaire' : 'pa-bouton pa-bouton--libelle-accent';
		$h .= '<div class="pa-formulaire__actions">';
		$h .= sprintf(
			'<button type="submit" class="%s pa-formulaire__envoyer" data-pa-envoyer><span class="pa-formulaire__disque" aria-hidden="true"></span><span data-pa-libelle>%s</span></button>',
			esc_attr( $classe ),
			esc_html( $f['bouton']['libelle'] )
		);
		$politique = get_privacy_policy_url();
		if ( $politique ) {
			$h .= sprintf( '<a class="pa-formulaire__politique" href="%s">%s</a>', esc_url( $politique ), esc_html__( 'Politique de confidentialité', 'permalliance' ) );
		}
		$h .= '</div>';

		$h .= '</form>';
		$h .= sprintf( '<div class="pa-confirmation" tabindex="-1" hidden data-pa-confirmation="%s">%s<p class="pa-confirmation__texte"></p></div>', esc_attr( $id ), pa_svg( 'confirmation' ) );

		return $h;
	}

	/**
	 * @param array{type?:string, requis?:bool} $def
	 * @param array<string, mixed>              $reglages
	 */
	private static function champ( string $type, string $form, string $nom, array $def, array $reglages ): string {
		$c       = array_merge( self::CHAMPS[ $nom ], self::FORMULAIRES[ $type ]['textes'][ $nom ] ?? [] );
		$requis  = ! empty( $def['requis'] );
		$id      = $form . '-' . $nom;
		$erreur  = '<p class="pa-champ__erreur" id="' . esc_attr( $id ) . '-erreur" hidden></p>';
		$attrs   = sprintf( ' id="%s" name="%s"%s', esc_attr( $id ), esc_attr( $nom ), $requis ? ' required aria-required="true"' : '' );
		$etoile  = $requis ? '<span class="pa-champ__requis" aria-hidden="true"> *</span>' : '';
		$libelle = sprintf( '<label class="pa-champ__libelle" for="%s">%s%s</label>', esc_attr( $id ), esc_html( $c['libelle'] ), $etoile );
		$indice  = isset( $c['indice'] ) ? sprintf( ' placeholder="%s"', esc_attr( $c['indice'] ) ) : '';
		$groupe  = in_array( $nom, [ 'linkedin', 'cv' ], true ) ? sprintf( ' data-pa-groupe="%s" aria-describedby="%s"', self::GROUPE_CV, esc_attr( $form . '-' . self::GROUPE_CV ) ) : '';

		switch ( $c['type'] ) {
			case 'liste':
				$options = (array) ( $reglages[ 'secteur' === $nom ? 'secteurs' : 'sujets' ] ?? [] );
				$o = '<option value="">' . esc_html__( 'Choisir…', 'permalliance' ) . '</option>';
				foreach ( $options as $option ) {
					$o .= sprintf( '<option value="%1$s">%1$s</option>', esc_attr( (string) $option ) );
				}
				$saisie = sprintf( '<span class="pa-liste"><select class="pa-champ__saisie"%s>%s</select>%s</span>', $attrs, $o, pa_svg( 'chevron-bas' ) );
				break;

			case 'paragraphe':
				$saisie = sprintf( '<textarea class="pa-champ__saisie pa-champ__saisie--paragraphe" rows="4"%s%s></textarea>', $attrs, $indice );
				break;

			case 'fichier':
				$mime   = implode( ',', array_merge( [ '.pdf', '.doc', '.docx' ], PA_Garde::CV_MIME ) );
				$saisie = sprintf(
					'<span class="pa-depot" data-pa-depot data-etat="vide">'
					. '<input class="pa-depot__fichier" type="file" accept="%1$s"%2$s%3$s>'
					. '<label class="pa-depot__zone" for="%4$s">Glissez un fichier ici, ou <span class="pa-depot__parcourir">parcourez</span>. <span class="pa-depot__aide">PDF ou Word, 10 Mo maximum.</span></label>'
					. '<span class="pa-depot__retenu" hidden><span class="pa-depot__nom" data-pa-nom></span><span class="pa-depot__taille" data-pa-taille></span><button type="button" class="pa-depot__retirer" data-pa-retirer>Retirer<span class="pa-lecteur"> le fichier</span></button></span>'
					. '<span class="pa-depot__progression" hidden><span class="pa-depot__jauge"><span class="pa-depot__niveau" data-pa-niveau></span></span><span class="pa-depot__pourcentage" data-pa-pourcentage aria-live="polite"></span></span>'
					. '</span>',
					esc_attr( $mime ),
					$attrs,
					$groupe,
					esc_attr( $id )
				);
				$libelle = sprintf( '<span class="pa-champ__libelle" id="%s-libelle">%s</span>', esc_attr( $id ), esc_html( $c['libelle'] ) );
				break;

			default:
				$mode   = isset( $c['mode'] ) ? ' inputmode="' . esc_attr( $c['mode'] ) . '"' : ( 'tel' === $c['type'] ? ' inputmode="tel"' : '' );
				$saisie = sprintf(
					'<input class="pa-champ__saisie" type="%s" autocomplete="%s"%s%s%s%s>',
					esc_attr( $c['type'] ),
					esc_attr( $c['auto'] ),
					$attrs,
					$indice,
					$mode,
					'linkedin' === $nom ? $groupe : ''
				);
		}

		return sprintf(
			'<div class="pa-champ" data-pa-champ="%1$s">%2$s%3$s%4$s</div>',
			esc_attr( $nom ),
			$libelle,
			$saisie,
			$erreur
		);
	}

	/** Ligne d'aide de l'exigence conjointe, au-dessus de la paire ; devient le message d'erreur du groupe. */
	private static function groupe( string $form ): string {
		return sprintf(
			'<p class="pa-groupe" id="%s-%s" data-pa-groupe-message="%s">%s</p>',
			esc_attr( $form ),
			self::GROUPE_CV,
			self::GROUPE_CV,
			esc_html( PA_Garde::message( 'cv_ou_linkedin' ) )
		);
	}

	/** @param array{nom:string, libelle:string, texte:string, requis:bool} $c */
	private static function consentement( string $form, array $c, string $message ): string {
		$id = $form . '-' . $c['nom'];
		return sprintf(
			'<div class="pa-consentement" data-pa-champ="%1$s">'
			. '<input class="pa-consentement__case" type="checkbox" value="1" id="%2$s" name="%1$s" aria-describedby="%2$s-texte"%3$s data-pa-message="%4$s">'
			. '<span class="pa-consentement__textes">'
			. '<label class="pa-consentement__libelle" for="%2$s">%5$s</label>'
			. '<span class="pa-consentement__texte" id="%2$s-texte">%6$s</span>'
			. '<span class="pa-champ__erreur" id="%2$s-erreur" hidden></span>'
			. '</span></div>',
			esc_attr( $c['nom'] ),
			esc_attr( $id ),
			$c['requis'] ? ' required aria-required="true"' : '',
			esc_attr( $message ),
			esc_html( $c['libelle'] ),
			esc_html( $c['texte'] )
		);
	}

	/** Script et réglages, une seule fois par page, seulement là où un formulaire est rendu. */
	private static function script(): void {
		if ( self::$script ) {
			return;
		}
		self::$script = true;

		$theme = wp_get_theme();
		wp_enqueue_script( 'permalliance-formulaires', get_theme_file_uri( 'assets/js/formulaires.js' ), [], $theme->get( 'Version' ), [ 'in_footer' => true, 'strategy' => 'defer' ] );
		wp_add_inline_script(
			'permalliance-formulaires',
			'window.paFormulaires = ' . wp_json_encode(
				[
					'messages' => PA_Garde::MESSAGES,
					'cvMax'    => PA_Garde::CV_MAX_OCTETS,
					'envoi'    => __( 'Envoi en cours…', 'permalliance' ),
					'transmis' => __( 'Transmis', 'permalliance' ),
					'resume'   => [ __( '1 champ à corriger', 'permalliance' ), __( '%d champs à corriger', 'permalliance' ) ],
				],
				JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
			) . ';',
			'before'
		);

		if ( '' !== ( function_exists( 'pa_secret' ) ? pa_secret( 'PA_TURNSTILE_SITEKEY' ) : '' ) ) {
			wp_enqueue_script( 'cf-turnstile', 'https://challenges.cloudflare.com/turnstile/v0/api.js', [], null, [ 'in_footer' => true, 'strategy' => 'defer' ] ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		}
	}
}

PA_Formulaires::boot();
