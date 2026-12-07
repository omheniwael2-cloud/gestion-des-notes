import { createContext, useContext, useEffect, useState } from 'react';
import { authApi, ecrireToken, lireToken } from '../services/api.js';

const AuthContext = createContext(null);

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null);
  const [chargement, setChargement] = useState(true);

  // Au démarrage : reprendre la session si un jeton valide existe
  useEffect(() => {
    if (!lireToken()) { setChargement(false); return; }
    authApi.me()
      .then((r) => setUser(r.utilisateur))
      .catch(() => ecrireToken(null))
      .finally(() => setChargement(false));
  }, []);

  useEffect(() => {
    const expire = () => setUser(null);
    window.addEventListener('auth:expire', expire);
    return () => window.removeEventListener('auth:expire', expire);
  }, []);

  async function connexion(donnees) {
    const r = await authApi.login(donnees);
    ecrireToken(r.token);
    setUser(r.utilisateur);
    return r.utilisateur;
  }

  async function inscription(donnees) {
    const r = await authApi.inscription(donnees);
    if (!r?.utilisateur?.role) throw new Error('Réponse d’inscription invalide du serveur');
    if (!r.token) return r;
    ecrireToken(r.token);
    setUser(r.utilisateur);
    return r.utilisateur;
  }

  async function mettreAJour(donnees) {
    const r = await authApi.modifierProfil(donnees);
    if (r.reconnecter) {
      ecrireToken(null);
      setUser(null);
    } else {
      setUser(r.utilisateur);
    }
    return r;
  }

  function deconnexion() {
    ecrireToken(null);
    setUser(null);
  }

  return (
    <AuthContext.Provider value={{ user, chargement, connexion, inscription, mettreAJour, deconnexion }}>
      {children}
    </AuthContext.Provider>
  );
}

export const useAuth = () => useContext(AuthContext);
