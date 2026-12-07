import { useEffect, useMemo, useState } from 'react';
import { Link, Navigate, useNavigate } from 'react-router-dom';
import { CircleAlert, Eye, EyeOff, IdCard, Mail, User, UserPlus } from 'lucide-react';
import { useAuth } from '../context/AuthContext.jsx';
import { authApi } from '../services/api.js';
import { ACCUEIL, CLASSES, PROFILS_INSCRIPTION } from '../config/constants.js';
import { valider } from '../services/validation.js';
import useErreurs from '../hooks/useErreurs.js';
import Message from '../components/Message.jsx';
import AuthShell from '../components/AuthShell.jsx';
import SelecteurProfil from '../components/SelecteurProfil.jsx';

const VIDE = { nom: '', prenom: '', email: '', cin: '', password: '', classe: '1SI', id_matiere: '' };

function ChampInscription({ id, label, icone: Icone, erreur, aide, descSupplement, as = 'input', action, children, ...props }) {
  const invalide = Boolean(erreur);
  const decrits = [
    erreur ? `${id}-erreur` : '',
    aide ? `${id}-aide` : '',
    descSupplement || '',
  ].filter(Boolean).join(' ') || undefined;

  return (
    <div className={`champ-premium${invalide ? ' est-invalide' : ''}`}>
      <label className="champ-label" htmlFor={id}>{label}</label>
      {invalide && (
        <span id={`${id}-erreur`} className="champ-erreur" role="alert">
          <CircleAlert size={14} aria-hidden="true" />{erreur}
        </span>
      )}
      <div className={`champ-boite-premium${Icone ? ' avec-icone' : ''}${action ? ' avec-action' : ''}`}>
        {Icone && <Icone size={18} className="champ-icone" aria-hidden="true" />}
        {as === 'select' ? (
          <select id={id} {...props} aria-invalid={invalide} aria-describedby={decrits}>{children}</select>
        ) : (
          <input id={id} {...props} aria-invalid={invalide} aria-describedby={decrits} />
        )}
        {action}
      </div>
      {aide && <span id={`${id}-aide`} className="champ-aide">{aide}</span>}
    </div>
  );
}

export default function Register() {
  const { user, inscription } = useAuth();
  const navigate = useNavigate();
  const [role, setRole] = useState('etudiant');
  const [form, setForm] = useState(VIDE);
  const [matieres, setMatieres] = useState([]);
  const [envoi, setEnvoi] = useState(false);
  const [voirMotDePasse, setVoirMotDePasse] = useState(false);
  const [touches, setTouches] = useState({});
  const [soumis, setSoumis] = useState(false);
  const [statut, setStatut] = useState('');
  const { erreurs, general, setErreurs, setGeneral, effacer, reset, depuisServeur } =
    useErreurs(['nom', 'prenom', 'email', 'cin', 'password', 'classe', 'id_matiere']);

  useEffect(() => { authApi.matieres().then(setMatieres).catch(() => {}); }, []);

  const regles = useMemo(() => {
    const r = { nom: 'nom', prenom: 'prenom', email: 'email', cin: 'cin', password: 'password' };
    if (role === 'etudiant') r.classe = 'classe'; else r.id_matiere = 'id_matiere';
    return r;
  }, [role]);

  const erreursLive = useMemo(() => valider(form, regles), [form, regles]);
  const erreursAffichees = useMemo(() => {
    const visibles = {};
    Object.entries(erreursLive).forEach(([champ, message]) => {
      if (soumis || touches[champ]) visibles[champ] = message;
    });
    return { ...erreurs, ...visibles };
  }, [erreurs, erreursLive, soumis, touches]);

  const forceMotDePasse = useMemo(() => {
    const v = form.password;
    if (!v) return { label: '8 caractères minimum', classe: '', bars: 0 };
    const long = v.length >= 8;
    let score = long ? 1 : 0;
    if (long && /[A-Z]/.test(v)) score += 1;
    if (long && /\d/.test(v)) score += 1;
    if (long && /[^A-Za-z0-9]/.test(v)) score += 1;
    const niveaux = [
      { label: 'Très faible', classe: 'tres-faible', bars: 1 },
      { label: 'Faible', classe: 'faible', bars: 2 },
      { label: 'Bonne', classe: 'bonne', bars: 3 },
      { label: 'Excellente', classe: 'excellente', bars: 4 },
    ];
    return niveaux[Math.min(3, Math.max(0, score - 1))];
  }, [form.password]);

  if (user) return <Navigate to={ACCUEIL[user.role]} replace />;

  const verrouille = ['nom', 'prenom', 'email', 'cin', 'password'].some((c) => form[c].trim() !== '');

  const changer = (nom, brut) => {
    const valeur = nom === 'cin' ? brut.replace(/\D/g, '').slice(0, 8) : brut;
    setForm((f) => ({ ...f, [nom]: valeur }));
    effacer(nom);
    setTouches((t) => ({ ...t, [nom]: true }));
  };

  async function envoyer(e) {
    e.preventDefault();
    setStatut('Vérification du formulaire…');
    reset();
    setSoumis(true);
    const err = valider(form, regles);
    if (Object.keys(err).length) { setErreurs(err); setStatut('Vérifiez les champs indiqués.'); return; }

    setEnvoi(true);
    setStatut('Envoi en cours…');
    try {
      const donnees = { role, nom: form.nom, prenom: form.prenom, email: form.email, cin: form.cin, password: form.password };
      if (role === 'etudiant') donnees.classe = form.classe; else donnees.id_matiere = Number(form.id_matiere);
      const r = await inscription(donnees);
      if (r.message) {
        setStatut(r.message);
        setForm(VIDE);
        setTimeout(() => navigate('/login', { replace: true }), 2500);
        return;
      }
      setStatut('Compte créé, redirection…');
      navigate(ACCUEIL[r.role], { replace: true });
    } catch (e2) {
      if (!e2?.champ && !e2?.message) setGeneral("Une erreur est survenue. Réessayez.");
      depuisServeur(e2);
    } finally {
      setEnvoi(false);
    }
  }

  return (
    <AuthShell titre="Créer un compte" sousTitre="Inscrivez-vous comme étudiant ou enseignant"
               pied={<>Déjà inscrit ? <Link to="/login">Se connecter</Link></>}>
      <SelecteurProfil profils={PROFILS_INSCRIPTION} valeur={role} onChoisir={setRole} verrouille={verrouille} />
      <Message erreur={general} />
      <p className="auth-statut" role="status" aria-live="polite">{statut}</p>
      <form onSubmit={envoyer} className="auth-form" noValidate>
        <div className="deux">
          <ChampInscription
            id="inscription-nom" label="Nom" icone={User} placeholder="Ex: Ben Ali"
            autoComplete="family-name" value={form.nom} erreur={erreursAffichees.nom}
            onChange={(e) => changer('nom', e.target.value)}
          />
          <ChampInscription
            id="inscription-prenom" label="Prénom" icone={User} placeholder="Ex: Ahmed"
            autoComplete="given-name" value={form.prenom} erreur={erreursAffichees.prenom}
            onChange={(e) => changer('prenom', e.target.value)}
          />
        </div>
        <ChampInscription
          id="inscription-email" label="Email" icone={Mail} placeholder="nom.prenom@fst.utm.tn"
          type="email" autoComplete="email" value={form.email} erreur={erreursAffichees.email}
          onChange={(e) => changer('email', e.target.value)}
        />
        <ChampInscription
          id="inscription-cin" label="N° CIN (8 chiffres)" icone={IdCard} placeholder="12345678"
          inputMode="numeric" maxLength={8} autoComplete="off" value={form.cin} erreur={erreursAffichees.cin}
          onChange={(e) => changer('cin', e.target.value)}
        />
        {role === 'etudiant' ? (
          <ChampInscription
            id="inscription-classe" label="Classe" as="select" value={form.classe}
            erreur={erreursAffichees.classe} onChange={(e) => changer('classe', e.target.value)}
          >
            {CLASSES.map((c) => <option key={c} value={c}>{c}</option>)}
          </ChampInscription>
        ) : (
          <ChampInscription
            id="inscription-matiere" label="Matière enseignée" as="select" value={form.id_matiere}
            erreur={erreursAffichees.id_matiere} onChange={(e) => changer('id_matiere', e.target.value)}
          >
            <option value="">— Choisir votre matière —</option>
            {CLASSES.map((c) => (
              <optgroup key={c} label={c}>
                {matieres.filter((m) => m.niveau === c).map((m) => (
                  <option key={m.id} value={m.id}>{m.intitule} (S{m.semestre})</option>
                ))}
              </optgroup>
            ))}
          </ChampInscription>
        )}
        <ChampInscription
          id="inscription-password" label="Mot de passe" placeholder="••••••••"
          type={voirMotDePasse ? 'text' : 'password'} autoComplete="new-password"
          value={form.password} erreur={erreursAffichees.password}
          descSupplement="inscription-password-force"
          onChange={(e) => changer('password', e.target.value)}
          action={
            <button type="button" className="champ-action" aria-label={voirMotDePasse ? 'Masquer le mot de passe' : 'Afficher le mot de passe'}
                    aria-pressed={voirMotDePasse} onClick={() => setVoirMotDePasse((v) => !v)}>
              {voirMotDePasse ? <EyeOff size={18} aria-hidden="true" /> : <Eye size={18} aria-hidden="true" />}
            </button>
          }
        />
        <div id="inscription-password-force" className={`force-mdp ${forceMotDePasse.classe}`} aria-live="polite">
          <div className="force-barres" aria-hidden="true">
            {[1, 2, 3, 4].map((i) => <span key={i} className={i <= forceMotDePasse.bars ? 'remplie' : ''} />)}
          </div>
          <span>{forceMotDePasse.label}</span>
        </div>
        <button type="submit" className="bouton-principal" disabled={envoi}>
          <UserPlus size={18} aria-hidden="true" />{envoi ? 'Création…' : 'Créer mon compte'}
        </button>
      </form>
    </AuthShell>
  );
}
