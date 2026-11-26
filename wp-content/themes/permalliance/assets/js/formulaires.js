/**
 * Formulaires — validation, masque du téléphone, dépôt du CV, envoi.
 *
 * Règles (spécification des états du 18 septembre 2026, sections E, F, G) :
 * - un champ se valide à la sortie, s'il a été touché ; en erreur, il se
 *   revalide à la frappe ; tout se revalide à l'envoi ;
 * - les phrases de refus sont celles de l'extension (PA_Garde::MESSAGES),
 *   reçues dans window.paFormulaires : navigateur et serveur disent la même
 *   chose avec les mêmes mots ;
 * - l'exigence conjointe CV-ou-LinkedIn s'affiche au groupe, aucun des deux
 *   champs ne prend aria-invalid ;
 * - le bouton n'est jamais désactivé pendant l'envoi (aria-busy) ;
 * - un échec conserve tout ce qui a été saisi.
 */
( function () {
	'use strict';

	var cfg = window.paFormulaires;
	if ( ! cfg ) {
		return;
	}
	var M = cfg.messages;
	var NOMBRES = [ '', 'un', 'deux', 'trois', 'quatre', 'cinq', 'six', 'sept', 'huit', 'neuf' ];
	var GRACE = 400; // ms avant d'afficher la jauge

	function message( cle ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var i = 0;
		return ( M[ cle ] || cle ).replace( /%s/g, function () {
			return args[ i++ ];
		} );
	}

	/** 12 999 999 octets → « 12,4 » — même calcul que PA_Garde::mo(). */
	function mo( octets ) {
		return ( octets / 1048576 ).toFixed( 1 ).replace( '.', ',' );
	}

	// -----------------------------------------------------------------
	// Règles — miroir de PA_Garde::erreur_courriel() et erreur_telephone()
	// -----------------------------------------------------------------

	function erreurCourriel( v ) {
		var a = v.indexOf( '@' );
		if ( a < 0 ) {
			return message( 'courriel_arobase' );
		}
		if ( v.slice( a + 1 ).indexOf( '.' ) < 0 ) {
			return message( 'courriel_domaine' );
		}
		return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( v ) ? null : message( 'courriel_domaine' );
	}

	function chiffres( v ) {
		var c = v.replace( /\D+/g, '' );
		return 11 === c.length && '1' === c.charAt( 0 ) ? c.slice( 1 ) : c;
	}

	function erreurTelephone( v ) {
		var n = chiffres( v ).length;
		if ( 0 === n || 10 === n ) {
			return null;
		}
		return n < 10 ? message( 'telephone', NOMBRES[ 10 - n ] ) : message( 'telephone_trop', String( n ) );
	}

	/** Masque à la frappe : 4380000000 → (438) 000-0000, comme le texte indicatif des maquettes. */
	function masquer( v ) {
		var c = chiffres( v );
		if ( c.length > 10 ) {
			return v;
		}
		if ( c.length <= 3 ) {
			return c ? '(' + c : '';
		}
		if ( c.length <= 6 ) {
			return '(' + c.slice( 0, 3 ) + ') ' + c.slice( 3 );
		}
		return '(' + c.slice( 0, 3 ) + ') ' + c.slice( 3, 6 ) + '-' + c.slice( 6 );
	}

	// -----------------------------------------------------------------
	// Affichage des erreurs
	// -----------------------------------------------------------------

	function boiteErreur( saisie ) {
		return document.getElementById( saisie.id + '-erreur' );
	}

	function decrire( saisie, ajouter, id ) {
		var ids = ( saisie.getAttribute( 'aria-describedby' ) || '' ).split( /\s+/ ).filter( function ( x ) {
			return x && x !== id;
		} );
		if ( ajouter ) {
			ids.push( id );
		}
		if ( ids.length ) {
			saisie.setAttribute( 'aria-describedby', ids.join( ' ' ) );
		} else {
			saisie.removeAttribute( 'aria-describedby' );
		}
	}

	function marquer( saisie, texte ) {
		var boite = boiteErreur( saisie );
		var champ = saisie.closest( '[data-pa-champ]' );
		if ( ! boite ) {
			return;
		}
		if ( texte ) {
			boite.textContent = texte;
			boite.hidden = false;
			saisie.setAttribute( 'aria-invalid', 'true' );
			champ.classList.add( 'est-en-erreur' );
		} else {
			boite.textContent = '';
			boite.hidden = true;
			saisie.removeAttribute( 'aria-invalid' );
			champ.classList.remove( 'est-en-erreur' );
		}
		decrire( saisie, !! texte, boite.id );
	}

	function erreurDe( saisie ) {
		var v = 'checkbox' === saisie.type ? '' : saisie.value.trim();
		if ( 'checkbox' === saisie.type ) {
			return saisie.required && ! saisie.checked ? message( saisie.getAttribute( 'data-pa-message' ) ) : null;
		}
		if ( 'file' === saisie.type ) {
			return saisie._paRefus || null;
		}
		if ( saisie.required && '' === v ) {
			return message( 'requis' );
		}
		if ( '' === v ) {
			return null;
		}
		if ( 'email' === saisie.type ) {
			return erreurCourriel( v );
		}
		if ( 'tel' === saisie.type ) {
			return erreurTelephone( v );
		}
		return null;
	}

	// -----------------------------------------------------------------
	// Groupe CV-ou-LinkedIn
	// -----------------------------------------------------------------

	function groupe( form ) {
		var aide = form.querySelector( '[data-pa-groupe-message]' );
		if ( ! aide ) {
			return null;
		}
		return {
			aide: aide,
			linkedin: form.querySelector( 'input[name="linkedin"]' ),
			cv: form.querySelector( 'input[name="cv"]' ),
		};
	}

	function groupeVide( g ) {
		return ! ( g.linkedin && g.linkedin.value.trim() ) && ! ( g.cv && g.cv.files && g.cv.files.length );
	}

	function marquerGroupe( g, enErreur ) {
		g.aide.classList.toggle( 'est-en-erreur', enErreur );
	}

	// -----------------------------------------------------------------
	// Dépôt du CV : vide → survol → retenu → progression → transmis ; refus
	// -----------------------------------------------------------------

	function etatDepot( depot, etat ) {
		depot.setAttribute( 'data-etat', etat );
		depot.querySelector( '.pa-depot__retenu' ).hidden = ! ( 'retenu' === etat || 'progression' === etat || 'transmis' === etat );
		depot.querySelector( '.pa-depot__progression' ).hidden = ! ( 'progression' === etat || 'transmis' === etat );
	}

	/** Le type est lu dans le fichier : %PDF, conteneur OLE (DOC), ZIP (DOCX). Le serveur tranche. */
	function signature( fichier, rappel ) {
		var lecteur = new FileReader();
		lecteur.onload = function () {
			var o = new Uint8Array( lecteur.result );
			var pdf = 0x25 === o[ 0 ] && 0x50 === o[ 1 ] && 0x44 === o[ 2 ] && 0x46 === o[ 3 ];
			var ole = 0xd0 === o[ 0 ] && 0xcf === o[ 1 ] && 0x11 === o[ 2 ] && 0xe0 === o[ 3 ];
			var zip = 0x50 === o[ 0 ] && 0x4b === o[ 1 ] && 0x03 === o[ 2 ] && 0x04 === o[ 3 ];
			rappel( pdf || ole || zip );
		};
		lecteur.onerror = function () {
			rappel( true ); // illisible ici : le serveur jugera
		};
		lecteur.readAsArrayBuffer( fichier.slice( 0, 8 ) );
	}

	function brancherDepot( form, depot ) {
		var entree = depot.querySelector( 'input[type="file"]' );
		var zone = depot.querySelector( '.pa-depot__zone' );

		function retenir() {
			var f = entree.files && entree.files[ 0 ];
			entree._paRefus = null;
			if ( ! f ) {
				etatDepot( depot, 'vide' );
				marquer( entree, null );
				return;
			}
			if ( f.size > cfg.cvMax ) {
				refuser( message( 'cv_taille', mo( f.size ) ) );
				return;
			}
			signature( f, function ( ok ) {
				if ( ! ok ) {
					var nom = f.name;
					var ext = nom.indexOf( '.' ) > -1 ? nom.split( '.' ).pop().toLowerCase() : '?';
					refuser( message( 'cv_format', nom, ext ) );
					return;
				}
				depot.querySelector( '[data-pa-nom]' ).textContent = f.name;
				depot.querySelector( '[data-pa-taille]' ).textContent = f.size < 1048576 ? Math.max( 1, Math.round( f.size / 1024 ) ) + ' Ko' : mo( f.size ) + ' Mo';
				etatDepot( depot, 'retenu' );
				marquer( entree, null );
				var g = groupe( form );
				if ( g ) {
					marquerGroupe( g, false );
				}
			} );
		}

		function refuser( texte ) {
			entree._paRefus = texte;
			etatDepot( depot, 'refus' );
			marquer( entree, texte );
		}

		entree.addEventListener( 'change', retenir );

		// Le survol de dépôt est une classe posée ici, pas :hover — qui n'existe pas au doigt.
		[ 'dragenter', 'dragover' ].forEach( function ( ev ) {
			zone.addEventListener( ev, function ( e ) {
				e.preventDefault();
				depot.classList.add( 'est-survole' );
			} );
		} );
		[ 'dragleave', 'drop' ].forEach( function ( ev ) {
			zone.addEventListener( ev, function ( e ) {
				e.preventDefault();
				depot.classList.remove( 'est-survole' );
			} );
		} );
		zone.addEventListener( 'drop', function ( e ) {
			if ( e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length ) {
				entree.files = e.dataTransfer.files;
				retenir();
			}
		} );

		depot.querySelector( '[data-pa-retirer]' ).addEventListener( 'click', function () {
			entree.value = '';
			retenir();
			entree.focus();
		} );
	}

	// -----------------------------------------------------------------
	// Formulaire
	// -----------------------------------------------------------------

	function brancher( form ) {
		var saisies = form.querySelectorAll( '.pa-champ__saisie, .pa-consentement__case, .pa-depot__fichier' );
		var resume = form.querySelector( '[data-pa-resume]' );
		var bandeau = form.querySelector( '[data-pa-bandeau]' );
		var bouton = form.querySelector( '[data-pa-envoyer]' );
		var libelle = form.querySelector( '[data-pa-libelle]' );
		var libelleInitial = libelle.textContent;
		var depot = form.querySelector( '[data-pa-depot]' );
		var g = groupe( form );
		var enCours = false;

		if ( depot ) {
			brancherDepot( form, depot );
		}

		Array.prototype.forEach.call( saisies, function ( s ) {
			if ( 'file' === s.type ) {
				return;
			}
			s.addEventListener( 'blur', function () {
				if ( s._paTouche ) {
					marquer( s, erreurDe( s ) );
				}
			} );
			s.addEventListener( 'input', function ( e ) {
				s._paTouche = true;
				if ( 'tel' === s.type && ! ( e.inputType && 0 === e.inputType.indexOf( 'delete' ) ) ) {
					s.value = masquer( s.value );
				}
				if ( 'true' === s.getAttribute( 'aria-invalid' ) ) {
					marquer( s, erreurDe( s ) );
				}
				if ( g && 'linkedin' === s.name && s.value.trim() ) {
					marquerGroupe( g, false );
				}
			} );
			s.addEventListener( 'change', function () {
				s._paTouche = true;
				if ( 'checkbox' === s.type || 'SELECT' === s.tagName ) {
					marquer( s, erreurDe( s ) );
				}
			} );
		} );

		function toutValider() {
			var erreurs = [];
			Array.prototype.forEach.call( saisies, function ( s ) {
				var e = erreurDe( s );
				marquer( s, e );
				if ( e ) {
					erreurs.push( { cible: s, texte: e } );
				}
			} );
			if ( g ) {
				var vide = groupeVide( g );
				marquerGroupe( g, vide );
				if ( vide ) {
					erreurs.push( { cible: g.linkedin || g.cv, texte: g.aide.textContent, groupe: true } );
				}
			}
			// Le résumé suit l'ordre de la page ; l'erreur du groupe prend la place de son aide.
			return erreurs.sort( function ( a, b ) {
				var x = a.groupe ? g.aide : a.cible;
				var y = b.groupe ? g.aide : b.cible;
				return x.compareDocumentPosition( y ) & Node.DOCUMENT_POSITION_FOLLOWING ? -1 : 1;
			} );
		}

		function nomDe( s ) {
			var l = form.querySelector( 'label[for="' + s.id + '"]' ) || document.getElementById( s.id + '-libelle' );
			return l ? l.textContent.replace( /\s*\*\s*$/, '' ).trim() : '';
		}

		function montrerResume( erreurs ) {
			var liste = resume.querySelector( 'ul' );
			resume.querySelector( '.pa-resume__titre' ).textContent = 1 === erreurs.length ? cfg.resume[ 0 ] : cfg.resume[ 1 ].replace( '%d', erreurs.length );
			liste.textContent = '';
			erreurs.forEach( function ( e ) {
				var li = document.createElement( 'li' );
				var a = document.createElement( 'a' );
				a.href = '#' + ( e.groupe ? g.aide.id : e.cible.id );
				a.textContent = e.groupe || 'checkbox' === e.cible.type ? e.texte : ( nomDe( e.cible ) ? nomDe( e.cible ) + ' — ' : '' ) + e.texte;
				a.addEventListener( 'click', function ( ev ) {
					ev.preventDefault();
					( 'file' === e.cible.type ? e.cible.closest( '[data-pa-depot]' ).querySelector( '.pa-depot__zone' ) : e.cible ).scrollIntoView( { block: 'center' } );
					e.cible.focus();
				} );
				li.appendChild( a );
				liste.appendChild( li );
			} );
			resume.hidden = false;
			resume.focus();
		}

		function cacherResume() {
			resume.hidden = true;
		}

		function montrerBandeau( texte ) {
			bandeau.querySelector( 'p' ).textContent = texte;
			bandeau.hidden = false;
		}

		function finEnvoi() {
			enCours = false;
			bouton.removeAttribute( 'aria-busy' );
			libelle.textContent = libelleInitial;
			if ( depot && 'progression' === depot.getAttribute( 'data-etat' ) ) {
				etatDepot( depot, 'retenu' );
			}
			// Un jeton Turnstile ne sert qu'une fois.
			if ( window.turnstile && form.querySelector( '.cf-turnstile' ) ) {
				window.turnstile.reset( form.querySelector( '.cf-turnstile' ) );
			}
		}

		function reussir( texte ) {
			libelle.textContent = cfg.transmis;
			if ( depot && depot.querySelector( 'input' ).files.length ) {
				etatDepot( depot, 'transmis' );
			}
			var conf = document.querySelector( '[data-pa-confirmation="' + form.id + '"]' );
			conf.querySelector( '.pa-confirmation__texte' ).textContent = texte;
			form.hidden = true;
			conf.hidden = false;
			conf.focus();
		}

		function echouer( statut, corps ) {
			finEnvoi();
			var texte = ( corps && corps.message ) || message( 'indisponible' );
			if ( 422 === statut && corps && corps.champ ) {
				var cible = form.querySelector( '[name="' + corps.champ + '"]' );
				if ( cible ) {
					marquer( cible, texte );
					montrerResume( [ { cible: cible, texte: texte } ] );
					return;
				}
			}
			if ( 422 === statut && corps && corps.groupe && g ) {
				marquerGroupe( g, true );
				montrerResume( [ { cible: g.linkedin || g.cv, texte: texte, groupe: true } ] );
				return;
			}
			montrerBandeau( texte );
			bandeau.scrollIntoView( { block: 'center' } );
		}

		function envoyer() {
			enCours = true;
			cacherResume();
			bandeau.hidden = true;
			bouton.setAttribute( 'aria-busy', 'true' );
			libelle.textContent = cfg.envoi;

			var xhr = new XMLHttpRequest();
			var debut = Date.now();
			xhr.open( 'POST', form.action );
			xhr.setRequestHeader( 'Accept', 'application/json' );

			if ( depot && depot.querySelector( 'input' ).files.length ) {
				xhr.upload.addEventListener( 'progress', function ( e ) {
					if ( ! e.lengthComputable || Date.now() - debut < GRACE ) {
						return;
					}
					var p = Math.round( ( e.loaded / e.total ) * 100 );
					etatDepot( depot, 'progression' );
					depot.querySelector( '[data-pa-niveau]' ).style.width = p + '%';
					depot.querySelector( '[data-pa-pourcentage]' ).textContent = p + ' %';
				} );
			}

			xhr.addEventListener( 'load', function () {
				var corps = null;
				try {
					corps = JSON.parse( xhr.responseText );
				} catch ( e ) {
					corps = null;
				}
				if ( 200 === xhr.status || 202 === xhr.status ) {
					reussir( ( corps && corps.message ) || cfg.transmis );
				} else {
					echouer( xhr.status, corps );
				}
			} );
			xhr.addEventListener( 'error', function () {
				echouer( 0, null );
			} );
			xhr.addEventListener( 'timeout', function () {
				echouer( 0, null );
			} );
			xhr.timeout = 120000;
			xhr.send( new FormData( form ) );
		}

		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			if ( enCours ) {
				return;
			}
			var erreurs = toutValider();
			if ( erreurs.length ) {
				montrerResume( erreurs );
				return;
			}
			envoyer();
		} );
	}

	function init() {
		document.querySelectorAll( 'form[data-pa-formulaire]' ).forEach( brancher );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
