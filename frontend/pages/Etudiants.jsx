import { useCallback, useEffect, useState } from 'react';
import { Search } from 'lucide-react';
import { etudiantsApi } from '../services/api.js';
import { useAuth } from '../context/AuthContext.jsx';
import { usePreferences } from '../context/PreferencesContext.jsx';
import { CLASSES } from '../config/constants.js';
import { valider } from '../services/validation.js';
import useErreurs from '../hooks/useErreurs.js';
import Message from '../components/Message.jsx';
import EtudiantForm from '../components/EtudiantForm.jsx';
import EtudiantsTable from '../components/EtudiantsTable.jsx';
import MoyenneCard from '../components/MoyenneCard.jsx';
import Modal from '../components/Modal.jsx';

const VIDE = { nom: '', prenom: '', classe: '1SI', email: '', cin: '', password: '' };

export default function Etudiants() {
  const { user } = useAuth();
  const { t } = usePreferences();
  const admin = user.role === 'admin';          // l'administrateur gère, l'enseignant consulte sa matière
  const matiere = admin ? null : user.matiere;
  const [etudiants, setEtudiants] = useState([]);
  const [q, setQ] = useState('');
  const [classe, setClasse] = useState('');
  const [form, setForm] = useState(VIDE);
  const [editId, setEditId] = useState(null);
  const [selection, setSelection] = useState(null);
  const [erreur, setErreur] = useState('');
  const [succes, setSucces] = useState('');
  const f = useErreurs(['nom', 'prenom', 'classe', 'email', 'cin', 'password']);

  async function charger() {
    try { setEtudiants(await etudiantsApi.liste({ q, classe })); setErreur(''); }
    catch (e) { setErreur(e.message); }
  }
  // Recherche en direct (petit délai pour ne pas appeler l'API à chaque lettre)
  useEffect(() => {
    const t = setTimeout(charger, 300);
    return () => clearTimeout(t);
  }, [q, classe]);

  const fermerSelection = useCallback(() => setSelection(null), []);

  function annuler() { setEditId(null); setForm(VIDE); f.reset(); }

  async function enregistrer(e) {
    e.preventDefault();
    setSucces(''); f.reset();
    const err = valider(form, {
      nom: 'nom', prenom: 'prenom', email: 'email', cin: 'cin', classe: 'classe',
      password: editId ? 'passwordFacultatif' : 'password',
    });
    if (Object.keys(err).length) { f.setErreurs(err); return; }
    const donnees = { ...form };
    if (editId && donnees.password === '') delete donnees.password;   // mot de passe inchangé
    try {
      if (editId) await etudiantsApi.modifier(editId, donnees);
      else await etudiantsApi.creer(donnees);
      setSucces(editId ? 'Étudiant modifié.' : 'Étudiant ajouté.');
      annuler();
      charger();
    } catch (err2) { f.depuisServeur(err2); }
  }

  function changer(champ, valeur) { setForm({ ...form, [champ]: valeur }); f.effacer(champ); }

  function modifier(et) {
    setEditId(et.id);
    setForm({ nom: et.nom, prenom: et.prenom, classe: et.classe, email: et.email, cin: et.cin || '', password: '' });
    f.reset(); setErreur(''); setSucces('');
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  async function supprimer(et) {
    if (!window.confirm(`Supprimer ${et.prenom} ${et.nom} et toutes ses notes ?`)) return;
    try {
      await etudiantsApi.supprimer(et.id);
      if (selection && selection.id === et.id) setSelection(null);
      setSucces('Étudiant supprimé.');
      charger();
    } catch (err) { setErreur(err.message); }
  }

  return (
    <section className="fond-campus">
      <h1>{t('page.etudiants')}</h1>
      {!admin && matiere && <p className="sous-titre">Étudiants du niveau {matiere.niveau} · moyennes en {matiere.intitule}</p>}
      <Message erreur={erreur || f.general} succes={succes} />

      {admin && (
        <EtudiantForm form={form} erreurs={f.erreurs} enEdition={editId !== null}
                      onChange={changer} onSubmit={enregistrer} onCancel={annuler} />
      )}

      <div className="recherche">
        <span className="recherche-champ">
          <Search size={17} />
          <input type="search" placeholder="Rechercher par ID, nom, prénom, email ou classe…"
                 value={q} onChange={(e) => setQ(e.target.value)} />
        </span>
        {admin && (
          <select value={classe} onChange={(e) => setClasse(e.target.value)} aria-label="Filtrer par classe">
            <option value="">Toutes les classes</option>
            {CLASSES.map((c) => <option key={c}>{c}</option>)}
          </select>
        )}
      </div>
      <p className="compteur">{etudiants.length} étudiant(s)</p>

      <EtudiantsTable etudiants={etudiants} admin={admin} matiere={matiere}
                      onMoyenne={setSelection} onModifier={modifier} onSupprimer={supprimer} />

      {selection && (
        <Modal onFermer={fermerSelection}>
          <MoyenneCard etudiant={selection} onFermer={fermerSelection} />
        </Modal>
      )}
    </section>
  );
}