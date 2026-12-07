import { useEffect, useRef, useState } from 'react';
import { NavLink, useLocation, useNavigate } from 'react-router-dom';
import {
  BarChart3, Bell, BookOpen, Building2, CalendarX, ChevronDown, ClipboardList,
  FileSpreadsheet, FileText, GraduationCap, LayoutDashboard, LogOut, Menu,
  Settings, ShieldAlert, Trophy, User, UserCog, X,
} from 'lucide-react';
import { useAuth } from '../context/AuthContext.jsx';
import { usePreferences } from '../context/PreferencesContext.jsx';
import { ACCUEIL, nomAffiche } from '../config/constants.js';
import Notifications from './Notifications.jsx';
import Avatar from './Avatar.jsx';
import ThemeToggle from '../pages/ThemeToggle.jsx';

const LIENS = {
  etudiant: [
    ['nav.monEspace', '/espace', LayoutDashboard],
    ['nav.mesResultats', '/espace/resultats', FileText],
    ['nav.mesBulletins', '/bulletins', FileSpreadsheet],
    ['nav.absences', '/absences', CalendarX],
    ['nav.notifications', '/notifications', Bell],
  ],
  enseignant: [
    ['nav.tableauBord', '/enseignant', LayoutDashboard],
    ['nav.etudiants', '/etudiants', GraduationCap],
    ['nav.maMatiere', '/matieres', BookOpen],
    ['nav.notes', '/notes', ClipboardList],
    ['nav.moyennes', '/moyenne', BarChart3],
    ['nav.absences', '/absences', CalendarX],
    ['nav.notifications', '/notifications', Bell],
  ],
  admin: [
    ['nav.tableauBord', '/admin', LayoutDashboard],
    ['nav.etudiants', '/etudiants', GraduationCap],
    ['nav.enseignants', '/enseignants', UserCog],
    ['nav.matieres', '/matieres', BookOpen],
    ['nav.notes', '/notes', ClipboardList],
    ['nav.moyennes', '/moyenne', BarChart3],
    ['nav.majors', '/majors', Trophy],
    ['nav.bulletins', '/bulletins', FileSpreadsheet],
    ['nav.absences', '/absences', CalendarX],
    ['nav.academique', '/academique', Building2],
    ['nav.notifications', '/notifications', Bell],
    ['nav.securite', '/securite', ShieldAlert],
  ],
};

// Barre de navigation verticale (à gauche) + en-tête avec notifications et menu utilisateur
export default function Layout({ children }) {
  const { user, deconnexion } = useAuth();
  const { t } = usePreferences();
  const navigate = useNavigate();
  const { pathname } = useLocation();
  const [ouvert, setOuvert] = useState(false);
  const [menuOuvert, setMenuOuvert] = useState(false);
  const menuZone = useRef(null);
  const liens = LIENS[user?.role] || [];
  const nomUtilisateur = nomAffiche(user);

  // À chaque changement de page : menus refermés et retour en haut de la page
  useEffect(() => {
    setOuvert(false);
    setMenuOuvert(false);
    window.scrollTo(0, 0);
  }, [pathname]);

  // Ferme le tiroir mobile automatiquement si la fenêtre repasse en format bureau
  useEffect(() => {
    const surResize = () => {
      if (window.innerWidth > 960) setOuvert(false);
    };
    window.addEventListener('resize', surResize);
    return () => window.removeEventListener('resize', surResize);
  }, []);

  // Ferme le menu utilisateur au clic extérieur ou touche Échap
  useEffect(() => {
    if (!menuOuvert) return undefined;
    const dehors = (e) => {
      if (menuZone.current && !menuZone.current.contains(e.target)) setMenuOuvert(false);
    };
    const echap = (e) => {
      if (e.key === 'Escape') setMenuOuvert(false);
    };
    document.addEventListener('mousedown', dehors);
    document.addEventListener('keydown', echap);
    return () => {
      document.removeEventListener('mousedown', dehors);
      document.removeEventListener('keydown', echap);
    };
  }, [menuOuvert]);

  function ouvrirPage(chemin) {
    setMenuOuvert(false);
    navigate(chemin);
  }

  function quitter() {
    setMenuOuvert(false);
    deconnexion();
    navigate('/login');
  }

  const detailRole = user.role === 'etudiant'
    ? t('menu.classe', { classe: user.classe || '—' })
    : user.role === 'enseignant'
      ? (user.matiere ? user.matiere.intitule : t('menu.aucuneMatiere'))
      : t('menu.accesComplet');

  return (
    <div className="app">
      <aside className={ouvert ? 'sidebar ouverte' : 'sidebar'}>
        <div className="sidebar-tete">
          <span className="brand">Gestion<span>Notes</span></span>
          <button
            type="button"
            className="btn-icone sombre mobile-seul"
            aria-label={t('nav.fermerMenu')}
            onClick={() => setOuvert(false)}
          >
            <X size={20} />
          </button>
        </div>
        <nav className="side-nav" aria-label={t('nav.aria')}>
          {liens.map(([cleLabel, chemin, Icone]) => (
            <NavLink key={chemin} to={chemin} end={chemin === ACCUEIL[user.role]}>
              <Icone size={19} />{t(cleLabel)}
            </NavLink>
          ))}
        </nav>
      </aside>
      {ouvert && <div className="voile" onClick={() => setOuvert(false)} />}

      <div className="contenu">
        <header className="entete">
          <button
            type="button"
            className="btn-icone grand mobile-seul"
            aria-label={t('nav.ouvrirMenu')}
            onClick={() => setOuvert(true)}
          >
            <Menu size={22} />
          </button>
          <span className="entete-role">{t(`role.${user.role}`)}</span>
          <div className="entete-droite">
            {user.role === 'etudiant' && (
              <NavLink to="/espace/resultats" className="btn-resultats" title={t('nav.mesResultatsTitle')}>
                <FileText size={17} /><span>{t('nav.mesResultats')}</span>
              </NavLink>
            )}
            <ThemeToggle />
            <Notifications />
            <div className="user-menu" ref={menuZone}>
              <button
                type="button"
                className={menuOuvert ? 'entete-profil ouvert' : 'entete-profil'}
                aria-haspopup="menu"
                aria-expanded={menuOuvert}
                aria-label={nomUtilisateur}
                onClick={() => setMenuOuvert((v) => !v)}
              >
                <Avatar user={user} />
                <span className="entete-nom">{nomUtilisateur}</span>
                <ChevronDown size={15} className="entete-chevron" aria-hidden="true" />
              </button>
              {menuOuvert && (
                <div className="user-menu-panneau" role="menu" aria-label={nomUtilisateur}>
                  <div className="user-menu-resume">
                    <Avatar user={user} />
                    <div className="user-menu-infos">
                      <strong>{nomUtilisateur}</strong>
                      <small>{user.email}</small>
                      <span className="user-menu-role">
                        {t(`role.${user.role}`)} · {detailRole}
                      </span>
                    </div>
                  </div>
                  <div className="user-menu-actions">
                    <button
                      type="button"
                      role="menuitem"
                      className={pathname === '/profil' ? 'user-menu-item actif' : 'user-menu-item'}
                      onClick={() => ouvrirPage('/profil')}
                    >
                      <User size={17} />
                      <span>{t('menu.monProfil')}</span>
                    </button>
                    <button
                      type="button"
                      role="menuitem"
                      className={pathname === '/parametres' ? 'user-menu-item actif' : 'user-menu-item'}
                      onClick={() => ouvrirPage('/parametres')}
                    >
                      <Settings size={17} />
                      <span>{t('menu.parametres')}</span>
                    </button>
                    <div className="user-menu-sep" role="separator" />
                    <button
                      type="button"
                      role="menuitem"
                      className="user-menu-item danger"
                      onClick={quitter}
                    >
                      <LogOut size={17} />
                      <span>{t('menu.deconnexion')}</span>
                    </button>
                  </div>
                </div>
              )}
            </div>
          </div>
        </header>
        <main>{children}</main>
      </div>
    </div>
  );
}
