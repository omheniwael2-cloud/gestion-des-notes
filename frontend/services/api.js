// Tous les appels au backend passent par le protocole SOAP (enveloppes XML).
const BASE_URL = import.meta.env.VITE_API_URL || 'http://localhost:8000';
const TOKEN_KEY = 'gn_token';
const SOAP_NS = 'urn:gestion-notes';
const ENV_NS = 'http://schemas.xmlsoap.org/soap/envelope/';
const XSI_NS = 'http://www.w3.org/2001/XMLSchema-instance';

export function lireToken() {
  try { return localStorage.getItem(TOKEN_KEY); } catch { return null; }
}
export function ecrireToken(token) {
  try { token ? localStorage.setItem(TOKEN_KEY, token) : localStorage.removeItem(TOKEN_KEY); } catch { /* stockage indisponible */ }
}

function echapper(valeur) {
  return String(valeur)
    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;').replace(/'/g, '&apos;');
}

function enveloppe(operation, parametres) {
  const champs = Object.entries(parametres)
    .filter(([, valeur]) => valeur !== undefined && valeur !== null && valeur !== '')
    .map(([cle, valeur]) => `<ns:${cle}>${echapper(valeur)}</ns:${cle}>`)
    .join('');
  const jeton = lireToken();
  const entete = jeton
    ? `<SOAP-ENV:Header><ns:jeton>${echapper(jeton)}</ns:jeton></SOAP-ENV:Header>`
    : '<SOAP-ENV:Header/>';
  return `<?xml version="1.0" encoding="UTF-8"?>`
    + `<SOAP-ENV:Envelope xmlns:SOAP-ENV="${ENV_NS}" xmlns:ns="${SOAP_NS}" xmlns:xsi="${XSI_NS}" xmlns:xsd="http://www.w3.org/2001/XMLSchema">`
    + `${entete}<SOAP-ENV:Body><ns:${operation}>${champs}</ns:${operation}></SOAP-ENV:Body></SOAP-ENV:Envelope>`;
}

function elements(node) {
  return Array.from(node.children || []);
}

function texte(node, nom) {
  const trouve = elements(node).find((enfant) => enfant.localName === nom);
  return trouve ? trouve.textContent.trim() : '';
}

function lireNoeud(node) {
  if (node.getAttributeNS(XSI_NS, 'nil') === 'true') return null;
  const enfants = elements(node);
  if (node.getAttribute('array') === 'true') return enfants.map(lireNoeud);
  if (!enfants.length) {
    const texteBrut = node.textContent;
    const type = node.getAttributeNS(XSI_NS, 'type');
    if (type === 'xsd:boolean') return texteBrut === 'true';
    if (['xsd:int', 'xsd:integer', 'xsd:long', 'xsd:decimal', 'xsd:double', 'xsd:float'].includes(type)) {
      return texteBrut === '' ? null : Number(texteBrut);
    }
    return texteBrut;
  }
  const objet = {};
  for (const enfant of enfants) {
    const cle = enfant.localName;
    const valeur = lireNoeud(enfant);
    if (Object.prototype.hasOwnProperty.call(objet, cle)) {
      objet[cle] = Array.isArray(objet[cle]) ? [...objet[cle], valeur] : [objet[cle], valeur];
    } else {
      objet[cle] = valeur;
    }
  }
  return objet;
}

function erreurDepuisFault(doc, statut, operation) {
  const fault = doc.getElementsByTagNameNS(ENV_NS, 'Fault')[0];
  const detail = fault ? elements(fault).find((n) => n.localName === 'detail') : null;
  const soapErreur = detail ? elements(detail)[0] : null;
  const message = soapErreur ? texte(soapErreur, 'erreur') : (fault ? texte(fault, 'faultstring') : 'Erreur SOAP');
  const codeChamp = soapErreur ? texte(soapErreur, 'code') : '';
  const code = Number(codeChamp) || statut;
  const err = new Error(message || `Erreur ${statut}`);
  err.champ = soapErreur ? texte(soapErreur, 'champ') : '';
  err.status = code;
  if (code === 401 && operation !== 'Login') {
    ecrireToken(null);
    window.dispatchEvent(new Event('auth:expire'));
  }
  return err;
}

async function appelSoap(operation, parametres = {}) {
  let res;
  try {
    res = await fetch(BASE_URL + '/soap.php', {
      method: 'POST',
      headers: {
        'Content-Type': 'text/xml; charset=utf-8',
        SOAPAction: `"${SOAP_NS}#${operation}"`,
      },
      body: enveloppe(operation, parametres),
    });
  } catch {
    throw new Error("Impossible de joindre l'API SOAP (le serveur PHP est-il lancé ?)");
  }

  const brut = await res.text();
  const doc = new DOMParser().parseFromString(brut, 'application/xml');
  if (doc.getElementsByTagName('parsererror').length) {
    const apercu = brut.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 200);
    throw new Error(`Réponse SOAP invalide du serveur : ${apercu || 'réponse vide'}`);
  }
  if (doc.getElementsByTagNameNS(ENV_NS, 'Fault').length) {
    throw erreurDepuisFault(doc, res.status, operation);
  }

  const body = doc.getElementsByTagNameNS(ENV_NS, 'Body')[0];
  const reponse = body ? elements(body)[0] : null;
  const resultat = reponse ? elements(reponse).find((n) => n.localName === 'resultat') : null;
  return resultat ? lireNoeud(resultat) : null;
}

export const authApi = {
  login: (donnees) => appelSoap('Login', donnees),
  inscription: (donnees) => appelSoap('Inscription', donnees),
  oubli: (donnees) => appelSoap('MotDePasseOubli', donnees),
  reinitialiser: (donnees) => appelSoap('ReinitialiserMotDePasse', donnees),
  modifierProfil: (donnees) => appelSoap('ModifierProfil', donnees),
  matieres: () => appelSoap('MatieresPubliques'),               // liste publique (inscription enseignant)
  me: () => appelSoap('Me'),
};

export const moyennesApi = {
  liste: () => appelSoap('ListerMoyennes'),     // moyenne de chaque étudiant (admin : générale, enseignant : sa matière)
};

export const notificationsApi = {
  liste: ({ non_lues = '', limit = '' } = {}) => appelSoap('ListerNotifications', { non_lues, limit }),
  creerAnnonce: (donnees) => appelSoap('CreerAnnonce', donnees),
  toutLire: () => appelSoap('ToutLireNotifications'),
  lire: (id) => appelSoap('LireNotification', { id }),
};

export const bulletinsApi = {
  liste: (filtres = {}) => appelSoap('ListerBulletins', filtres),
  apercu: (params) => appelSoap('ApercuBulletin', params),
  detail: (id) => appelSoap('DetailBulletin', { id }),
  generer: (donnees) => appelSoap('GenererBulletin', donnees),
  genererClasse: (donnees) => appelSoap('GenererBulletinsClasse', donnees),
  publier: (id) => appelSoap('PublierBulletin', { id }),
  depublier: (id) => appelSoap('DepublierBulletin', { id }),
  publierClasse: (donnees) => appelSoap('PublierBulletinsClasse', donnees),
  pdf: (id) => appelSoap('TelechargerBulletinPdf', { id }),
};

export const absencesApi = {
  liste: (filtres = {}) => appelSoap('ListerAbsences', filtres),
  statistiques: () => appelSoap('StatistiquesAbsences'),
  creer: (donnees) => appelSoap('CreerAbsence', donnees),
  modifier: (id, donnees) => appelSoap('ModifierAbsence', { id, ...donnees }),
  supprimer: (id) => appelSoap('SupprimerAbsence', { id }),
  justifier: (id, donnees) => appelSoap('JustifierAbsence', { id, ...donnees }),
  statuer: (id, donnees) => appelSoap('StatuerJustificatif', { id, ...donnees }),
  justificatif: (id) => appelSoap('TelechargerJustificatif', { id }),
};

export const academiqueApi = {
  annees: () => appelSoap('ListerAnnees'),
  creerAnnee: (d) => appelSoap('CreerAnnee', d),
  modifierAnnee: (id, d) => appelSoap('ModifierAnnee', { id, ...d }),
  activerAnneeCourante: (id) => appelSoap('ActiverAnneeCourante', { id }),
  groupes: () => appelSoap('ListerGroupes'),
  creerGroupe: (d) => appelSoap('CreerGroupe', d),
  modifierGroupe: (id, d) => appelSoap('ModifierGroupe', { id, ...d }),
  inscriptions: (filtres = {}) => appelSoap('ListerInscriptions', filtres),
  enregistrerInscription: (d) => appelSoap('EnregistrerInscription', d),
  affectations: () => appelSoap('ListerAffectations'),
  creerAffectation: (d) => appelSoap('CreerAffectation', d),
  basculerAffectation: (id) => appelSoap('BasculerAffectation', { id }),
  supprimerAffectation: (id) => appelSoap('SupprimerAffectation', { id }),
  basculerMatiere: (id) => appelSoap('BasculerMatiere', { id }),
};

export const statistiquesApi = {
  globales: (filtres = {}) => appelSoap('StatistiquesGlobales', filtres),
};

export const securiteApi = {
  historiqueNotes: (filtres = {}) => appelSoap('HistoriqueNotes', filtres),
  journal: (filtres = {}) => appelSoap('JournalAudit', filtres),
  sauvegardes: () => appelSoap('ListerSauvegardes'),
  creerSauvegarde: () => appelSoap('CreerSauvegarde'),
  restaurerSauvegarde: (nom) => appelSoap('RestaurerSauvegarde', { nom }),
};

export function telechargerBase64(filename, mime, base64) {
  const brut = atob(base64);
  const bytes = new Uint8Array(brut.length);
  for (let i = 0; i < brut.length; i += 1) {
    bytes[i] = brut.charCodeAt(i);
  }
  const blob = new Blob([bytes], { type: mime || 'application/octet-stream' });
  const url = URL.createObjectURL(blob);
  const lien = document.createElement('a');
  lien.href = url;
  lien.download = filename || 'document';
  document.body.appendChild(lien);
  lien.click();
  lien.remove();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

export const etudiantsApi = {
  liste: ({ q = '', classe = '' } = {}) => appelSoap('ListerEtudiants', { q, classe }),
  detail: (id) => appelSoap('DetailEtudiant', { id }),              // F03
  creer: (e) => appelSoap('CreerEtudiant', e),                      // F01
  modifier: (id, e) => appelSoap('ModifierEtudiant', { id, ...e }), // F04
  supprimer: (id) => appelSoap('SupprimerEtudiant', { id }),        // F05
};

export const matieresApi = {
  liste: (niveau = '') => appelSoap('ListerMatieres', { niveau }),  // F07
  creer: (m) => appelSoap('CreerMatiere', m),                       // F06
  modifier: (id, m) => appelSoap('ModifierMatiere', { id, ...m }),
  supprimer: (id) => appelSoap('SupprimerMatiere', { id }),
};

export const enseignantsApi = {
  liste: () => appelSoap('ListerEnseignants'),
  creer: (e) => appelSoap('CreerEnseignant', e),
  modifier: (id, e) => appelSoap('ModifierEnseignant', { id, ...e }),
  valider: (id) => appelSoap('ValiderEnseignant', { id }),
  supprimer: (id) => appelSoap('SupprimerEnseignant', { id }),
};

export const notesApi = {
  creer: (n) => appelSoap('CreerNote', n),                          // F08
  supprimer: (id) => appelSoap('SupprimerNote', { id }),
  parEtudiant: (id) => appelSoap('NotesEtudiant', { id }),          // F09
  moyenne: (id) => appelSoap('MoyenneEtudiant', { id }),            // F10
  apercu: () => appelSoap('ApercuNotes'),                           // admin : saisie par matière
  parMatiere: (idMatiere) => appelSoap('NotesParMatiere', { idMatiere }), // grille de saisie
};
