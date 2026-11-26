<?php
/**
 * Contenu d'essai pour le banc de rendu — à exécuter dans un WordPress LOCAL :
 *
 *   wp eval-file tests/banc-contenu.php <id-photo-1> … <id-photo-8> <id-icone>
 *
 * Crée une page « Banc — sections » qui empile les 22 sections, un article à
 * blocs (sommaire, encadré, signature), trois articles et quatre postes. Les
 * textes reprennent ceux des maquettes Figma. Ne JAMAIS lancer en production.
 *
 * @package Permalliance
 */

if ( ! defined( 'WP_CLI' ) ) {
	exit( "WP-CLI seulement.\n" );
}

$ids   = array_map( 'intval', $args );
$photo = static fn( int $i ) => [ 'ID' => $ids[ $i ] ];
$icone = [ 'ID' => end( $ids ) ];
$lien  = static fn( string $url, string $titre = '' ) => [ 'url' => $url, 'title' => $titre, 'target' => '' ];

// Nettoyage d'un passage précédent.
foreach ( get_posts( [ 'post_type' => [ 'page', 'post', 'poste' ], 'numberposts' => -1, 'post_status' => 'any', 'meta_key' => '_pa_banc', 'fields' => 'ids' ] ) as $vieux ) {
	wp_delete_post( $vieux, true );
}

// ---------------------------------------------------------------- articles
$cats = [];
foreach ( [ 'Employeurs', 'Candidats' ] as $nom ) {
	$t            = term_exists( $nom, 'category' ) ?: wp_insert_term( $nom, 'category' );
	$cats[ $nom ] = (int) ( is_array( $t ) ? $t['term_id'] : $t );
}
$articles = [];
foreach ( [
	[ 'Les meilleurs candidats ne vous attendent pas', 'Employeurs', 6 ],
	[ 'La motivation financière, un mythe tenace', 'Candidats', 7 ],
	[ 'Emploi bilingue : ce que les employeurs cherchent', 'Employeurs', 5 ],
] as $i => [ $titre, $cat, $img ] ) {
	$id = wp_insert_post( [
		'post_type' => 'post', 'post_status' => 'publish', 'post_title' => $titre,
		'post_date' => gmdate( 'Y-m-d H:i:s', time() - $i * DAY_IN_SECONDS ),
		'post_excerpt' => 'Les meilleurs profils disparaissent du marché en quelques jours. Voici comment raccourcir votre processus sans sacrifier l\'évaluation.',
		'post_content' => "<!-- wp:paragraph --><p>Introduction de l'article.</p><!-- /wp:paragraph -->\n<!-- wp:heading --><h2>Vous ne perdez pas contre un salaire, vous perdez contre un délai</h2><!-- /wp:heading -->\n<!-- wp:paragraph --><p>" . str_repeat( 'Texte de démonstration pour mesurer la colonne de lecture. ', 40 ) . "</p><!-- /wp:paragraph -->\n<!-- wp:heading --><h2>Retirer les temps morts, pas l'évaluation</h2><!-- /wp:heading -->\n<!-- wp:paragraph --><p>Suite.</p><!-- /wp:paragraph -->",
		'post_category' => [ $cats[ $cat ] ],
		'meta_input' => [ '_pa_banc' => 1 ],
	] );
	set_post_thumbnail( $id, $ids[ $img ] );
	$articles[] = $id;
}
update_field( 'blocs_article', [
	[ 'acf_fc_layout' => 'sommaire', 'titre' => 'Ce que vous allez lire', 'source' => 'auto' ],
	[ 'acf_fc_layout' => 'encadre_a_retenir', 'titre' => 'À retenir', 'points' => [
		[ 'texte' => 'Un profil recherché reste disponible une dizaine de jours.' ],
		[ 'texte' => 'Les temps morts d\'un processus coûtent plus cher que le salaire.' ],
		[ 'texte' => 'Un long délai de réponse est lu comme un manque d\'intérêt.' ],
	] ],
	[ 'acf_fc_layout' => 'signature_auteur', 'auteur' => 1, 'nom' => 'Mélanie Roy', 'fonction' => 'Conseillère en recrutement · Permalliance', 'lien_linkedin' => 'https://www.linkedin.com/' ],
], $articles[0] );

// ---------------------------------------------------------------- postes
$postes = [];
if ( post_type_exists( 'poste' ) ) {
	foreach ( [
		[ 'Mécanicien d\'atelier', 'Saint-Jérôme', 'Présentiel', 'Mécanique', [ 'min' => 60000, 'max' => 70000 ] ],
		[ 'Estimateur(trice) électrique', 'Montréal', 'Hybride', 'Estimation', [ 'min' => 60000, 'max' => 70000 ] ],
		[ 'Agent(e) logistique et transport', 'Québec', 'Présentiel', 'Logistique', [ 'min' => 52000, 'max' => 58000 ] ],
		[ 'Commis aux comptes payables', 'Montréal', 'Hybride', 'Finance et comptabilité', [ 'min' => 50000, 'max' => 70000 ] ],
	] as [ $titre, $ville, $mode, $cat, $sal ] ) {
		$id = wp_insert_post( [ 'post_type' => 'poste', 'post_status' => 'publish', 'post_title' => $titre, 'post_content' => '<p>Description.</p>', 'meta_input' => [ '_pa_banc' => 1, '_pa_crm_slug' => 'BANC' . wp_rand(), '_pa_salaire' => $sal + [ 'devise' => 'CAD', 'unite' => 'YEAR' ] ] ] );
		wp_set_object_terms( $id, $ville, 'poste_ville' );
		wp_set_object_terms( $id, $mode, 'poste_mode' );
		wp_set_object_terms( $id, $cat, 'poste_categorie' );
		$postes[] = $id;
	}
}
$secteurs = get_terms( [ 'taxonomy' => 'poste_categorie', 'hide_empty' => false, 'fields' => 'ids' ] );

// ---------------------------------------------------------------- page de sections
$page = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Banc — sections', 'post_name' => 'banc-sections', 'meta_input' => [ '_pa_banc' => 1, '_wp_page_template' => 'page-large' ] ] );

$sections = [
	[ 'acf_fc_layout' => 'hero', 'fond' => 'vert_motif', 'hauteur' => 'normale', 'surtitre' => 'Parlons-en', 'titre' => 'Contact', 'chapo' => 'Employeurs ou candidats : on répond à vos questions et on vous accompagne dans vos démarches de recrutement.', 'boutons' => [ [ 'libelle' => 'Voir les postes', 'lien' => $lien( '/postes-disponibles/' ) ], [ 'libelle' => 'Nous écrire', 'lien' => $lien( '/contact/' ) ] ] ],
	[ 'acf_fc_layout' => 'bande_images', 'images' => array_map( $photo, [ 0, 1, 2, 3, 4, 5 ] ), 'hauteur' => 'normale', 'fond' => 'clair', 'espacement' => 'normal' ],
	[ 'acf_fc_layout' => 'texte_riche', 'titre' => 'Renseignements recueillis', 'contenu' => '<p>Nous recueillons seulement les renseignements nécessaires au traitement de votre candidature.</p><p>Ils sont conservés dans notre système de suivi, jamais sur le site.</p>', 'mesure' => 'etroite', 'ancre' => 'renseignements', 'fond' => 'clair', 'espacement' => 'normal' ],
	[ 'acf_fc_layout' => 'texte_deux_colonnes', 'titre' => 'Spécialistes de l\'industriel.', 'niveau' => 'h2', 'contenu' => '<p>Notre connaissance approfondie du recrutement dans les secteurs industriels nous permet de trouver les talents qui font avancer vos projets.</p>', 'boutons' => [ [ 'libelle' => 'Nos secteurs', 'lien' => $lien( '/pour-les-employeurs/' ) ] ], 'proportion' => 'moitie', 'fond' => 'clair', 'espacement' => 'normal' ],
	[ 'acf_fc_layout' => 'texte_image', 'surtitre' => '', 'titre' => 'Notre Approche', 'contenu' => '<p>Notre approche est ancrée dans une compréhension fine de vos besoins et de votre culture d\'entreprise.</p>', 'image' => $photo( 6 ), 'position_image' => 'droite', 'bouton' => [ 'libelle' => 'En savoir plus', 'lien' => $lien( '/a-propos-de-notre-agence-de-recrutement/' ) ], 'fond' => 'clair', 'espacement' => 'normal' ],
	[ 'acf_fc_layout' => 'bande_citation', 'citation' => 'Permalliance va droit au but. En une semaine, j\'avais trois entrevues sérieuses.', 'auteur' => 'Thomas L.', 'role' => 'machiniste CNC', 'image' => $photo( 1 ), 'position_image' => 'gauche', 'fond' => 'vert_motif', 'espacement' => 'normal' ],
	[ 'acf_fc_layout' => 'grille_secteurs', 'surtitre' => '', 'titre' => 'Nos secteurs', 'colonnes' => '2', 'items' => [
		[ 'icone' => $icone, 'titre' => 'Industries de la Fabrication', 'description' => 'Nous propulsons les manufacturiers avec des talents qualifiés.', 'lien' => '' ],
		[ 'icone' => $icone, 'titre' => 'Construction', 'description' => 'Nous bâtissons les équipes qui construisent le Québec.', 'lien' => '' ],
		[ 'icone' => $icone, 'titre' => 'Logistique', 'description' => 'Des équipes fiables pour vos entrepôts et vos routes.', 'lien' => '' ],
		[ 'icone' => $icone, 'titre' => 'Services professionnels', 'description' => 'Nous ciblons des professionnels qui font la différence.', 'lien' => '' ],
	], 'fond' => 'clair', 'espacement' => 'normal' ],
	[ 'acf_fc_layout' => 'etapes_numerotees', 'surtitre' => 'Notre processus', 'titre' => 'Cinq étapes', 'colonnes' => '3', 'etapes' => [
		[ 'titre' => 'Comprendre vos besoins', 'description' => 'On commence par une discussion pour cerner le poste.' ],
		[ 'titre' => 'Chercher activement', 'description' => 'Nous sollicitons notre réseau.' ],
		[ 'titre' => 'Des entrevues qui vont droit au but', 'description' => 'Nos entrevues structurées permettent d\'évaluer.' ],
		[ 'titre' => 'Vérification des références', 'description' => 'Parce qu\'un bon CV ne suffit pas.' ],
		[ 'titre' => 'Accompagnement', 'description' => 'Jusqu\'à l\'intégration.' ],
	], 'fond' => 'vert', 'espacement' => 'normal' ],
	[ 'acf_fc_layout' => 'liste_services', 'titre' => 'Nos Services', 'chapo' => 'Nous offrons une gamme complète de services de recrutement.', 'colonnes' => '2', 'items' => [
		[ 'icone' => $icone, 'libelle' => 'Recherche et sélection de candidats', 'lien' => '' ],
		[ 'icone' => $icone, 'libelle' => 'Placement permanent', 'lien' => '' ],
		[ 'icone' => $icone, 'libelle' => 'Évaluation des compétences', 'lien' => '' ],
	], 'fond' => 'clair', 'espacement' => 'normal' ],
	[ 'acf_fc_layout' => 'cartes_listes', 'titre' => 'Exemples de postes comblés', 'colonnes' => '3', 'items' => [
		[ 'numero' => '', 'titre' => 'Secteur industriel:', 'liste' => "Superviseur de production\nResponsable maintenance\nMachiniste" ],
		[ 'numero' => '', 'titre' => 'Secteur de la construction:', 'liste' => "Estimateur\nChargé de projets" ],
		[ 'numero' => '', 'titre' => 'Postes administratifs', 'liste' => "Adjointe administrative\nCommis comptable" ],
	], 'fond' => 'clair', 'espacement' => 'normal' ],
	[ 'acf_fc_layout' => 'faq', 'surtitre' => '', 'titre' => 'Foire Aux Questions', 'questions' => [
		[ 'question' => 'Est-ce que Permalliance retient des frais aux candidats ?', 'reponse' => '<p>Non, Permalliance ne retient aucuns frais.</p>' ],
		[ 'question' => 'Quels types d\'emplois sont disponibles ?', 'reponse' => '<p>Nous proposons des offres dans de nombreux secteurs.</p>' ],
		[ 'question' => 'Combien de temps prend le processus ?', 'reponse' => '<p>Le temps de recrutement peut varier.</p>' ],
	], 'balisage_faq' => 1, 'fond' => 'clair', 'espacement' => 'normal' ],
	[ 'acf_fc_layout' => 'temoignages', 'surtitre' => '', 'titre' => 'Ce qu\'ils en disent', 'colonnes' => '3', 'items' => [
		[ 'portrait' => $photo( 2 ), 'citation' => '« On m\'a trouvé un poste qui correspond vraiment à ce que je cherchais. »', 'nom' => 'Karim B.', 'role' => 'Machiniste CNC' ],
		[ 'portrait' => $photo( 3 ), 'citation' => '« Chaque étape m\'a été expliquée clairement. »', 'nom' => 'Julie T.', 'role' => 'Coordonnatrice de bureau' ],
		[ 'portrait' => $photo( 4 ), 'citation' => '« L\'équipe connaît le secteur. »', 'nom' => 'Marc D.', 'role' => 'Ingénieur en chef' ],
	], 'fond' => 'clair', 'espacement' => 'normal' ],
	[ 'acf_fc_layout' => 'logos_partenaires', 'titre' => 'Ils nous font confiance', 'logos' => array_map( static fn( $i ) => [ 'image' => $icone, 'nom' => "Client $i", 'lien' => '' ], range( 1, 6 ) ), 'niveaux_de_gris' => 1, 'fond' => 'clair', 'espacement' => 'serre' ],
	[ 'acf_fc_layout' => 'grille_postes', 'titre' => 'Emplois récents', 'source' => 'recents', 'nombre' => 6, 'afficher_filtres' => 1, 'lien_voir_tout' => $lien( '/postes-disponibles/', 'Voir tous les postes' ), 'etat_vide' => 'Aucun poste ouvert pour l\'instant.', 'fond' => 'clair', 'espacement' => 'normal' ],
	[ 'acf_fc_layout' => 'grille_articles', 'titre' => 'À lire ensuite', 'source' => 'recents', 'nombre' => 3, 'afficher_filtres' => 1, 'exclure_vedette' => 0, 'etat_vide' => 'Aucun article pour l\'instant.', 'fond' => 'clair', 'espacement' => 'normal' ],
	[ 'acf_fc_layout' => 'article_en_vedette', 'source' => 'dernier', 'etiquette' => 'En vedette', 'fond' => 'clair', 'espacement' => 'normal' ],
	[ 'acf_fc_layout' => 'bande_cta', 'titre' => 'Vous lisez le marché. Voyez qui embauche.', 'sous_titre' => 'Les postes ouverts chez nos clients, mis à jour chaque jour.', 'bouton' => [ 'libelle' => 'Voir les postes ouverts', 'lien' => $lien( '/postes-disponibles/' ) ], 'fond' => 'clair', 'espacement' => 'normal' ],
	[ 'acf_fc_layout' => 'formulaire_candidature', 'titre' => 'Postuler à ce poste', 'intro' => 'Pas besoin d\'un CV parfait. Dites-nous l\'essentiel, on vous rappelle dans les 24 h.', 'poste' => $postes[0] ?? 0, 'fond' => 'clair', 'espacement' => 'normal' ],
	[ 'acf_fc_layout' => 'formulaire_depot_cv', 'titre' => 'Un processus simplifié, sans CV', 'intro' => 'Votre profil LinkedIn suffit.', 'secteurs' => $secteurs, 'fond' => 'clair', 'espacement' => 'normal' ],
	[ 'acf_fc_layout' => 'formulaire_employeur', 'titre' => 'Notre garantie de remplacement', 'intro' => 'Un recrutement réussi est un investissement durable.', 'fond' => 'clair', 'espacement' => 'normal' ],
	[ 'acf_fc_layout' => 'formulaire_contact', 'titre' => 'Écrivez-nous', 'intro' => 'On vous répond en 24 h, ouvrable.', 'sujets' => [ [ 'libelle' => 'Je cherche un emploi' ], [ 'libelle' => 'Je veux recruter' ] ], 'fond' => 'clair', 'espacement' => 'normal' ],
	[ 'acf_fc_layout' => 'bloc_coordonnees', 'titre' => 'Nous joindre', 'telephone' => '+1 (438) 842-1326', 'adresse' => "Permalliance inc.\nSaint-Jérôme, Qc", 'heures' => [ [ 'jours' => 'Lundi–Vendredi', 'plage' => '9 h 00 à 17 h 00' ], [ 'jours' => 'Samedi–Dimanche', 'plage' => 'Fermé' ] ], 'fond' => 'clair', 'espacement' => 'normal' ],
];
update_field( 'sections', $sections, $page );

// ---------------------------------------------------------------- pile « Contact » (283:842 / 283:843)
// Mêmes textes que la pile Figma : tests/conformite-figma.py compare les cotes au pixel.
$contact = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Banc — contact', 'post_name' => 'banc-contact', 'meta_input' => [ '_pa_banc' => 1, '_wp_page_template' => 'page-large' ] ] );
update_field( 'sections', [
	[ 'acf_fc_layout' => 'hero', 'fond' => 'vert_motif', 'hauteur' => 'normale', 'surtitre' => 'Parlons-en', 'titre' => 'Contact', 'chapo' => 'Employeurs ou candidats : on répond à vos questions et on vous accompagne dans vos démarches de recrutement.', 'boutons' => [] ],
	[ 'acf_fc_layout' => 'bloc_coordonnees', 'titre' => 'Nous joindre', 'telephone' => '+1 (438) 842-1326', 'adresse' => "Permalliance inc.\nSaint-Jérôme, QC", 'heures' => [ [ 'jours' => 'Lundi–Vendredi', 'plage' => '9 h 00 à 17 h 00' ], [ 'jours' => 'Samedi–Dimanche', 'plage' => 'fermé' ] ], 'fond' => 'clair', 'espacement' => 'normal' ],
	[ 'acf_fc_layout' => 'bande_cta', 'titre' => 'Vous lisez le marché. Voyez qui embauche.', 'sous_titre' => 'Les postes ouverts chez nos clients, mis à jour chaque jour.', 'bouton' => [ 'libelle' => 'Voir les postes ouverts', 'lien' => $lien( '/postes-disponibles/' ) ], 'fond' => 'clair', 'espacement' => 'normal' ],
], $contact );

WP_CLI::success( sprintf( 'Page %d (%d sections), page contact %d, article à blocs %d, %d postes.', $page, count( $sections ), $contact, $articles[0], count( $postes ) ) );
