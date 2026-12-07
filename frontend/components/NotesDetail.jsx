import { useEffect, useState } from 'react';
import { notesApi } from '../services/api.js';

const TYPES = [['DS', 'DS'], ['TP', 'TP'], ['examen', 'Examen']];

// Détail des notes (DS, TP, examen) d'un étudiant, une ligne par matière (F09)
export default function NotesDetail({ etudiantId }) {
  const [notes, setNotes] = useState(null);
  const [erreur, setErreur] = useState('');

  useEffect(() => {
    setNotes(null); setErreur('');
    notesApi.parEtudiant(etudiantId).then(setNotes).catch((e) => setErreur(e.message));
  }, [etudiantId]);

  if (erreur) return <p className="erreur">{erreur}</p>;
  if (!notes) return <p className="vide">Chargement…</p>;
  if (notes.length === 0) return <p className="vide">Aucune note enregistrée.</p>;

  const lignes = [];
  notes.forEach((n) => {
    let l = lignes.find((x) => x.id_matiere === n.id_matiere);
    if (!l) { l = { id_matiere: n.id_matiere, matiere: n.matiere, coefficient: n.coefficient }; lignes.push(l); }
    l[n.type] = n.valeur;
  });

  return (
    <div className="table-wrap">
      <table>
        <thead>
          <tr><th>Matière</th><th>Coef.</th>{TYPES.map(([c, l]) => <th key={c} className="col-note">{l}</th>)}</tr>
        </thead>
        <tbody>
          {lignes.map((l) => (
            <tr key={l.id_matiere}>
              <td>{l.matiere}</td><td>{l.coefficient}</td>
              {TYPES.map(([c]) => <td key={c} className="note-valeur">{l[c] === undefined ? <span className="muet">–</span> : l[c]}</td>)}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
