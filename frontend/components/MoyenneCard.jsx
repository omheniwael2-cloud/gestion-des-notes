import { useEffect, useState } from 'react';
import { X } from 'lucide-react';
import { notesApi } from '../services/api.js';

// Moyenne pondérée, mention, statut et détail par matière d'un étudiant (F10).
// Pour un enseignant, l'API ne renvoie que sa matière : on n'affiche donc ni mention ni moyenne générale.
export default function MoyenneCard({ etudiant, onFermer }) {
  const [data, setData] = useState(null);
  const [erreur, setErreur] = useState('');

  useEffect(() => {
    setData(null); setErreur('');
    notesApi.moyenne(etudiant.id).then(setData).catch((e) => setErreur(e.message));
  }, [etudiant.id]);

  const parMatiere = data && data.portee === 'matiere';

  return (
    <div className="carte">
      <div className="carte-titre">
        <h2>{parMatiere ? `${data.matiere} · ` : 'Résultats de '}{etudiant.prenom} {etudiant.nom}</h2>
        {onFermer && <button className="btn-icone" title="Fermer" aria-label="Fermer" onClick={onFermer}><X size={18} /></button>}
      </div>
      {erreur && <p className="erreur">{erreur}</p>}
      {!data && !erreur && <p className="vide">Chargement…</p>}
      {data && data.moyenne === null && <p className="vide">{data.message}</p>}
      {data && data.moyenne !== null && (
        <>
          <div className="tuiles">
            <div className="tuile"><span>{parMatiere ? 'Moyenne de la matière' : 'Moyenne'}</span><strong>{data.moyenne} / 20</strong></div>
            {!parMatiere && <div className="tuile"><span>Mention</span><strong>{data.mention}</strong></div>}
            <div className={`tuile ${data.statut === 'admis' ? 'ok' : 'ko'}`}>
              <span>Statut</span><strong>{data.statut}</strong>
            </div>
          </div>
          <div className="table-wrap">
            <table>
              <thead><tr><th>Matière</th><th>Coefficient</th><th>Notes</th><th>Moyenne matière</th></tr></thead>
              <tbody>
                {(data.details || []).map((d, i) => (
                  <tr key={`${d.matiere}-${i}`}>
                    <td>{d.matiere}</td><td>{d.coefficient}</td><td>{d.nb_notes}</td><td>{d.moyenne_matiere}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </>
      )}
    </div>
  );
}
