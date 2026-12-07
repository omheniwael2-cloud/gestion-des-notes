import { useState } from 'react';
import { Link, Navigate, useLocation, useNavigate } from 'react-router-dom';
import { Eye, EyeOff, LogIn } from 'lucide-react';
import { useAuth } from '../context/AuthContext.jsx';
import { ACCUEIL } from '../config/constants.js';
import { valider } from '../services/validation.js';
import useErreurs from '../hooks/useErreurs.js';
import AuthShell from '../components/AuthShell.jsx';

const PROFILS_LISTE = [
  { id: 'etudiant', label: 'Étudiant', placeholderEmail: 'etudiant@exemple.com' },
  { id: 'enseignant', label: 'Enseignant', placeholderEmail: 'enseignant@exemple.com' },
  { id: 'admin', label: 'Administrateur', placeholderEmail: 'admin@exemple.com' },
];

export default function Login() {
  const { user, connexion } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();

  const [role, setRole] = useState('etudiant');
  const [profilClique, setProfilClique] = useState(false);
  const [form, setForm] = useState({ email: '', password: '' });
  const [envoi, setEnvoi] = useState(false);
  const [voirMotDePasse, setVoirMotDePasse] = useState(false);
  const { erreurs, general, setErreurs, setGeneral, effacerErreur } = useErreurs();

  if (user) {
    return <Navigate to={ACCUEIL[user.role] || '/'} replace />;
  }

  const profilActif = PROFILS_LISTE.find((p) => p.id === role) || PROFILS_LISTE[0];

  // Les autres profils se bloquent seulement quand un profil a été cliqué ET que l'email ou le mot de passe n'est pas vide
  const champsRemplis = form.email.trim() !== '' || form.password.trim() !== '';
  const autresProfilsBloques = profilClique && champsRemplis;

  function verifierFormulaireLocal(valeurs) {
    const errLocales = {};
    const emailTrim = (valeurs.email || '').trim();
    const mdp = valeurs.password || '';

    if (!emailTrim) {
      errLocales.email = 'Veuillez saisir votre adresse email.';
    } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(emailTrim)) {
      errLocales.email = 'Adresse email invalide (ex. nom@exemple.com).';
    }

    if (!mdp.trim()) {
      errLocales.password = 'Veuillez saisir votre mot de passe.';
    }

    return errLocales;
  }

  function handleChange(e) {
    const { name, value } = e.target;
    setForm((prev) => ({ ...prev, [name]: value }));
    if (typeof effacerErreur === 'function') {
      effacerErreur(name);
    } else {
      setErreurs((prev) => {
        const copie = { ...prev };
        delete copie[name];
        return copie;
      });
    }
    if (general) setGeneral('');
  }

  async function valide(e) {
    e.preventDefault();
    setErreurs({});
    setGeneral('');

    const errExterne =
      typeof valider === 'function'
        ? valider(form, { email: 'email', password: 'loginPassword' })
        : {};
    const errLocales = verifierFormulaireLocal(form);
    const errFinales = { ...errLocales, ...(errExterne || {}) };

    if (Object.keys(errFinales).length > 0) {
      setErreurs(errFinales);
      setGeneral('Veuillez vérifier les champs saisis.');
      return;
    }

    setEnvoi(true);
    try {
      const u = await connexion({ role, ...form });
      const destination = location.state?.from?.pathname || ACCUEIL[u.role] || '/';
      navigate(destination, { replace: true });
    } catch (e2) {
      setProfilClique(false);
      const msg =
        e2?.response?.data?.message ||
        e2?.message ||
        'Identifiants incorrects. Veuillez réessayer.';
      setGeneral(msg);
    } finally {
      setEnvoi(false);
    }
  }

  return (
    <AuthShell>
      <div style={{ marginBottom: '16px' }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: '10px', marginBottom: '8px' }}>
          <img
            src="/images/logo-sidi-bouzid.png"
            alt="FST Sidi Bouzid"
            style={{ width: '36px', height: '28px', objectFit: 'contain' }}
          />
          <span
            style={{
              fontSize: '12px',
              fontWeight: 800,
              letterSpacing: '0.08em',
              textTransform: 'uppercase',
              color: '#0072b8',
            }}
          >
            Gestion Notes • FST
          </span>
        </div>

        <h1 style={{ margin: 0, fontSize: '26px', fontWeight: 800, color: '#0f3b6e' }}>
          Connexion
        </h1>
        <p style={{ margin: '4px 0 0', fontSize: '14px', color: '#64748b' }}>
          Connectez-vous pour accéder à votre espace
        </p>
      </div>

      <div style={{ marginBottom: '16px' }}>
        <span
          style={{
            display: 'block',
            marginBottom: '8px',
            fontSize: '11px',
            fontWeight: 700,
            textTransform: 'uppercase',
            letterSpacing: '0.06em',
            color: '#64748b',
          }}
        >
          Profil utilisateur
        </span>

        <div
          style={{
            display: 'grid',
            gridTemplateColumns: 'repeat(3, 1fr)',
            gap: '6px',
            padding: '5px',
            borderRadius: '14px',
            background: '#e0f2fe',
          }}
        >
          {PROFILS_LISTE.map((item) => {
            const estActif = role === item.id;
            const estBloque = autresProfilsBloques && !estActif;

            return (
              <button
                key={item.id}
                type="button"
                disabled={estBloque}
                onClick={() => {
                  if (!estBloque) {
                    setRole(item.id);
                    setProfilClique(true);
                    setGeneral('');
                  }
                }}
                style={{
                  padding: '8px 6px',
                  borderRadius: '10px',
                  border: estBloque ? '1px solid #cbd5e1' : 'none',
                  fontSize: '13px',
                  fontWeight: 700,
                  cursor: estBloque ? 'not-allowed' : 'pointer',
                  background: estActif ? '#0072b8' : estBloque ? '#cbd5e1' : 'transparent',
                  color: estActif ? '#ffffff' : estBloque ? '#64748b' : '#0f3b6e',
                  opacity: estBloque ? 0.65 : 1,
                  pointerEvents: estBloque ? 'none' : 'auto',
                  transition: 'all 0.2s ease',
                }}
              >
                {item.label}
              </button>
            );
          })}
        </div>
      </div>

      {general && (
        <div
          role="alert"
          style={{
            marginBottom: '12px',
            padding: '10px 12px',
            borderRadius: '10px',
            background: '#fef2f2',
            border: '1px solid #fecaca',
            color: '#b91c1c',
            fontSize: '13px',
            fontWeight: 600,
          }}
        >
          {general}
        </div>
      )}

      <form onSubmit={valide} noValidate style={{ display: 'flex', flexDirection: 'column', gap: '12px' }}>
        <div>
          <label
            htmlFor="email"
            style={{ display: 'block', fontSize: '13px', fontWeight: 700, color: '#0f3b6e', marginBottom: '5px' }}
          >
            Email
          </label>
          <input
            id="email"
            name="email"
            type="email"
            value={form.email}
            onChange={handleChange}
            placeholder={profilActif.placeholderEmail}
            style={{
              width: '100%',
              boxSizing: 'border-box',
              padding: '10px 12px',
              borderRadius: '10px',
              border: erreurs.email ? '1.5px solid #ef4444' : '1px solid #bae6fd',
              fontSize: '14px',
              color: '#0f172a',
              background: erreurs.email ? '#fff5f5' : '#f8fafc',
            }}
          />
          {erreurs.email && (
            <p role="alert" style={{ margin: '4px 0 0', fontSize: '12px', fontWeight: 600, color: '#dc2626' }}>
              {erreurs.email}
            </p>
          )}
        </div>

        <div>
          <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: '5px' }}>
            <label htmlFor="password" style={{ fontSize: '13px', fontWeight: 700, color: '#0f3b6e' }}>
              Mot de passe
            </label>
            <Link
              to="/mot-de-passe-oublie"
              style={{ fontSize: '12px', fontWeight: 600, color: '#0072b8', textDecoration: 'none' }}
            >
              Mot de passe oublié ?
            </Link>
          </div>

          <div style={{ position: 'relative' }}>
            <input
              id="password"
              name="password"
              type={voirMotDePasse ? 'text' : 'password'}
              value={form.password}
              onChange={handleChange}
              placeholder="••••••••••••"
              style={{
                width: '100%',
                boxSizing: 'border-box',
                padding: '10px 38px 10px 12px',
                borderRadius: '10px',
                border: erreurs.password ? '1.5px solid #ef4444' : '1px solid #bae6fd',
                fontSize: '14px',
                color: '#0f172a',
                background: erreurs.password ? '#fff5f5' : '#f8fafc',
              }}
            />
            <button
              type="button"
              onClick={() => setVoirMotDePasse((v) => !v)}
              aria-label="Afficher ou masquer le mot de passe"
              style={{
                position: 'absolute',
                right: '10px',
                top: '50%',
                transform: 'translateY(-50%)',
                border: 'none',
                background: 'transparent',
                color: '#0072b8',
                cursor: 'pointer',
                display: 'flex',
              }}
            >
              {voirMotDePasse ? <EyeOff size={16} /> : <Eye size={16} />}
            </button>
          </div>
          {erreurs.password && (
            <p role="alert" style={{ margin: '4px 0 0', fontSize: '12px', fontWeight: 600, color: '#dc2626' }}>
              {erreurs.password}
            </p>
          )}
        </div>

        <button
          type="submit"
          disabled={envoi}
          style={{
            marginTop: '4px',
            width: '100%',
            padding: '12px 16px',
            borderRadius: '12px',
            border: 'none',
            background: 'linear-gradient(135deg, #0072b8 0%, #0ea5e9 100%)',
            color: '#ffffff',
            fontSize: '14px',
            fontWeight: 700,
            cursor: 'pointer',
            display: 'inline-flex',
            alignItems: 'center',
            justifyContent: 'center',
            gap: '8px',
            boxShadow: '0 8px 20px rgba(0, 114, 184, 0.28)',
            opacity: envoi ? 0.7 : 1,
          }}
        >
          <LogIn size={16} />
          <span>{envoi ? 'Connexion en cours...' : 'Se connecter'}</span>
        </button>
      </form>

      <p style={{ textAlign: 'center', fontSize: '13px', color: '#64748b', marginTop: '18px', marginBottom: 0 }}>
        Pas encore de compte ?{' '}
        <Link to="/inscription" style={{ fontWeight: 700, color: '#0072b8', textDecoration: 'none' }}>
          Créer un compte
        </Link>
      </p>
    </AuthShell>
  );
}