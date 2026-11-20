<?php
/**
 * Textes de consentement (Loi 25) et leur version.
 *
 * ---------------------------------------------------------------------------
 * POURQUOI ICI, ET PAS DANS LE THÈME
 * ---------------------------------------------------------------------------
 * Décision du 18 septembre 2026. L'extension est la frontière Loi 25 : c'est
 * elle qui écrit au dossier du CRM. La preuve de ce qu'une personne a lu en
 * cochant ne doit donc dépendre ni du thème, ni d'un champ envoyé par le
 * navigateur. Le thème affiche ces textes en les demandant à cette classe ; il
 * n'en porte aucune copie.
 *
 * ---------------------------------------------------------------------------
 * SOURCE
 * ---------------------------------------------------------------------------
 * Candidature et dépôt de CV : relevés mot pour mot le 20 novembre 2026 sur
 * les composants Figma « Organismes/Formulaire de candidature » et
 * « Organismes/Formulaire de dépôt de CV » (fichier o5NvgHjRTIWKHeVMLynPUi,
 * nœuds 287:1134, 289:1124, 287:1135, 289:1125). Apostrophes droites
 * (U+0027), comme dans Figma.
 *
 * Contact : texte approuvé par Bruno le 20 novembre 2026. Il n'existe pas
 * encore dans Figma ; la maquette « Écrivez-nous » est à compléter.
 *
 * ---------------------------------------------------------------------------
 * RÈGLE DE MODIFICATION
 * ---------------------------------------------------------------------------
 * Toute retouche d'un texte, même une virgule : incrémenter VERSION d'abord,
 * reporter EMPREINTE ensuite (tests/test-consentements.php donne la valeur).
 * Reporter l'empreinte sans toucher à la version vide le contrôle de son sens.
 *
 * @package Permalliance
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

final class PA_Consentements {

	/** Version consignée au dossier du CRM. Format AAAA-MM-JJ, suffixe .N admis. */
	public const VERSION = '2026-11-20'; // 2026-09-18 + le consentement du formulaire de contact

	/** Douze premiers caractères du SHA-256 du corpus (voir empreinte()). */
	public const EMPREINTE = 'd60618327440';

	public const TRAITEMENT_LIBELLE = <<<'TXT'
Nous avons besoin de votre autorisation afin de traiter votre candidature selon notre politique de confidentialité.
TXT;

	public const TRAITEMENT_TEXTE = <<<'TXT'
J'autorise Permalliance à recueillir et à utiliser mes renseignements personnels et mon curriculum vitæ afin d'évaluer ma candidature et de me proposer des occasions d'emploi, et à les communiquer aux employeurs concernés par ma candidature. Je comprends que Permalliance a recours à des outils automatisés et à l'intelligence artificielle pour organiser et analyser les candidatures, et qu'aucune décision me concernant n'est prise uniquement par un traitement automatisé : une personne révise toujours le dossier. Je peux retirer mon consentement en tout temps.
TXT;

	public const BASSIN_LIBELLE = <<<'TXT'
Nous permettez-vous de conserver vos informations afin de partager d'autres offres d'emploi?
TXT;

	public const BASSIN_TEXTE = <<<'TXT'
J'accepte que Permalliance conserve mon dossier après ce mandat afin de me proposer d'autres postes susceptibles de m'intéresser, pour une durée maximale de trois ans à compter de notre dernier échange. Permalliance me recontactera avant cette échéance pour me demander si je souhaite y rester; sans réponse de ma part, mon dossier sera détruit.
TXT;

	public const DEMANDE_LIBELLE = <<<'TXT'
Nous avons besoin de votre autorisation afin de traiter votre demande selon notre politique de confidentialité.
TXT;

	public const DEMANDE_TEXTE = <<<'TXT'
J'autorise Permalliance à recueillir et à utiliser les renseignements de ce formulaire uniquement pour répondre à ma demande. Ils ne servent pas à de la prospection et sont conservés seulement le temps nécessaire au suivi de ma demande. Je peux retirer mon consentement en tout temps.
TXT;

	/**
	 * Les deux cases, dans l'ordre d'affichage. `requis` commande l'astérisque
	 * côté thème et le refus côté serveur ; il n'est jamais lu ailleurs.
	 *
	 * @return array<string, array{nom:string, libelle:string, texte:string, requis:bool}>
	 */
	public static function cases(): array {
		return [
			'traitement' => [
				'nom'     => 'consentement_candidature',
				'libelle' => self::TRAITEMENT_LIBELLE,
				'texte'   => self::TRAITEMENT_TEXTE,
				'requis'  => true,
			],
			'bassin'     => [
				'nom'     => 'consentement_bassin',
				'libelle' => self::BASSIN_LIBELLE,
				'texte'   => self::BASSIN_TEXTE,
				'requis'  => false, // jamais pré-cochée
			],
		];
	}

	/**
	 * La case unique du formulaire de contact (décision du 20 novembre 2026).
	 *
	 * @return array{nom:string, libelle:string, texte:string, requis:bool}
	 */
	public static function case_demande(): array {
		return [
			'nom'     => 'consentement_demande',
			'libelle' => self::DEMANDE_LIBELLE,
			'texte'   => self::DEMANDE_TEXTE,
			'requis'  => true,
		];
	}

	/** Corpus canonique : les six textes, séparés par un saut de ligne. */
	public static function corpus(): string {
		return implode(
			"\n",
			[
				self::TRAITEMENT_LIBELLE, self::TRAITEMENT_TEXTE,
				self::BASSIN_LIBELLE, self::BASSIN_TEXTE,
				self::DEMANDE_LIBELLE, self::DEMANDE_TEXTE,
			]
		);
	}

	public static function empreinte(): string {
		return substr( hash( 'sha256', self::corpus() ), 0, 12 );
	}

	/**
	 * Le champ masqué du formulaire porte la version affichée. Il n'est JAMAIS
	 * consigné : il est comparé. Un écart signale une page servie depuis un
	 * cache périmé — la personne a peut-être lu un autre texte.
	 */
	public static function version_affichee_conforme( string $affichee ): bool {
		return '' === $affichee || hash_equals( self::VERSION, $affichee );
	}

	/**
	 * Texte de la note au dossier. Recopie les paragraphes intégraux : une
	 * note qui ne porterait que le numéro obligerait à retrouver le code de
	 * l'époque pour savoir ce qui avait été lu.
	 */
	public static function pour_le_dossier( bool $bassin ): string {
		$lignes   = [];
		$lignes[] = sprintf( 'Consentements — version %s (empreinte %s)', self::VERSION, self::empreinte() );
		$lignes[] = '';
		$lignes[] = '[X] ' . self::TRAITEMENT_LIBELLE;
		$lignes[] = self::TRAITEMENT_TEXTE;
		$lignes[] = '';
		$lignes[] = ( $bassin ? '[X] ' : '[ ] ' ) . self::BASSIN_LIBELLE;
		$lignes[] = self::BASSIN_TEXTE;

		return implode( "\n", $lignes );
	}

	/** Note au dossier d'une demande de contact. */
	public static function pour_le_dossier_demande(): string {
		return implode(
			"\n",
			[
				sprintf( 'Consentement — version %s (empreinte %s)', self::VERSION, self::empreinte() ),
				'',
				'[X] ' . self::DEMANDE_LIBELLE,
				self::DEMANDE_TEXTE,
			]
		);
	}
}
