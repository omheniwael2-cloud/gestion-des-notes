import { useState } from 'react';
import { Link, Navigate } from 'react-router-dom';
import { ArrowLeft, IdCard, KeyRound, Mail, ShieldCheck } from 'lucide-react';
import { useAuth } from '../context/AuthContext.jsx';
import { authApi } from '../services/api.js';
import { ACCUEIL, PROFILS } from '../config/constants.js';
import { valider } from '../services/validation.js';
import useErreurs from '../hooks/useErreurs.js';
import Message from '../components/Message.jsx';
import Champ from '../components/Champ.jsx';
import AuthShell from '../components/AuthShell.jsx';
import SelecteurProfil from '../components/SelecteurProfil.jsx';

export default function MotDePasseOublie() {
  const { user } = useAuth();
  const [role, setRole] = useState('etudiant');
  const [etape, setEtape] = useState('demande');
  const [form, setForm] = useState({ email: '', cin: '', code: '', password: '' });
  const [codeDev, setCodeDev] = useState('');
  const [succes, setSucces] = useState('');
  const [envoi, setEnvoi] = useState(false);
  const { erreurs, general, setErreurs, effacer, reset, depuisServeur } = useErreurs(['email', 'cin', 'code', 'password']);

  if (user) return <Navigate to={ACCUEIL[user.role]} replace />;

  const verrouille = Object.values(form).some((v) => v.trim() !== '');
  const champ = (nom, valeur) => { setForm({ ...form, [nom]: valeur }); effacer(nom); };

  async function envoyer(e) {
    e.preventDefault();
    reset(); setSucces('');
    const regles = etape === 'demande' ? { email: 'email', cin: 'cin' } : { code: 'code', password: 'password' };
    const err = valider(form, regles);
    if (Object.keys(err).length) { setErreurs(err); return; }
    setEnvoi(true);
    try {
      if (etape === 'demande') {
        const r = await authApi.oubli({ role, email: form.email, cin: form.cin });
        if (r?.code_dev) setCodeDev(r.code_dev);
        setEtape('reset');
      } else {
        const r = await authApi.reinitialiser({ role, ...form });
        setSucces(r.message);
        setForm({ email: '', cin: '', code: '', password: '' });
        setCodeDev('');
        setEtape('demande');
      }
    } catch (e2) {
      depuisServeur(e2);
    } finally {
      setEnvoi(false);
    }
  }

  return (
    <AuthShell titre="Mot de passe oublié" sousTitre={etape === 'demande'
      ? 'Confirmez votre identité pour recevoir un code'
      : 'Saisissez le code reçu puis votre nouveau mot de passe'}
      pied={<Link to="/login" className="retour"><ArrowLeft size={15} />Retour à la connexion</Link>}>
      <SelecteurProfil profils={PROFILS} valeur={role} onChoisir={setRole} verrouille={verrouille} />
      <Message erreur={general} succes={succes} />
      {codeDev && <p className="auth-statut" role="status">Code de démonstration : <strong>{codeDev}</strong> (valable 10 minutes)</p>}
      <form onSubmit={envoyer} className="auth-form" noValidate>
        {etape === 'demande' ? (
          <>
            <Champ id="reset-email" htmlFor="reset-email" label="Email du compte" icone={Mail}
                   value={form.email} erreur={erreurs.email} onChange={(e) => champ('email', e.target.value)} />
            <Champ id="reset-cin" htmlFor="reset-cin" label="N° CIN (8 chiffres)" icone={IdCard}
                   value={form.cin} maxLength={8} inputMode="numeric" erreur={erreurs.cin}
                   onChange={(e) => champ('cin', e.target.value)} />
          </>
        ) : (
          <>
            <Champ id="reset-code" htmlFor="reset-code" label="Code à 6 chiffres" icone={ShieldCheck}
                   value={form.code} maxLength={6} inputMode="numeric" erreur={erreurs.code}
                   onChange={(e) => champ('code', e.target.value.replace(/\D/g, '').slice(0, 6))} />
            <Champ id="reset-password" htmlFor="reset-password" label="Nouveau mot de passe"
                   icone={KeyRound} type="password" autoComplete="new-password"
                   value={form.password} erreur={erreurs.password}
                   onChange={(e) => champ('password', e.target.value)} />
          </>
        )}
        <button type="submit" className="bouton-principal" disabled={envoi}>
          <KeyRound size={18} />{envoi ? 'Envoi…' : etape === 'demande' ? 'Obtenir le code' : 'Changer le mot de passe'}
        </button>
      </form>
    </AuthShell>
  );
}
