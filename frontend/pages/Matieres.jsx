import { useEffect, useState } from 'react';
import { matieresApi } from '../services/api.js';
import { CLASSES, SEMESTRES } from '../config/constants.js';
import { useAuth } from '../context/AuthContext.jsx';
import { usePreferences } from '../context/PreferencesContext.jsx';
import { valider } from '../services/validation.js';
import useErreurs from '../hooks/useErreurs.js';
import Message from '../components/Message.jsx';
import MatiereForm from '../components/MatiereForm.jsx';
import MatieresTable from '../components/MatieresTable.jsx';

const VIDE = { intitule: '', coefficient: '', niveau: '1SI', semestre: 1 };

export default function Matieres() {
  const { user } = useAuth();
  const { t } = usePreferences();
  const admin = user.role === 'admin';
  const [matieres, setMatieres] = useState([]);
  const [filtre, setFiltre] = useState('');
  const [form, setForm] = useState(VIDE);
  const [editionId, setEditionId] = useState(null);
  const [erreur, setErreur] = useState('');
  const [succes, setSucces] = useState('');
  const f = useErreurs(['intitule', 'coefficient', 'niveau', 'semestre']);

  async function charger() {
    try { setMatieres(await matieresApi.liste(filtre)); setErreur(''); }
    catch (e) { setErreur(e.message); }
  }
  useEffect(() => { charger(); }, [filtre]);

  function annuler() { setEditionId(null); setForm(VIDE); f.reset(); }

  function editer(m) {
    setSucces(''); f.reset();
    setEditionId(m.id);
    setForm({ intitule: m.intitule, coefficient: String(m.coefficient), niveau: m.niveau, semestre: Number(m.semestre) });
  }

  function changer(champ, valeur) {
    const suivant = { ...form, [champ]: valeur };
    if (champ === 'niveau') suivant.semestre = SEMESTRES[valeur][0];
    setForm(suivant);
    f.effacer(champ);
  }

  async function enregistrer(e) {
    e.preventDefault();
    setSucces(''); f.reset();
    const err = valider(form, { intitule: 'intitule', coefficient: 'coefficient' });
    if (Object.keys(err).length) { f.setErreurs(err); return; }
    const donnees = {
      intitule: form.intitule,
      coefficient: Number(form.coefficient),
      niveau: form.niveau,
      semestre: Number(form.semestre),
    };
    try {
      if (editionId) {
        await matieresApi.modifier(editionId, donnees);
        setSucces('Matière modifiée.');
      } else {
        await matieresApi.creer(donnees);
        setSucces('Matière ajoutée.');
      }
      annuler();
      charger();
    } catch (err2) { f.depuisServeur(err2); }
  }

  async function supprimer(m) {
    if (!window.confirm(`Supprimer la matière « ${m.intitule} » ?`)) return;
    setErreur(''); setSucces('');
    try { await matieresApi.supprimer(m.id); setSucces('Matière supprimée.'); charger(); }
    catch (err) { setErreur(err.message); }
  }

  return (
    <section className="fond-campus">
      <h1>{admin ? t('page.matieres') : t('page.maMatiere')}</h1>
      <Message erreur={erreur || f.general} succes={succes} />
      {admin && (
        <MatiereForm form={form} erreurs={f.erreurs} edition={Boolean(editionId)} onAnnuler={annuler}
                     onChange={changer} onSubmit={enregistrer} />
      )}
      {admin && (
        <label className="filtre">Filtrer par niveau :{' '}
          <select value={filtre} onChange={(e) => setFiltre(e.target.value)}>
            <option value="">Tous</option>
            {CLASSES.map((c) => <option key={c}>{c}</option>)}
          </select>
        </label>
      )}
      <MatieresTable matieres={matieres} onModifier={admin ? editer : undefined} onSupprimer={admin ? supprimer : undefined} />
    </section>
  );
}