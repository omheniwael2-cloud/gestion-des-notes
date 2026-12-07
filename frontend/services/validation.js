// Règles de validation côté interface (le serveur revalide toujours)
const OBLIGATOIRE = 'Ce champ est obligatoire';

export const REGLES = {
  nom: (v) => (!String(v).trim() ? OBLIGATOIRE : null),
  prenom: (v) => (!String(v).trim() ? OBLIGATOIRE : null),
  email: (v) => {
    if (!String(v).trim()) return OBLIGATOIRE;
    return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(String(v).trim()) ? null : "Adresse email invalide (ex. nom@exemple.com)";
  },
  cin: (v) => {
    if (!String(v).trim()) return OBLIGATOIRE;
    return /^[0-9]{8}$/.test(String(v).trim()) ? null : 'Le CIN doit contenir exactement 8 chiffres';
  },
  code: (v) => {
    if (!String(v).trim()) return OBLIGATOIRE;
    return /^[0-9]{6}$/.test(String(v).trim()) ? null : 'Le code doit contenir 6 chiffres';
  },
  password: (v) => {
    if (!v) return OBLIGATOIRE;
    if (v.length < 8) return 'Le mot de passe doit contenir au moins 8 caractères';
    return new TextEncoder().encode(String(v)).length <= 72 ? null : 'Le mot de passe ne doit pas dépasser 72 octets';
  },
  // mot de passe facultatif (modification d'un compte)
  passwordFacultatif: (v) => {
    if (!v) return null;
    if (v.length < 8) return 'Le mot de passe doit contenir au moins 8 caractères';
    return new TextEncoder().encode(String(v)).length <= 72 ? null : 'Le mot de passe ne doit pas dépasser 72 octets';
  },
  loginPassword: (v) => {
    if (!v) return OBLIGATOIRE;
    return new TextEncoder().encode(String(v)).length <= 72 ? null : 'Le mot de passe ne doit pas dépasser 72 octets';
  },
  classe: (v) => (!v ? OBLIGATOIRE : null),
  id_matiere: (v) => (!v ? 'Choisissez une matière' : null),
  intitule: (v) => (!String(v).trim() ? OBLIGATOIRE : null),
  coefficient: (v) => {
    if (v === '' || v === null || v === undefined) return OBLIGATOIRE;
    return Number(v) > 0 ? null : 'Le coefficient doit être supérieur à 0';
  },
};

// valider(valeurs, { champ: 'regle' }) -> { champ: 'message' } (vide si tout est correct)
export function valider(valeurs = {}, champs = {}) {
  const erreurs = {};
  Object.entries(champs).forEach(([champ, regle]) => {
    const fn = typeof regle === 'function' ? regle : REGLES[regle];
    if (typeof fn !== 'function') return;
    const message = fn(valeurs[champ] ?? '');
    if (message) erreurs[champ] = message;
  });
  return erreurs;
}
