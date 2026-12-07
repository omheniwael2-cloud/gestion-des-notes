import { createContext, useCallback, useContext, useEffect, useState } from 'react';
import { TRADUCTIONS } from '../config/translations.js';

const PREFS_KEY = 'gn_preferences';
const THEME_KEY = 'theme';

export const PREFERENCES_DEFAUT = {
  langue: 'fr',
  densite: 'comfortable', // 'comfortable' | 'compact'
  fond: 'campus',         // 'campus' | 'sober'
  animations: 'normal',   // 'normal' | 'reduced'
};

function lirePreferences() {
  try {
    const brut = localStorage.getItem(PREFS_KEY);
    if (!brut) return { ...PREFERENCES_DEFAUT };
    const parsed = JSON.parse(brut);
    return {
      langue: parsed.langue === 'en' ? 'en' : 'fr',
      densite: parsed.densite === 'compact' ? 'compact' : 'comfortable',
      fond: parsed.fond === 'sober' ? 'sober' : 'campus',
      animations: parsed.animations === 'reduced' ? 'reduced' : 'normal',
    };
  } catch {
    return { ...PREFERENCES_DEFAUT };
  }
}

function lireTheme() {
  try {
    return localStorage.getItem(THEME_KEY) === 'dark' ? 'dark' : 'light';
  } catch {
    return 'light';
  }
}

const PreferencesContext = createContext(null);

export function PreferencesProvider({ children }) {
  const [preferences, setPreferences] = useState(lirePreferences);
  const [theme, setThemeState] = useState(lireTheme);

  // Applique et persiste les préférences sur <html> et dans localStorage
  useEffect(() => {
    const root = document.documentElement;
    root.lang = preferences.langue;
    root.setAttribute('data-density', preferences.densite);
    root.setAttribute('data-bg', preferences.fond);
    root.setAttribute('data-motion', preferences.animations);
    try {
      localStorage.setItem(PREFS_KEY, JSON.stringify(preferences));
    } catch { /* stockage indisponible */ }
  }, [preferences]);

  useEffect(() => {
    document.documentElement.setAttribute('data-theme', theme);
    try {
      localStorage.setItem(THEME_KEY, theme);
    } catch { /* stockage indisponible */ }
  }, [theme]);

  // Synchronisation inter-onglets via localStorage
  useEffect(() => {
    function surStorage(e) {
      if (e.key === THEME_KEY && e.newValue) {
        setThemeState(e.newValue === 'dark' ? 'dark' : 'light');
      }
      if (e.key === PREFS_KEY) {
        setPreferences(lirePreferences());
      }
    }
    window.addEventListener('storage', surStorage);
    return () => window.removeEventListener('storage', surStorage);
  }, []);

  const setTheme = useCallback((valeur) => {
    setThemeState((prev) => {
      const next = typeof valeur === 'function' ? valeur(prev) : valeur;
      return next === 'dark' ? 'dark' : 'light';
    });
  }, []);

  const basculerTheme = useCallback(() => {
    setThemeState((prev) => (prev === 'dark' ? 'light' : 'dark'));
  }, []);

  const majPreference = useCallback((cle, valeur) => {
    setPreferences((prev) => ({ ...prev, [cle]: valeur }));
  }, []);

  const reinitialiserPreferences = useCallback(() => {
    setPreferences({ ...PREFERENCES_DEFAUT });
    setThemeState('light');
  }, []);

  const t = useCallback((cle, params = {}) => {
    const table = TRADUCTIONS[preferences.langue] || TRADUCTIONS.fr;
    let texte = table[cle] ?? TRADUCTIONS.fr[cle] ?? cle;
    for (const [k, v] of Object.entries(params)) {
      texte = texte.replaceAll(`{${k}}`, String(v ?? ''));
    }
    return texte;
  }, [preferences.langue]);

  return (
    <PreferencesContext.Provider
      value={{
        preferences,
        theme,
        setTheme,
        basculerTheme,
        majPreference,
        reinitialiserPreferences,
        t,
      }}
    >
      {children}
    </PreferencesContext.Provider>
  );
}

export const usePreferences = () => useContext(PreferencesContext);
