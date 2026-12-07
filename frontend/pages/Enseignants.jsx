import { useEffect, useState } from 'react';
import { enseignantsApi, matieresApi } from '../services/api.js';
import { usePreferences } from '../context/PreferencesContext.jsx';
import { valider } from '../services/validation.js';
import useErreurs from '../hooks/useErreurs.js';
import Message from '../components/Message.jsx';
import EnseignantForm from '../components/EnseignantForm.jsx';
import EnseignantsTable from '../components/EnseignantsTable.jsx';

const VIDE = { nom: '', prenom: '', email: '', cin: '', password: '', id_matiere: '' };

export default function Enseignants() {
  const { t } = usePreferences();
  const [enseignants, setEnseignants] = useState([]);
  const [matieres, setMatieres] = useState([]);
  const [form, setForm] = useState(VIDE);
  const [editionId, setEditionId] = useState(null);
  const [erreur, setErreur] = useState('');
  const [succes, setSucces] = useState('');
  const f = useErreurs(['nom', 'prenom', 'email', 'cin', 'password', 'id_matiere']);

  async function charger() {
    try { setEnseignants(await enseignantsApi.liste()); setErreur(''); }
    catch (e) { setErreur(e.message); }
  }
  useEffect(() => { charger(); matieresApi.liste().then(setMatieres).catch(() => {}); }, []);

  function annuler() { setEditionId(null); setForm(VIDE); f.reset(); }

  function editer(p) {
    setErreur(''); setSucces(''); f.reset();
    setEditionId(p.id);
    setForm({ nom: p.nom, prenom: p.prenom, email: p.email, cin: p.cin,
              password: '', id_matiere: p.matiere ? String(p.matiere.id) : '' });
  }

  async function enregistrer(e) {
    e.preventDefault();
    setSucces(''); f.reset();
    const regles = { nom: 'nom', prenom: 'prenom', email: 'email', cin: 'cin', id_matiere: 'id_matiere' };
    if (!editionId || form.password) regles.password = 'password';
    const err = valider(form, regles);
    if (Object.keys(err).length) { f.setErreurs(err); return; }
    const donnees = { ...form, id_matiere: Number(form.id_matiere) };
    if (!donnees.password) delete donnees.password;
    try {
      if (editionId) {
        await enseignantsApi.modifier(editionId, donnees);
        setSucces('Enseignant modifié.');
      } else {
        await enseignantsApi.creer(donnees);
        setSucces('Enseignant ajouté.');
      }
      annuler();
      charger();
    } catch (err2) { f.depuisServeur(err2); }
  }

  async function validerCompte(p) {
    if (!window.confirm(`Valider le compte de ${p.prenom} ${p.nom} ?`)) return;
    try { await enseignantsApi.valider(p.id); setSucces('Compte enseignant validé.'); charger(); }
    catch (err) { setErreur(err.message); }
  }

  async function supprimer(p) {
    if (!window.confirm(`Supprimer le compte de ${p.prenom} ${p.nom} ?`)) return;
    try { await enseignantsApi.supprimer(p.id); setSucces('Enseignant supprimé.'); charger(); }
    catch (err) { setErreur(err.message); }
  }

  return (
    <section
      className="page-enseignants"
      style={{
        backgroundColor: 'var(--bg)',
        color: 'var(--text)',
        minHeight: '100%',
      }}
    >
      <div
        style={{
          display: 'flex',
          alignItems: 'center',
          justifyContent: 'space-between',
          gap: '12px',
          marginBottom: '1rem',
        }}
      >
        <h1 style={{ margin: 0, color: 'var(--text)' }}>{t('page.enseignants')}</h1>
        <span
          className="badge"
          style={{
            backgroundColor: 'var(--teal-soft)',
            color: 'var(--teal)',
            border: '1px solid var(--border)',
          }}
        >
          {enseignants.length} enseignant{enseignants.length > 1 ? 's' : ''}
        </span>
      </div>

      <Message erreur={erreur || f.general} succes={succes} />
      <EnseignantForm
        form={form}
        erreurs={f.erreurs}
        matieres={matieres}
        edition={Boolean(editionId)}
        onAnnuler={annuler}
        onChange={(c, v) => { setForm({ ...form, [c]: v }); f.effacer(c); }}
        onSubmit={enregistrer}
      />
      <EnseignantsTable
        enseignants={enseignants}
        onModifier={editer}
        onValider={validerCompte}
        onSupprimer={supprimer}
      />
    </section>
  );
}