import { useState } from 'react';
import { Link } from 'react-router-dom';
import {
  ArrowLeft, ArrowRight, Globe, LayoutGrid, Moon, Palette, RotateCcw,
  ShieldCheck, Sparkles, Sun, User,
} from 'lucide-react';
import { useAuth } from '../context/AuthContext.jsx';
import { usePreferences } from '../context/PreferencesContext.jsx';
import { ACCUEIL, nomAffiche } from '../config/constants.js';
import { LANGUES } from '../config/translations.js';
import Avatar from '../components/Avatar.jsx';
import Message from '../components/Message.jsx';

// Carte de section réutilisable pour faciliter l'ajout futur de nouveaux groupes de paramètres
function SectionParametre({ icone: Icone, titre, description, couleur = '#087db8', fond = '#d2eaf9', children }) {
  return (
    <div className="carte settings-carte">
      <div className="settings-entete">
        <span className="stat-icon-box" style={{ backgroundColor: fond, color: couleur }}>
          <Icone size={20} strokeWidth={2.2} />
        </span>
        <div>
          <h2>{titre}</h2>
          {description && <p className="settings-desc">{description}</p>}
        </div>
      </div>
      <div className="settings-corps">{children}</div>
    </div>
  );
}

// Sélecteur segmenté à options multiples (accessible et cohérent avec le design du projet)
function ChoixGroupe({ label, valeur, options, onChange }) {
  return (
    <div className="settings-ligne">
      <span className="settings-label">{label}</span>
      <div className="settings-options" role="radiogroup" aria-label={label}>
        {options.map((opt) => {
          const actif = valeur === opt.valeur;
          const IconeOpt = opt.icone;
          return (
            <button
              key={opt.valeur}
              type="button"
              role="radio"
              aria-checked={actif}
              className={actif ? 'settings-opt actif' : 'settings-opt'}
              onClick={() => onChange(opt.valeur)}
            >
              {IconeOpt && <IconeOpt size={15} />}
              <span>{opt.label}</span>
            </button>
          );
        })}
      </div>
    </div>
  );
}

export default function Parametres() {
  const { user } = useAuth();
  const {
    preferences,
    theme,
    setTheme,
    majPreference,
    reinitialiserPreferences,
    t,
  } = usePreferences();
  const [feedback, setFeedback] = useState('');

  const accueil = ACCUEIL[user.role] || '/';
  const nomUtilisateur = nomAffiche(user);

  function appliquer(action, messageCle = 'settings.enregistre') {
    action();
    setFeedback(messageCle);
  }

  return (
    <section className="fond-campus">
      <Link to={accueil} className="lien-retour">
        <ArrowLeft size={16} />
        {t('settings.retour')}
      </Link>

      <div className="bandeau">
        <div>
          <h1>{t('settings.titre')}</h1>
          <p>{t('settings.sousTitre')}</p>
        </div>
        <button
          type="button"
          className="btn-secondary"
          onClick={() => appliquer(reinitialiserPreferences, 'settings.reinitialise')}
        >
          <RotateCcw size={16} />
          <span>{t('settings.reinitialiser')}</span>
        </button>
      </div>

      {feedback && <Message succes={t(feedback)} />}

      <div className="deux-colonnes">
        <SectionParametre
          icone={Globe}
          titre={t('settings.langueTitre')}
          description={t('settings.langueDesc')}
          couleur="#0284c7"
          fond="#e0f2fe"
        >
          <div className="settings-ligne">
            <label htmlFor="select-langue" className="settings-label">
              {t('settings.langueLabel')}
            </label>
            <select
              id="select-langue"
              value={preferences.langue}
              onChange={(e) => appliquer(() => majPreference('langue', e.target.value))}
              className="settings-select"
            >
              {LANGUES.map((l) => (
                <option key={l.code} value={l.code}>
                  {l.natif}
                </option>
              ))}
            </select>
          </div>
        </SectionParametre>

        <SectionParametre
          icone={Palette}
          titre={t('settings.apparenceTitre')}
          description={t('settings.apparenceDesc')}
          couleur="#7c3aed"
          fond="#ede9fe"
        >
          <ChoixGroupe
            label={t('settings.themeLabel')}
            valeur={theme}
            onChange={(val) => appliquer(() => setTheme(val))}
            options={[
              { valeur: 'light', label: t('settings.themeClair'), icone: Sun },
              { valeur: 'dark', label: t('settings.themeSombre'), icone: Moon },
            ]}
          />
          <ChoixGroupe
            label={t('settings.fondLabel')}
            valeur={preferences.fond}
            onChange={(val) => appliquer(() => majPreference('fond', val))}
            options={[
              { valeur: 'campus', label: t('settings.fondCampus') },
              { valeur: 'sober', label: t('settings.fondSobre') },
            ]}
          />
        </SectionParametre>

        <SectionParametre
          icone={LayoutGrid}
          titre={t('settings.affichageTitre')}
          description={t('settings.affichageDesc')}
          couleur="#0f766e"
          fond="#e6f4f1"
        >
          <ChoixGroupe
            label={t('settings.densiteLabel')}
            valeur={preferences.densite}
            onChange={(val) => appliquer(() => majPreference('densite', val))}
            options={[
              { valeur: 'comfortable', label: t('settings.densiteConfortable') },
              { valeur: 'compact', label: t('settings.densiteCompacte') },
            ]}
          />
          <ChoixGroupe
            label={t('settings.animationsLabel')}
            valeur={preferences.animations}
            onChange={(val) => appliquer(() => majPreference('animations', val))}
            options={[
              { valeur: 'normal', label: t('settings.animationsNormales'), icone: Sparkles },
              { valeur: 'reduced', label: t('settings.animationsReduites') },
            ]}
          />
        </SectionParametre>

        <SectionParametre
          icone={ShieldCheck}
          titre={t('settings.compteTitre')}
          description={t('settings.compteDesc')}
          couleur="#ea580c"
          fond="#ffedd5"
        >
          <div className="settings-profil-resume">
            <Avatar user={user} />
            <div>
              <strong>{nomUtilisateur}</strong>
              <small>{user.email}</small>
            </div>
            <span className="badge">{t(`role.${user.role}`)}</span>
          </div>
          {user.role === 'etudiant' && user.classe && (
            <p className="settings-meta">
              {t('profil.classe')} : <strong>{user.classe}</strong>
            </p>
          )}
          {user.role === 'enseignant' && (
            <p className="settings-meta">
              {t('profil.maMatiere')} : <strong>{user.matiere ? user.matiere.intitule : t('menu.aucuneMatiere')}</strong>
            </p>
          )}
          <Link to="/profil" className="lien-ligne">
            <User size={16} />
            <span>{t('settings.gererProfil')}</span>
            <ArrowRight size={16} className="fin" />
          </Link>
        </SectionParametre>
      </div>
    </section>
  );
}
