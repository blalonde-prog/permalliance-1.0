# Passerelle Recruit CRM — permalliance.ca

Extension WordPress qui relie le site à Recruit CRM dans les deux sens : les postes descendent du CRM vers le site, les candidatures et les demandes remontent du site vers le CRM. Aucun formulaire n'envoie de courriel.

**Version 1.1.0** · WordPress 6.5+ · PHP 8.1+ · Recruit CRM forfait Business

## Le principe à ne jamais perdre de vue

**Le site ne détient rien.** Pas de CV dans la médiathèque, pas de candidat en base, pas de journal contenant des coordonnées. Une candidature est un passe-plat : le fichier transite par un répertoire temporaire, part vers Recruit CRM, puis est détruit — succès ou échec. L'unique exception, bornée à 72 heures et chiffrée, est la file d'attente de secours de la candidature à un poste.

## Installation

Secrets dans `wp-config.php` ou en variables d'environnement Kinsta — **jamais en base de données** :

```php
define( 'PA_CRM_TOKEN',         '...' ); // jeton dédié au site
define( 'PA_TURNSTILE_SECRET',  '...' );
define( 'PA_TURNSTILE_SITEKEY', '...' );
define( 'PA_SLACK_WEBHOOK',     '...' ); // #nouvelles-candidatures
define( 'DISALLOW_FILE_EDIT', true );
```

L'activation crée la table du journal, enregistre le type de contenu `poste` et planifie la synchronisation (toutes les 15 minutes). Si Rank Math ou Yoast est installé, désactiver leur schéma pour le type `poste` : le JSON-LD `JobPosting` est écrit ici.

## Routes publiques

Toutes sous `POST /wp-json/permalliance/v1/`. Le contrat de chaque route est déclaré en tête de sa classe (`PA_Application::CHAMPS`, `PA_Demandes::CHAMPS`) : le thème rend exactement ces champs.

| Route | Effet | Consentements |
|---|---|---|
| `/candidature` | candidat créé, CV téléversé, assigné au poste, note au dossier, Slack | 2 |
| `/depot-cv` | candidat créé au bassin, sans poste, note au dossier | 2 |
| `/employeur` | tâche au CRM « Business Development », assignée à Bruno, Mélanie collaboratrice ; crochet `pa_demande_employeur` | aucun |
| `/contact` | tâche au CRM « Follow up », assignée à Bruno, Mélanie collaboratrice | 1, obligatoire |

Responsables et types de tâche relevés dans Recruit CRM le 20 novembre 2026 (`PA_Demandes::RESPONSABLE`, `COLLABORATEURS`, `TYPE_TACHE`) ; modifiables par le filtre `pa_crm_responsables`.

**Aucun réglage ne voyage dans le navigateur.** Le formulaire envoie `page_id` ; la route relit les sujets et les secteurs par le filtre `pa_formulaire_reglages` (implémenté par le thème) et revalide le sujet et le secteur reçus.

## Consentements

Les textes et leur version vivent dans `PA_Consentements` (décision du 18 septembre 2026). Le thème les affiche en les demandant à l'extension ; il n'en porte aucune copie. La version est lue côté serveur ; le champ masqué `consentement_version` est **comparé**, jamais consigné. La note au dossier recopie les paragraphes intégraux.

**Toute retouche d'un texte : incrémenter `VERSION` d'abord, reporter `EMPREINTE` ensuite.**

## Bancs d'essai

```
php tests/test-mapper.php          # 52 — confidentialité client, description, salaire
php tests/test-consentements.php   # 46 — version, empreinte, mentions Loi 25, notes
php tests/test-demandes.php        # 93 — contrat, tâches au CRM, revalidation, messages, fichier détruit
```

Aucun ne demande WordPress.

## À régler avant la mise en ligne

1. **Vérifier les chemins et les champs d'API d'écriture** (candidat, CV, assignation, note, **tâche**) contre docs.recruitcrm.io, sur un enregistrement jetable. Indice relevé le 20 novembre 2026 : l'outil Recruit CRM de Claude nomme les champs `contact_number` et `linkedin` et attend les champs personnalisés **par identifiant** (`field_id`). Le code envoie `linkedin_url` et des champs personnalisés **par nom**. À trancher à la source avant d'écrire quoi que ce soit.
2. **`create_contact()`** pour la demande d'employeur, si on veut aussi un contact en plus de la tâche — même vérification, puis brancher sur `pa_demande_employeur`.
3. **Confirmer la correspondance de `remote`** (0/1/2 → Présentiel / Télétravail / Hybride).
4. **Remplir le secteur** des mandats publiés qui n'en ont pas, dans le CRM.
5. **Le type d'emploi** (« Permanent, temps plein ») n'est pas encore enregistré : décision du 22 septembre, à ajouter à `PA_Sync::upsert()` avec la correspondance française côté thème.
6. **Clés Cloudflare Turnstile** (`PA_TURNSTILE_SITEKEY`, `PA_TURNSTILE_SECRET`) : sans elles, les formulaires n'ont pas d'anti-pourriel et les routes acceptent tout envoi.
7. **Page de confidentialité** à désigner dans WordPress (Réglages → Confidentialité) : les formulaires la lient près du bouton d'envoi.
