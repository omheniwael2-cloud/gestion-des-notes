import { useCallback, useEffect, useMemo, useState } from 'react';
import {
  AlertCircle, Calendar, CheckCircle2, Clock, Download, FileUp,
  Pencil, PlusCircle, Trash2, Upload, XCircle,
} from 'lucide-react';
import { useAuth } from '../context/AuthContext.jsx';
import {
  absencesApi, enseignantsApi, etudiantsApi, matieresApi, telechargerBase64,
} from '../services/api.js';
import { CLASSES, formatClasse } from '../config/constants.js';
import Message from '../components/Message.jsx';
import Modal from '../components/Modal.jsx';

const STATUTS = {
  non_justifiee: ['Non justifiée', 'ko'],
  en_attente: ['En attente', ''],
  validee: ['Validée', 'ok'],
  refusee: ['Refusée', 'ko'],
};

const TYPES_SEANCE = ['Cours', 'TD', 'TP', 'Examen'];

function aujourdHui() {
  return new Date().toISOString().slice(0, 10);
}

export default function Absences() {
  const { user } = useAuth();
  const role = user.role;
  const admin = role === 'admin';
  const enseignant = role === 'enseignant';
  const etudiant = role === 'etudiant';

  const matieresEnseignant = useMemo(() => {
    if (!enseignant) return [];
    if (Array.isArray(user.matieres) && user.matieres.length) return user.matieres;
    return user.matiere ? [user.matiere] : [];
  }, [enseignant, user]);

  const [absences, setAbsences] = useState([]);
  const [stats, setStats] = useState(null);
  const [etudiants, setEtudiants] = useState([]);
  const [matieres, setMatieres] = useState([]);
  const [enseignants, setEnseignants] = useState([]);
  const [chargement, setChargement] = useState(true);
  const [erreur, setErreur] = useState('');
  const [succes, setSucces] = useState('');

  // Filtres dynamiques (admin / enseignant)
  const [filtres, setFiltres] = useState({
    classe: '', id_matiere: '', id_etudiant: '', id_enseignant: '',
    statut: '', date_debut: '', date_fin: '',
  });

  // Formulaire ajout / modification (admin & enseignant)
  const [editId, setEditId] = useState(null);
  const [form, setForm] = useState({
    id_etudiant: '',
    id_matiere: enseignant && matieresEnseignant[0] ? String(matieresEnseignant[0].id) : '',
    date_seance: aujourdHui(),
    seance: '08:30 - 10:00',
    duree_heures: '1.5',
    type_seance: 'Cours',
    motif: '',
  });

  // Modal justification étudiant
  const [justifCible, setJustifCible] = useState(null);
  const [justifTexte, setJustifTexte] = useState('');
  const [justifFichier, setJustifFichier] = useState(null);
  const [envoiJustif, setEnvoiJustif] = useState(false);

  // Modal décision admin
  const [decisionCible, setDecisionCible] = useState(null);
  const [decisionNote, setDecisionNote] = useState('');

  const chargerReferentiels = useCallback(async () => {
    try {
      if (admin) {
        const [etus, mats, ens] = await Promise.all([
          etudiantsApi.liste(), matieresApi.liste(), enseignantsApi.liste(),
        ]);
        setEtudiants(etus || []);
        setMatieres(mats || []);
        setEnseignants(ens || []);
      } else if (enseignant) {
        const etus = await etudiantsApi.liste();
        setEtudiants(etus || []);
        setMatieres(matieresEnseignant);
      }
    } catch (e) {
      setErreur(e.message);
    }
  }, [admin, enseignant, matieresEnseignant]);

  const chargerAbsences = useCallback(async () => {
    setChargement(true);
    try {
      const cleanFiltres = {};
      for (const [k, v] of Object.entries(filtres)) {
        if (v !== '') cleanFiltres[k] = v;
      }
      const [liste, st] = await Promise.all([
        absencesApi.liste(cleanFiltres),
        absencesApi.statistiques(),
      ]);
      setAbsences(Array.isArray(liste) ? liste : []);
      setStats(st || null);
    } catch (e) {
      setErreur(e.message);
    } finally {
      setChargement(false);
    }
  }, [filtres]);

  useEffect(() => { chargerReferentiels(); }, [chargerReferentiels]);
  useEffect(() => { chargerAbsences(); }, [chargerAbsences]);

  const matiereSelectionnee = useMemo(
    () => matieres.find((m) => String(m.id) === String(form.id_matiere)),
    [matieres, form.id_matiere],
  );

  const etudiantsEligibles = useMemo(() => {
    if (!matiereSelectionnee) return etudiants;
    return etudiants.filter((e) => e.classe === matiereSelectionnee.niveau);
  }, [etudiants, matiereSelectionnee]);

  function resetForm() {
    setEditId(null);
    setForm({
      id_etudiant: '',
      id_matiere: enseignant && matieresEnseignant[0] ? String(matieresEnseignant[0].id) : '',
      date_seance: aujourdHui(),
      seance: '08:30 - 10:00',
      duree_heures: '1.5',
      type_seance: 'Cours',
      motif: '',
    });
  }

  async function enregistrerAbsence(e) {
    e.preventDefault();
    setErreur(''); setSucces('');
    if (!form.id_etudiant || !form.id_matiere || !form.date_seance) {
      setErreur('Veuillez renseigner l’étudiant, la matière et la date.');
      return;
    }
    try {
      if (editId) {
        await absencesApi.modifier(editId, form);
        setSucces('Absence mise à jour.');
      } else {
        await absencesApi.creer(form);
        setSucces('Absence enregistrée.');
      }
      resetForm();
      chargerAbsences();
    } catch (err) {
      setErreur(err.message);
    }
  }

  function editerAbsence(a) {
    setEditId(a.id);
    setForm({
      id_etudiant: String(a.id_etudiant),
      id_matiere: String(a.id_matiere),
      date_seance: a.date_seance,
      seance: a.seance || 'Séance 1',
      duree_heures: String(a.duree_heures),
      type_seance: a.type_seance || 'Cours',
      motif: a.motif || '',
    });
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  async function supprimerAbsence(a) {
    if (!window.confirm(`Supprimer l'absence de ${a.etudiant_nom} du ${a.date_seance} ?`)) return;
    setErreur(''); setSucces('');
    try {
      await absencesApi.supprimer(a.id);
      setSucces('Absence supprimée.');
      chargerAbsences();
    } catch (err) {
      setErreur(err.message);
    }
  }

  function selectionnerFichier(e) {
    const file = e.target.files?.[0];
    if (!file) { setJustifFichier(null); return; }
    if (file.size > 1450000) {
      setErreur('Le fichier dépasse 1,4 Mo.');
      e.target.value = '';
      return;
    }
    const reader = new FileReader();
    reader.onload = () => {
      setJustifFichier({
        nom: file.name,
        mime: file.type || 'application/pdf',
        contenu: String(reader.result || ''),
      });
    };
    reader.readAsDataURL(file);
  }

  async function envoyerJustification(e) {
    e.preventDefault();
    if (!justifCible) return;
    if (!justifTexte.trim()) {
      setErreur('Veuillez décrire le motif de votre justification.');
      return;
    }
    setEnvoiJustif(true); setErreur(''); setSucces('');
    try {
      await absencesApi.justifier(justifCible.id, {
        justification_texte: justifTexte.trim(),
        justificatif_nom: justifFichier?.nom || '',
        justificatif_mime: justifFichier?.mime || '',
        justificatif_contenu: justifFichier?.contenu || '',
      });
      setSucces('Justificatif envoyé à l’administration pour validation.');
      setJustifCible(null);
      setJustifTexte('');
      setJustifFichier(null);
      chargerAbsences();
    } catch (err) {
      setErreur(err.message);
    } finally {
      setEnvoiJustif(false);
    }
  }

  async function statuer(statut) {
    if (!decisionCible) return;
    setErreur(''); setSucces('');
    try {
      await absencesApi.statuer(decisionCible.id, {
        statut,
        decision_admin_note: decisionNote.trim(),
      });
      setSucces(statut === 'validee' ? 'Justificatif validé.' : 'Justificatif refusé.');
      setDecisionCible(null);
      setDecisionNote('');
      chargerAbsences();
    } catch (err) {
      setErreur(err.message);
    }
  }

  async function telechargerDoc(id) {
    setErreur('');
    try {
      const res = await absencesApi.justificatif(id);
      telechargerBase64(res.filename, res.mime, res.base64);
    } catch (err) {
      setErreur(err.message);
    }
  }

  return (
    <section className="fond-campus">
      <div className="bandeau">
        <div>
          <h1>{etudiant ? 'Mes absences' : 'Gestion des absences'}</h1>
          <p>
            {etudiant
              ? 'Consultez votre suivi d’assiduité et soumettez vos justificatifs.'
              : enseignant
                ? 'Enregistrez et suivez les absences des étudiants dans vos matières.'
                : 'Vue globale des absences, validation des justificatifs et suivi d’assiduité.'}
          </p>
        </div>
      </div>

      <Message erreur={erreur} succes={succes} />

      {stats && (
        <div className="grille compacte">
          <div className="carte stat compact">
            <span className="stat-icone"><Calendar size={20} /></span>
            <div>
              <span className="nombre">{stats.total}</span>
              <strong>Absences</strong>
              <span className="stat-texte">{stats.total_heures} h cumulées</span>
            </div>
          </div>
          <div className="carte stat compact">
            <span className="stat-icone"><Clock size={20} /></span>
            <div>
              <span className="nombre">{stats.en_attente}</span>
              <strong>En attente</strong>
              <span className="stat-texte">Justificatifs à traiter</span>
            </div>
          </div>
          <div className="carte stat compact">
            <span className="stat-icone"><CheckCircle2 size={20} /></span>
            <div>
              <span className="nombre">{stats.validees}</span>
              <strong>Validées</strong>
              <span className="stat-texte">Absences justifiées</span>
            </div>
          </div>
          <div className="carte stat compact">
            <span className="stat-icone"><AlertCircle size={20} /></span>
            <div>
              <span className="nombre">{stats.non_justifiees + stats.refusees}</span>
              <strong>Non justifiées</strong>
              <span className="stat-texte">Dont {stats.refusees} refusée(s)</span>
            </div>
          </div>
        </div>
      )}

      {(admin || enseignant) && (
        <form onSubmit={enregistrerAbsence} className="form">
          <div style={{ width: '100%', display: 'flex', justifyContent: 'space-between', alignItems: 'center' }}>
            <h2 style={{ margin: 0, fontSize: '1.08rem' }}>
              {editId ? 'Modifier une absence' : 'Enregistrer une absence'}
            </h2>
            {editId && (
              <button type="button" className="btn-secondary" onClick={resetForm}>Annuler la modification</button>
            )}
          </div>

          <label className="champ">
            <span className="champ-label">Matière</span>
            <select
              value={form.id_matiere}
              onChange={(e) => setForm({ ...form, id_matiere: e.target.value, id_etudiant: '' })}
              required
            >
              <option value="">— Choisir une matière —</option>
              {matieres.map((m) => (
                <option key={m.id} value={m.id}>
                  {m.intitule} ({formatClasse(m.niveau)} · S{m.semestre})
                </option>
              ))}
            </select>
          </label>

          <label className="champ">
            <span className="champ-label">Étudiant</span>
            <select
              value={form.id_etudiant}
              onChange={(e) => setForm({ ...form, id_etudiant: e.target.value })}
              required
            >
              <option value="">— Choisir un étudiant —</option>
              {etudiantsEligibles.map((e) => (
                <option key={e.id} value={e.id}>
                  {e.prenom} {e.nom} ({formatClasse(e.classe)})
                </option>
              ))}
            </select>
          </label>

          <label className="champ">
            <span className="champ-label">Date de séance</span>
            <input
              type="date"
              value={form.date_seance}
              onChange={(e) => setForm({ ...form, date_seance: e.target.value })}
              required
            />
          </label>

          <label className="champ">
            <span className="champ-label">Créneau / Séance</span>
            <input
              type="text"
              value={form.seance}
              onChange={(e) => setForm({ ...form, seance: e.target.value })}
              placeholder="ex. 08:30 - 10:00"
            />
          </label>

          <label className="champ">
            <span className="champ-label">Type</span>
            <select value={form.type_seance} onChange={(e) => setForm({ ...form, type_seance: e.target.value })}>
              {TYPES_SEANCE.map((ts) => <option key={ts} value={ts}>{ts}</option>)}
            </select>
          </label>

          <label className="champ">
            <span className="champ-label">Durée (heures)</span>
            <input
              type="number"
              step="0.5"
              min="0.5"
              max="12"
              value={form.duree_heures}
              onChange={(e) => setForm({ ...form, duree_heures: e.target.value })}
            />
          </label>

          <label className="champ">
            <span className="champ-label">Observation / Motif (optionnel)</span>
            <input
              type="text"
              value={form.motif}
              onChange={(e) => setForm({ ...form, motif: e.target.value })}
              placeholder="Remarque enseignant…"
            />
          </label>

          <div className="form-actions">
            <button type="submit">
              <PlusCircle size={16} />
              <span>{editId ? 'Enregistrer' : 'Déclarer l’absence'}</span>
            </button>
          </div>
        </form>
      )}

      {!etudiant && (
        <div className="recherche">
          {admin && (
            <select value={filtres.classe} onChange={(e) => setFiltres({ ...filtres, classe: e.target.value })}>
              <option value="">Toutes les classes</option>
              {CLASSES.map((c) => <option key={c} value={c}>{formatClasse(c)}</option>)}
            </select>
          )}
          <select value={filtres.id_matiere} onChange={(e) => setFiltres({ ...filtres, id_matiere: e.target.value })}>
            <option value="">Toutes les matières</option>
            {matieres.map((m) => <option key={m.id} value={m.id}>{m.intitule}</option>)}
          </select>
          <select value={filtres.id_etudiant} onChange={(e) => setFiltres({ ...filtres, id_etudiant: e.target.value })}>
            <option value="">Tous les étudiants</option>
            {etudiants.map((e) => <option key={e.id} value={e.id}>{e.prenom} {e.nom}</option>)}
          </select>
          {admin && (
            <select value={filtres.id_enseignant} onChange={(e) => setFiltres({ ...filtres, id_enseignant: e.target.value })}>
              <option value="">Tous les enseignants</option>
              {enseignants.map((p) => <option key={p.id} value={p.id}>{p.prenom} {p.nom}</option>)}
            </select>
          )}
          <select value={filtres.statut} onChange={(e) => setFiltres({ ...filtres, statut: e.target.value })}>
            <option value="">Tous les statuts</option>
            <option value="non_justifiee">Non justifiée</option>
            <option value="en_attente">En attente</option>
            <option value="validee">Validée</option>
            <option value="refusee">Refusée</option>
          </select>
          <input
            type="date"
            aria-label="Date début"
            value={filtres.date_debut}
            onChange={(e) => setFiltres({ ...filtres, date_debut: e.target.value })}
            style={{ width: 'auto' }}
          />
          <input
            type="date"
            aria-label="Date fin"
            value={filtres.date_fin}
            onChange={(e) => setFiltres({ ...filtres, date_fin: e.target.value })}
            style={{ width: 'auto' }}
          />
        </div>
      )}

      <div className="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Date · Séance</th>
              {!etudiant && <th>Étudiant</th>}
              <th>Matière</th>
              <th>Durée</th>
              <th>Justification</th>
              <th>Statut</th>
              <th className="col-actions">Actions</th>
            </tr>
          </thead>
          <tbody>
            {absences.map((a) => {
              const [lib, cls] = STATUTS[a.statut_justificatif] || ['Non justifiée', 'ko'];
              return (
                <tr key={a.id}>
                  <td>
                    <strong>{a.date_seance}</strong>
                    <small className="sous-ligne">{a.type_seance} · {a.seance}</small>
                  </td>
                  {!etudiant && (
                    <td>
                      <strong>{a.etudiant_nom}</strong>
                      <small className="sous-ligne">{formatClasse(a.classe)}</small>
                    </td>
                  )}
                  <td>
                    <strong>{a.matiere}</strong>
                    {a.enseignant_nom && <small className="sous-ligne">{a.enseignant_nom}</small>}
                  </td>
                  <td><strong>{a.duree_heures} h</strong></td>
                  <td>
                    {a.justification_texte ? (
                      <>
                        <span>{a.justification_texte}</span>
                        {a.decision_admin_note && <small className="sous-ligne">Admin : {a.decision_admin_note}</small>}
                      </>
                    ) : (
                      <span className="muet">{a.motif || '—'}</span>
                    )}
                  </td>
                  <td><span className={`pastille ${cls}`}>{lib}</span></td>
                  <td>
                    <div className="actions">
                      {a.a_justificatif && (
                        <button type="button" className="btn-icone" title="Télécharger le justificatif" onClick={() => telechargerDoc(a.id)}>
                          <Download size={16} />
                        </button>
                      )}
                      {etudiant && a.statut_justificatif !== 'validee' && (
                        <button
                          type="button"
                          className="btn-icone"
                          title="Soumettre un justificatif"
                          onClick={() => {
                            setJustifCible(a);
                            setJustifTexte(a.justification_texte || '');
                            setJustifFichier(null);
                          }}
                        >
                          <Upload size={16} />
                        </button>
                      )}
                      {admin && a.statut_justificatif === 'en_attente' && (
                        <button
                          type="button"
                          className="btn-icone"
                          title="Statuer (valider / refuser)"
                          onClick={() => { setDecisionCible(a); setDecisionNote(''); }}
                        >
                          <CheckCircle2 size={16} />
                        </button>
                      )}
                      {(admin || enseignant) && (
                        <>
                          <button type="button" className="btn-icone" title="Modifier" onClick={() => editerAbsence(a)}>
                            <Pencil size={16} />
                          </button>
                          <button type="button" className="btn-icone danger" title="Supprimer" onClick={() => supprimerAbsence(a)}>
                            <Trash2 size={16} />
                          </button>
                        </>
                      )}
                    </div>
                  </td>
                </tr>
              );
            })}
            {!chargement && absences.length === 0 && (
              <tr><td colSpan={etudiant ? 6 : 7} className="vide">Aucune absence enregistrée.</td></tr>
            )}
            {chargement && (
              <tr><td colSpan={etudiant ? 6 : 7} className="vide">Chargement…</td></tr>
            )}
          </tbody>
        </table>
      </div>

      {admin && stats?.etudiants_risque?.length > 0 && (
        <div className="carte">
          <h2>Étudiants avec le plus d’absences</h2>
          <div className="table-wrap" style={{ boxShadow: 'none' }}>
            <table>
              <thead>
                <tr><th>Étudiant</th><th>Classe</th><th>Nb absences</th><th>Heures totales</th><th>Non justifiées / refusées</th></tr>
              </thead>
              <tbody>
                {stats.etudiants_risque.map((e) => (
                  <tr key={e.id}>
                    <td><strong>{e.nom_complet}</strong></td>
                    <td><span className="badge">{formatClasse(e.classe)}</span></td>
                    <td>{e.nb_absences}</td>
                    <td><strong>{e.heures} h</strong></td>
                    <td><span className={e.non_justifiees > 0 ? 'pastille ko' : 'pastille ok'}>{e.non_justifiees}</span></td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {justifCible && (
        <Modal onFermer={() => setJustifCible(null)}>
          <div className="carte">
            <h2>Justifier l’absence du {justifCible.date_seance}</h2>
            <p className="muet">{justifCible.matiere} · {justifCible.duree_heures} h ({justifCible.type_seance})</p>
            <form onSubmit={envoyerJustification} className="form" style={{ margin: '1rem 0 0', padding: 0, border: 0, boxShadow: 'none' }}>
              <label className="champ" style={{ flexBasis: '100%' }}>
                <span className="champ-label">Motif détaillé</span>
                <input
                  type="text"
                  value={justifTexte}
                  onChange={(e) => setJustifTexte(e.target.value)}
                  placeholder="Ex. Certificat médical, convocation officielle…"
                  required
                />
              </label>
              <label className="champ" style={{ flexBasis: '100%' }}>
                <span className="champ-label">Document justificatif (PDF, PNG, JPG, WEBP — max 1,4 Mo)</span>
                <input type="file" accept=".pdf,.png,.jpg,.jpeg,.webp" onChange={selectionnerFichier} />
                {justifFichier && <small><FileUp size={13} /> {justifFichier.nom}</small>}
              </label>
              <div className="form-actions">
                <button type="submit" disabled={envoiJustif}>
                  <Upload size={16} /> {envoiJustif ? 'Envoi…' : 'Soumettre la justification'}
                </button>
                <button type="button" className="btn-secondary" onClick={() => setJustifCible(null)}>Annuler</button>
              </div>
            </form>
          </div>
        </Modal>
      )}

      {decisionCible && (
        <Modal onFermer={() => setDecisionCible(null)}>
          <div className="carte">
            <h2>Décision sur le justificatif</h2>
            <p>
              <strong>{decisionCible.etudiant_nom}</strong> ({formatClasse(decisionCible.classe)}) · {decisionCible.matiere} · {decisionCible.date_seance}
            </p>
            <p><strong>Justification :</strong> {decisionCible.justification_texte}</p>
            <label className="champ" style={{ marginBottom: '1rem' }}>
              <span className="champ-label">Note administrative (optionnelle)</span>
              <input
                type="text"
                value={decisionNote}
                onChange={(e) => setDecisionNote(e.target.value)}
                placeholder="Commentaire affiché à l'étudiant…"
              />
            </label>
            <div className="form-actions">
              <button type="button" onClick={() => statuer('validee')}>
                <CheckCircle2 size={16} /> Valider
              </button>
              <button type="button" className="btn-icone danger" style={{ width: 'auto', padding: '0 1rem' }} onClick={() => statuer('refusee')}>
                <XCircle size={16} /> Refuser
              </button>
              <button type="button" className="btn-secondary" onClick={() => setDecisionCible(null)}>Fermer</button>
            </div>
          </div>
        </Modal>
      )}
    </section>
  );
}
