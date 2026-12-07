import { useEffect, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import {
  ArrowRight, BookOpen, ClipboardList, GraduationCap, IdCard, KeyRound, Mail,
  Pencil, ShieldCheck, User, UserCog,
} from 'lucide-react';
import { useAuth } from '../context/AuthContext.jsx';
import { usePreferences } from '../context/PreferencesContext.jsx';
import { nomAffiche } from '../config/constants.js';
import { valider } from '../services/validation.js';
import useErreurs from '../hooks/useErreurs.js';
import Avatar from '../components/Avatar.jsx';
import Champ from '../components/Champ.jsx';
import Message from '../components/Message.jsx';
import { ListeNotifications, useNotifications } from '../components/Notifications.jsx';

const RACCOURCIS_ADMIN = [
  ['profil.raccourciEtudiants', '/etudiants', GraduationCap, '#7c3aed', '#ede9fe'],
  ['profil.raccourciEnseignants', '/enseignants', UserCog, '#0284c7', '#e0f2fe'],
  ['profil.raccourciMatieres', '/matieres', BookOpen, '#2563eb', '#dbeafe'],
  ['profil.raccourciNotes', '/notes', ClipboardList, '#ea580c', '#ffedd5'],
];

function Ligne({ icone: Icone, label, couleur = '#2563eb', children }) {
  return (
    <div>
      <dt>
        <Icone size={17} color={couleur} strokeWidth={2.2} />
        {label}
      </dt>
      <dd>{children}</dd>
    </div>
  );
}

function BadgeIcone({ icone: Icone, couleur, fond, taille = 22, boite = 44 }) {
  return (
    <span
      className="stat-icone"
      style={{
        width: `${boite}px`,
        height: `${boite}px`,
        borderRadius: '12px',
        backgroundColor: fond,
        color: couleur,
        display: 'inline-flex',
        alignItems: 'center',
        justifyContent: 'center',
        flexShrink: 0,
      }}
    >
      <Icone size={taille} color={couleur} strokeWidth={2.2} />
    </span>
  );
}

function FormulaireProfil({ user, onSucces }) {
  const { mettreAJour } = useAuth();
  const { t } = usePreferences();
  const navigate = useNavigate();
  const [form, setForm] = useState({
    nom: user.nom, prenom: user.prenom, email: user.email, cin: user.cin,
    password: '', ancien_password: '',
  });
  const [edition, setEdition] = useState(false);
  const [envoi, setEnvoi] = useState(false);
  const [succes, setSucces] = useState('');
  const f = useErreurs(['nom', 'prenom', 'email', 'cin', 'password', 'ancien_password']);

  useEffect(() => {
    setForm({
      nom: user.nom, prenom: user.prenom, email: user.email, cin: user.cin,
      password: '', ancien_password: '',
    });
  }, [user]);

  function annuler() {
    setEdition(false);
    setForm({
      nom: user.nom, prenom: user.prenom, email: user.email, cin: user.cin,
      password: '', ancien_password: '',
    });
    f.reset(); setSucces('');
  }

  function changer(champ, valeur) {
    setForm({ ...form, [champ]: valeur });
    f.effacer(champ);
  }

  async function enregistrer(e) {
    e.preventDefault();
    f.reset(); setSucces('');
    const regles = { nom: 'nom', prenom: 'prenom', email: 'email', cin: 'cin' };
    if (form.password) { regles.password = 'password'; regles.ancien_password = 'loginPassword'; }
    const err = valider(form, regles);
    if (Object.keys(err).length) { f.setErreurs(err); return; }
    setEnvoi(true);
    try {
      const r = await mettreAJour(form);
      onSucces(r.message);
      if (r.reconnecter) {
        navigate('/login', { replace: true, state: { message: r.message } });
        return;
      }
      setSucces(r.message);
      setEdition(false);
      setForm((prev) => ({ ...prev, password: '', ancien_password: '' }));
    } catch (err2) { f.depuisServeur(err2); }
    finally { setEnvoi(false); }
  }

  return (
    <div className="carte">
      <div className="carte-entete">
        <h2>{t('profil.infosPerso')}</h2>
        {!edition && (
          <button type="button" className="btn-icone" title={t('profil.modifier')} aria-label={t('profil.modifier')} onClick={() => setEdition(true)}>
            <Pencil size={17} color="#0284c7" />
          </button>
        )}
      </div>
      <Message erreur={f.general} succes={succes} />
      {edition ? (
        <form onSubmit={enregistrer} className="form" noValidate>
          <div className="deux">
            <Champ label={t('profil.nom')} value={form.nom} erreur={f.erreurs.nom} onChange={(e) => changer('nom', e.target.value)} />
            <Champ label={t('profil.prenom')} value={form.prenom} erreur={f.erreurs.prenom} onChange={(e) => changer('prenom', e.target.value)} />
          </div>
          <Champ label={t('profil.email')} icone={Mail} value={form.email} erreur={f.erreurs.email} onChange={(e) => changer('email', e.target.value)} />
          <Champ label={t('profil.cinLabel')} icone={IdCard} value={form.cin} maxLength={8} inputMode="numeric"
                 erreur={f.erreurs.cin} onChange={(e) => changer('cin', e.target.value)} />
          <Champ label={t('profil.nouveauMdp')} icone={KeyRound} type="password" autoComplete="new-password"
                 placeholder={t('profil.conserverMdp')} value={form.password} erreur={f.erreurs.password}
                 onChange={(e) => changer('password', e.target.value)} />
          {form.password && (
            <Champ label={t('profil.ancienMdp')} icone={KeyRound} type="password" autoComplete="current-password"
                   value={form.ancien_password} erreur={f.erreurs.ancien_password}
                   onChange={(e) => changer('ancien_password', e.target.value)} />
          )}
          <div className="form-actions">
            <button type="submit" disabled={envoi}><ShieldCheck size={17} />{envoi ? t('profil.enregistrement') : t('profil.enregistrer')}</button>
            <button type="button" className="btn-secondary" onClick={annuler}>{t('profil.annuler')}</button>
          </div>
        </form>
      ) : (
        <dl className="profil-lignes">
          <Ligne icone={User} label={t('profil.nom')} couleur="#7c3aed">{user.nom}</Ligne>
          <Ligne icone={User} label={t('profil.prenom')} couleur="#0284c7">{nomAffiche(user) === 'Admin' ? 'Admin' : user.prenom}</Ligne>
          <Ligne icone={Mail} label={t('profil.email')} couleur="#2563eb">{user.email}</Ligne>
          <Ligne icone={IdCard} label={t('profil.cin')} couleur="#ea580c">{user.cin}</Ligne>
          <Ligne icone={ShieldCheck} label={t('profil.profil')} couleur="#0d9488">{t(`role.${user.role}`)}</Ligne>
        </dl>
      )}
    </div>
  );
}

export default function Profil() {
  const { user } = useAuth();
  const { t } = usePreferences();
  const { notifications } = useNotifications();
  const [succes, setSucces] = useState('');
  const nomUtilisateur = nomAffiche(user);

  return (
    <section className="fond-campus">
      <div className="profil-bandeau">
        <Avatar user={user} grand />
        <div className="profil-bandeau-texte">
          <h1>{nomUtilisateur}</h1>
          <div className="profil-puces">
            <span className="puce"><ShieldCheck size={15} color="#0d9488" />{t(`role.${user.role}`)}</span>
            <span className="puce"><Mail size={15} color="#2563eb" />{user.email}</span>
            <span className="puce"><IdCard size={15} color="#ea580c" />CIN {user.cin}</span>
          </div>
        </div>
      </div>

      <Message succes={succes} />

      <div className="deux-colonnes">
        <FormulaireProfil user={user} onSucces={setSucces} />

        {user.role === 'etudiant' && (
          <div className="carte">
            <h2>{t('profil.monParcours')}</h2>
            <div className="profil-focus">
              <BadgeIcone icone={GraduationCap} couleur="#7c3aed" fond="#ede9fe" />
              <div><small>{t('profil.classe')}</small><strong>{user.classe}</strong></div>
            </div>
            <Link to="/espace/resultats" className="lien-ligne">
              <span>{t('profil.voirNotes')}</span>
              <ArrowRight size={16} color="#0284c7" className="fin" />
            </Link>
          </div>
        )}

        {user.role === 'enseignant' && (
          <div className="carte">
            <h2>{t('profil.maMatiere')}</h2>
            {user.matiere ? (
              <>
                <div className="profil-focus">
                  <BadgeIcone icone={BookOpen} couleur="#2563eb" fond="#dbeafe" />
                  <div>
                    <small>{user.matiere.niveau} · {t('profil.semestre')} {user.matiere.semestre} · {t('profil.coef')} {user.matiere.coefficient}</small>
                    <strong>{user.matiere.intitule}</strong>
                  </div>
                </div>
                <Link to="/notes" className="lien-ligne lien-action-lg">
                  <BadgeIcone icone={ClipboardList} couleur="#ea580c" fond="#ffedd5" taille={16} boite={28} />
                  <span>{t('profil.saisirNotes')}</span>
                  <ArrowRight size={18} color="#ea580c" className="fin" />
                </Link>
                <Link to="/etudiants" className="lien-ligne lien-action-lg">
                  <BadgeIcone icone={GraduationCap} couleur="#7c3aed" fond="#ede9fe" taille={16} boite={28} />
                  <span>{t('profil.voirEtudiants')}</span>
                  <ArrowRight size={18} color="#7c3aed" className="fin" />
                </Link>
              </>
            ) : <p className="vide">{t('menu.aucuneMatiere')}</p>}
          </div>
        )}

        {user.role === 'admin' && (
          <div className="carte">
            <h2>{t('profil.accesRapides')}</h2>
            {RACCOURCIS_ADMIN.map(([cleLabel, chemin, Icone, couleur, fond]) => (
              <Link key={chemin} to={chemin} className="lien-ligne">
                <BadgeIcone icone={Icone} couleur={couleur} fond={fond} taille={16} boite={28} />
                <span>{t(cleLabel)}</span>
                <ArrowRight size={16} color={couleur} className="fin" />
              </Link>
            ))}
          </div>
        )}
      </div>

      <div className="carte">
        <h2>{t('admin.activiteRecente')}</h2>
        <ListeNotifications notifications={notifications.slice(0, 5)} />
      </div>
    </section>
  );
}
