import React, { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { Sun, Moon, ArrowRight } from 'lucide-react';

export default function Accueil() {
  const [theme, setTheme] = useState(() => localStorage.getItem('theme') || 'light');
  const [logoError, setLogoError] = useState(false);

  const darkMode = theme === 'dark';

  useEffect(() => {
    document.documentElement.setAttribute('data-theme', theme);
    localStorage.setItem('theme', theme);
  }, [theme]);

  return (
    <div className={`accueil-page ${darkMode ? 'is-dark' : ''}`}>
      <div className="accueil-bg-photo" />
      <div className="accueil-overlay" />

      <header className="accueil-header">
        <div className="accueil-brand">
          <div className="accueil-logo-box">
            {!logoError ? (
              <img
                src="/images/logo-sidi-bouzid.png"
                alt="Logo Sidi Bouzid"
                onError={() => setLogoError(true)}
              />
            ) : (
              <span style={{ color: '#0B2545', fontWeight: 800, fontSize: 13 }}>
                FST SBZ
              </span>
            )}
          </div>

          <div className="accueil-title-group">
            <span className="accueil-app-name">
              Gestion <span>Notes</span>
            </span>
            <span className="accueil-sub">Portail Académique • FST</span>
          </div>
        </div>

        <div className="accueil-theme-switch">
          <button
            type="button"
            onClick={() => setTheme('light')}
            className={`accueil-theme-btn ${!darkMode ? 'active' : ''}`}
          >
            <Sun size={15} />
            <span>Moderne Clair</span>
          </button>

          <button
            type="button"
            onClick={() => setTheme('dark')}
            className={`accueil-theme-btn ${darkMode ? 'active' : ''}`}
          >
            <Moon size={15} />
            <span>Sombre Élégant</span>
          </button>
        </div>
      </header>

      <main className="accueil-main">
        <p className="accueil-kicker">— Faculté des Sciences et Techniques</p>
        <h1 className="accueil-headline">
          Vos notes, vos moyennes et vos résultats au même endroit.
        </h1>

        <div className="accueil-cta-wrap">
          <Link to="/login" className="accueil-cta-btn">
            <span>Accéder à mon espace</span>
            <ArrowRight size={18} />
          </Link>
        </div>
      </main>
    </div>
  );
}