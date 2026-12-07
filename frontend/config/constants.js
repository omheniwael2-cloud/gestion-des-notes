export const CLASSES = ['1SI', '2SI', '3SI'];
export const LIBELLE_NIVEAU = { '1SI': 'SI1', '2SI': 'SI2', '3SI': 'SI3' };
export const SEMESTRES = { '1SI': [1, 2], '2SI': [3, 4], '3SI': [5, 6] };

export function formatClasse(classe) {
  return LIBELLE_NIVEAU[classe] || classe;
}

export function nomAffiche(user) {
  if (!user) return '';
  const complet = `${user.prenom || ''} ${user.nom || ''}`.trim();
  if (user.role === 'admin' && complet.toLowerCase() === 'scolarite admin') {
    return 'Admin';
  }
  return complet;
}

export const PROFILS = [
  { valeur: 'etudiant', label: 'Étudiant' },
  { valeur: 'enseignant', label: 'Enseignant' },
  { valeur: 'admin', label: 'Administrateur' },
];
// Profils qui peuvent créer un compte eux-mêmes
export const PROFILS_INSCRIPTION = PROFILS.filter((p) => p.valeur !== 'admin');
export const LIBELLE_ROLE = { etudiant: 'Étudiant', enseignant: 'Enseignant', admin: 'Administrateur' };

// Page d'accueil de chaque rôle
export const ACCUEIL = { etudiant: '/espace', enseignant: '/enseignant', admin: '/admin' };

export const SEUIL_REUSSITE = 10;
