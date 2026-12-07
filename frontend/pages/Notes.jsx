import { useEffect, useMemo, useState } from 'react';
import { ArrowLeft, CircleAlert, ClipboardList, Eye, Pencil, Save, Search, Trash2, X } from 'lucide-react';
import { useAuth } from '../context/AuthContext.jsx';
import { usePreferences } from '../context/PreferencesContext.jsx';
import { notesApi } from '../services/api.js';
import Message from '../components/Message.jsx';
import BarreTaux from '../components/BarreTaux.jsx';
import { CLASSES } from '../config/constants.js';

const TYPES = [['DS', 'DS'], ['TP', 'TP'], ['examen', 'Examen']];
const cle = (idEtu, type) => `${idEtu}-${type}`;

// Modal grand format pour afficher DS, TP et Examen d'un étudiant
function ModalEtudiantNotes({ etudiant, matiere, valeurs, onFermer }) {
  if (!etudiant) return null;

  const lectureNote = (type) => {
    const brut = valeurs[cle(etudiant.id, type)];
    if (brut !== undefined && String(brut).trim() !== '') {
      const n = Number(String(brut).trim().replace(',', '.'));
      return Number.isNaN(n) ? String(brut) : n;
    }
    return etudiant.notes?.[type] ?? null;
  };

  const vals = TYPES.map(([t]) => lectureNote(t));
  const numVals = vals.filter((v) => typeof v === 'number' && !Number.isNaN(v));
  const moyenneSimple = numVals.length ? (numVals.reduce((a, b) => a + b, 0) / numVals.length).toFixed(2) : null;

  return (
    <div
      role="dialog"
      aria-modal="true"
      aria-label={`Notes de ${etudiant.prenom} ${etudiant.nom}`}
      onClick={onFermer}
      style={{
        position: 'fixed',
        inset: 0,
        backgroundColor: 'rgba(15, 23, 42, 0.65)',
        backdropFilter: 'blur(3px)',
        display: 'flex',
        alignItems: 'center',
        justifyContent: 'center',
        padding: '20px',
        zIndex: 9999,
      }}
    >
      <div
        onClick={(ev) => ev.stopPropagation()}
        style={{
          width: '100%',
          maxWidth: '580px',
          backgroundColor: '#ffffff',
          color: '#0f172a',
          borderRadius: '18px',
          padding: '28px',
          boxShadow: '0 24px 60px rgba(0, 0, 0, 0.35)',
        }}
      >
        <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', gap: '12px' }}>
          <div>
            <span className="badge">{matiere?.intitule || 'Matière'}</span>
            <h2 style={{ margin: '8px 0 4px', fontSize: '1.65rem', color: '#0f172a' }}>
              {etudiant.prenom} {etudiant.nom}
            </h2>
            <p style={{ margin: 0, color: '#64748b', fontSize: '0.95rem' }}>
              Détail des évaluations (/20)
            </p>
          </div>
          <button
            type="button"
            className="btn-icone"
            onClick={onFermer}
            aria-label="Fermer"
            title="Fermer"
          >
            <X size={20} />
          </button>
        </div>

        <div
          style={{
            display: 'grid',
            gridTemplateColumns: 'repeat(3, 1fr)',
            gap: '16px',
            marginTop: '24px',
          }}
        >
          {TYPES.map(([type, label], idx) => {
            const note = vals[idx];
            const estChiffre = typeof note === 'number' && !Number.isNaN(note);
            return (
              <div
                key={type}
                style={{
                  backgroundColor: '#f8fafc',
                  border: '1.5px solid #e2e8f0',
                  borderRadius: '14px',
                  padding: '20px 14px',
                  textAlign: 'center',
                }}
              >
                <div style={{ fontSize: '0.95rem', fontWeight: 700, color: '#0284c7', textTransform: 'uppercase', letterSpacing: '0.04em' }}>
                  {label}
                </div>
                <div
                  style={{
                    fontSize: '2.3rem',
                    fontWeight: 800,
                    marginTop: '10px',
                    color: !estChiffre ? '#94a3b8' : note >= 10 ? '#0f172a' : '#dc2626',
                  }}
                >
                  {note === null || note === '' ? '–' : estChiffre ? note : note}
                </div>
                <div style={{ fontSize: '0.85rem', color: '#64748b', marginTop: '4px' }}>
                  {estChiffre ? '/ 20' : 'Non saisie'}
                </div>
              </div>
            );
          })}
        </div>

        <div
          style={{
            marginTop: '22px',
            padding: '14px 18px',
            borderRadius: '12px',
            backgroundColor: '#f0f9ff',
            display: 'flex',
            justifyContent: 'space-between',
            alignItems: 'center',
          }}
        >
          <span style={{ fontWeight: 600, color: '#0f3b6e' }}>Moyenne (notes saisies)</span>
          <strong style={{ fontSize: '1.35rem', color: '#0284c7' }}>
            {moyenneSimple ? `${moyenneSimple} / 20` : '–'}
          </strong>
        </div>

        <div style={{ marginTop: '22px', display: 'flex', justifyContent: 'flex-end' }}>
          <button type="button" className="btn-secondary" onClick={onFermer}>
            Fermer
          </button>
        </div>
      </div>
    </div>
  );
}

// Grille de saisie des notes (DS, TP, examen) d'une matière
function GrilleSaisie({ idMatiere, onRetour }) {
  const [grille, setGrille] = useState(null);
  const [valeurs, setValeurs] = useState({});      // saisie en cours : { 'idEtu-type': '14.5' }
  const [erreurs, setErreurs] = useState({});      // { 'idEtu-type': 'message' }
  const [erreur, setErreur] = useState('');
  const [succes, setSucces] = useState('');
  const [envoi, setEnvoi] = useState(false);
  const [etudiantApercu, setEtudiantApercu] = useState(null);

  async function charger(id = idMatiere) {
    if (!id) { setGrille(null); return; }
    try {
      const g = await notesApi.parMatiere(id);
      setGrille(g);
      const v = {};
      g.etudiants.forEach((e) => TYPES.forEach(([t]) => { v[cle(e.id, t)] = e.notes[t] === undefined ? '' : String(e.notes[t]); }));
      setValeurs(v); setErreurs({}); setErreur('');
    } catch (e) { setGrille(null); setErreur(e.message); }
  }
  useEffect(() => { setSucces(''); charger(); }, [idMatiere]);

  const modifiee = (e, t) => {
    const v = valeurs[cle(e.id, t)] ?? '';
    const avant = e.notes[t] === undefined ? '' : String(e.notes[t]);
    return v.trim() !== '' && v.trim() !== avant;
  };
  const nbModifs = grille ? grille.etudiants.reduce((n, e) => n + TYPES.filter(([t]) => modifiee(e, t)).length, 0) : 0;

  function changer(idEtu, type, valeur) {
    setValeurs({ ...valeurs, [cle(idEtu, type)]: valeur });
    setSucces('');
    if (erreurs[cle(idEtu, type)]) { const s = { ...erreurs }; delete s[cle(idEtu, type)]; setErreurs(s); }
  }

  async function supprimer(e, type) {
    const idNote = e.ids?.[type];
    if (!idNote || !window.confirm(`Supprimer la note ${type} de ${e.prenom} ${e.nom} ?`)) return;
    setErreur(''); setSucces('');
    try { await notesApi.supprimer(idNote); setSucces('Note supprimée.'); await charger(); }
    catch (err) { setErreur(err.message); }
  }

  // Enregistre les notes modifiées des étudiants donnés ; les cases fautives passent en rouge
  async function enregistrer(liste) {
    setSucces(''); setErreur('');
    const aEnvoyer = []; const err = {};
    liste.forEach((e) => TYPES.forEach(([t]) => {
      if (!modifiee(e, t)) return;
      const brut = valeurs[cle(e.id, t)].trim().replace(',', '.');
      const n = Number(brut);
      if (brut === '' || Number.isNaN(n)) err[cle(e.id, t)] = 'Saisissez un nombre';
      else if (n < 0 || n > 20) err[cle(e.id, t)] = 'La note doit être comprise entre 0 et 20';
      else aEnvoyer.push({ e, t, n });
    }));
    setErreurs(err);
    if (Object.keys(err).length) return;
    if (aEnvoyer.length === 0) { setSucces('Aucune modification à enregistrer.'); return; }

    setEnvoi(true);
    let ok = 0; const err2 = {};
    for (const { e, t, n } of aEnvoyer) {
      try { await notesApi.creer({ id_etudiant: e.id, id_matiere: Number(idMatiere), type: t, valeur: n }); ok += 1; }
      catch (ex) { err2[cle(e.id, t)] = ex.message; }
    }
    setEnvoi(false);
    await charger();
    setErreurs(err2);
    if (ok > 0) setSucces(`${ok} note(s) enregistrée(s). Les étudiants concernés sont notifiés.`);
  }

  const saisies = grille ? grille.etudiants.reduce((n, e) => n + Object.keys(e.notes).length, 0) : 0;
  const attendues = grille ? grille.etudiants.length * 3 : 0;
  const taux = attendues ? Math.round((saisies * 1000) / attendues) / 10 : null;

  return (
    <section className="fond-campus">
      {onRetour && <button type="button" className="btn-secondary retour-bouton" onClick={onRetour}><ArrowLeft size={17} />Retour aux matières</button>}
      <h1>Saisie des notes</h1>
      <Message erreur={erreur} succes={succes} />

      <div className="saisie-entete">
        {grille && (
          <div><span className="badge">{grille.matiere.niveau} · S{grille.matiere.semestre} · Coef. {grille.matiere.coefficient}</span>
            <h2 style={{ margin: '.4rem 0 0' }}>{grille.matiere.intitule}</h2></div>
        )}
        {grille && <BarreTaux valeur={taux} detail={`${saisies}/${attendues} notes saisies`} />}
      </div>

      {grille && (
        <>
          <div className="table-wrap">
            <table>
              <thead>
                <tr><th>Étudiant</th>{TYPES.map(([c, l]) => <th key={c} className="col-note">{l} (/20)</th>)}<th className="col-actions">Actions</th></tr>
              </thead>
              <tbody>
                {grille.etudiants.map((e) => (
                  <tr key={e.id}>
                    <td><strong>{e.prenom} {e.nom}</strong></td>
                    {TYPES.map(([t]) => {
                      const msg = erreurs[cle(e.id, t)];
                      return (
                        <td key={t} className="col-note">
                          <div className="note-cellule">
                            {msg && <span className="champ-erreur" role="alert"><CircleAlert size={13} />{msg}</span>}
                            <div className="note-cellule-ligne">
                              <input inputMode="decimal" value={valeurs[cle(e.id, t)] ?? ''} placeholder="–"
                                     className={msg ? 'invalide' : ''} aria-label={`${t} de ${e.prenom} ${e.nom}`}
                                     onChange={(ev) => changer(e.id, t, ev.target.value)} />
                              {e.ids?.[t] && (
                                <button type="button" className="btn-icone danger" title="Supprimer cette note"
                                        aria-label={`Supprimer le ${t} de ${e.prenom} ${e.nom}`}
                                        onClick={() => supprimer(e, t)}><Trash2 size={15} /></button>
                              )}
                            </div>
                          </div>
                        </td>
                      );
                    })}
                    <td>
                      <div className="actions">
                        <button type="button" className="btn-icone" title="Afficher DS, TP et Examen en grand"
                                aria-label={`Afficher les notes de ${e.prenom} ${e.nom}`}
                                onClick={() => setEtudiantApercu(e)}>
                          <Eye size={17} />
                        </button>
                      </div>
                    </td>
                  </tr>
                ))}
                {grille.etudiants.length === 0 && <tr><td colSpan="5" className="vide">Aucun étudiant dans ce niveau.</td></tr>}
              </tbody>
            </table>
          </div>
          <div className="barre-actions">
            <button type="button" disabled={envoi || nbModifs === 0} onClick={() => enregistrer(grille.etudiants)}>
              <Save size={17} />{envoi ? 'Enregistrement…' : `Tout enregistrer${nbModifs ? ` (${nbModifs})` : ''}`}
            </button>
          </div>
        </>
      )}

      <ModalEtudiantNotes
        etudiant={etudiantApercu}
        matiere={grille?.matiere}
        valeurs={valeurs}
        onFermer={() => setEtudiantApercu(null)}
      />
    </section>
  );
}

function Stat({ icone: Icone, valeur, titre, texte }) {
  return (
    <div className="carte stat compact">
      <span className="stat-icone"><Icone size={20} /></span>
      <div><span className="nombre">{valeur}</span><strong>{titre}</strong>{texte && <span className="stat-texte">{texte}</span>}</div>
    </div>
  );
}

// Administrateur : aperçu de la saisie pour chaque matière, puis grille de la matière choisie
function NotesAdmin() {
  const { t } = usePreferences();
  const [matieres, setMatieres] = useState(null);
  const [erreur, setErreur] = useState('');
  const [choix, setChoix] = useState(null);
  const [q, setQ] = useState('');
  const [niveau, setNiveau] = useState('');

  useEffect(() => { if (!choix) notesApi.apercu().then(setMatieres).catch((e) => setErreur(e.message)); }, [choix]);

  const liste = useMemo(() => (matieres || []).filter((m) => (!niveau || m.niveau === niveau)
    && (!q.trim() || m.intitule.toLowerCase().includes(q.trim().toLowerCase()))), [matieres, q, niveau]);

  if (choix) return <GrilleSaisie idMatiere={choix} onRetour={() => setChoix(null)} />;

  const tout = matieres || [];
  const saisies = tout.reduce((s, m) => s + m.notes_saisies, 0);
  const attendues = tout.reduce((s, m) => s + m.notes_attendues, 0);
  const completes = tout.filter((m) => m.taux_saisie !== null && m.taux_saisie >= 100).length;
  const taux = attendues ? Math.round((saisies * 1000) / attendues) / 10 : null;

  return (
    <section className="fond-campus">
      <div className="bandeau">
        <div>
          <h1>{t('page.notes')}</h1>
          <p>Suivez l'avancement de la saisie dans chaque matière, puis ouvrez une matière pour saisir ou corriger les notes.</p>
        </div>
      </div>
      {erreur && <p className="erreur">{erreur}</p>}

      <div className="grille compacte">
        <Stat icone={ClipboardList} valeur={matieres ? tout.length : '…'} titre="Matières" texte="Toutes les classes" />
        <Stat icone={Pencil} valeur={taux === null ? '–' : `${taux}%`} titre="Notes saisies" texte={`${saisies}/${attendues} notes`} />
        <Stat icone={Save} valeur={matieres ? `${completes}/${tout.length}` : '…'} titre="Matières complètes" texte="Toutes les notes saisies" />
      </div>

      <div className="recherche">
        <span className="recherche-champ">
          <Search size={17} />
          <input type="search" placeholder="Rechercher une matière…" value={q} onChange={(e) => setQ(e.target.value)} />
        </span>
        <select value={niveau} onChange={(e) => setNiveau(e.target.value)} aria-label="Filtrer par niveau">
          <option value="">Tous les niveaux</option>
          {CLASSES.map((c) => <option key={c}>{c}</option>)}
        </select>
      </div>

      <div className="table-wrap">
        <table>
          <thead>
            <tr><th>Matière</th><th>Niveau</th><th>Enseignant</th><th>Notes saisies</th><th className="col-actions">Saisie</th></tr>
          </thead>
          <tbody>
            {liste.map((m) => (
              <tr key={m.id}>
                <td><strong>{m.intitule}</strong><small className="sous-ligne">Coef. {m.coefficient}</small></td>
                <td><span className="badge">{m.niveau} · S{m.semestre}</span></td>
                <td>{m.enseignant || <span className="muet">Non attribuée</span>}</td>
                <td className="col-taux"><BarreTaux valeur={m.taux_saisie} detail={m.notes_attendues ? `${m.notes_saisies}/${m.notes_attendues}` : null} /></td>
                <td>
                  <div className="actions">
                    <button type="button" className="btn-icone" title="Saisir les notes" aria-label={`Saisir les notes de ${m.intitule}`}
                            onClick={() => setChoix(m.id)}><Pencil size={17} /></button>
                  </div>
                </td>
              </tr>
            ))}
            {matieres && liste.length === 0 && <tr><td colSpan="5" className="vide">Aucune matière.</td></tr>}
            {!matieres && !erreur && <tr><td colSpan="5" className="vide">Chargement…</td></tr>}
          </tbody>
        </table>
      </div>
    </section>
  );
}

// L'enseignant arrive directement sur la grille de sa matière ; l'administrateur voit l'aperçu des matières
export default function Notes() {
  const { user } = useAuth();
  const { t } = usePreferences();
  if (user.role === 'admin') return <NotesAdmin />;
  if (!user.matiere) {
    return <section className="fond-campus"><h1>{t('page.notes')}</h1><p className="vide">{t('enseignant.aucuneMatiere')}</p></section>;
  }
  return <GrilleSaisie idMatiere={String(user.matiere.id)} />;
}