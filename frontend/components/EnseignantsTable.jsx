import { CheckCircle, Pencil, Trash2 } from 'lucide-react';
import BarreTaux from './BarreTaux.jsx';
import Avatar from './Avatar.jsx';

export default function EnseignantsTable({ enseignants, onModifier, onValider, onSupprimer, compact = false }) {
  const actions = Boolean(onModifier || onValider || onSupprimer);
  return (
    <div className="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Enseignant</th>{!compact && <th>CIN</th>}<th>Matière</th><th>Notes saisies</th>
            {!compact && <th>Moyenne</th>}{actions && <th className="col-actions">Actions</th>}
          </tr>
        </thead>
        <tbody>
          {enseignants.map((p) => (
            <tr key={p.id}>
              <td>
                <div className="personne">
                  <Avatar user={p} />
                  <div>
                    <strong>{p.prenom} {p.nom}</strong><small>{p.email}</small>
                    {p.actif === false && <small className="puce-attente">Compte à valider</small>}
                  </div>
                </div>
              </td>
              {!compact && <td>{p.cin}</td>}
              <td>{p.matiere
                ? <><span>{p.matiere.intitule}</span><small className="sous-ligne">{p.matiere.niveau} · S{p.matiere.semestre}</small></>
                : <span className="muet">Aucune</span>}</td>
              <td className="col-taux">
                <BarreTaux valeur={p.taux_saisie} detail={p.notes_attendues ? `${p.notes_saisies}/${p.notes_attendues} notes` : null} />
              </td>
              {!compact && <td>{p.moyenne_matiere === null ? <span className="muet">–</span> : `${p.moyenne_matiere.toFixed(2)} / 20`}</td>}
              {actions && (
                <td>
                  <div className="actions">
                    {p.actif === false && onValider && (
                      <button className="btn-icone" title="Valider le compte" aria-label={`Valider ${p.prenom} ${p.nom}`} onClick={() => onValider(p)}>
                        <CheckCircle size={17} />
                      </button>
                    )}
                    {onModifier && (
                      <button className="btn-icone" title="Modifier" aria-label={`Modifier ${p.prenom} ${p.nom}`} onClick={() => onModifier(p)}>
                        <Pencil size={17} />
                      </button>
                    )}
                    {onSupprimer && (
                      <button className="btn-icone danger" title="Supprimer" aria-label={`Supprimer ${p.prenom} ${p.nom}`} onClick={() => onSupprimer(p)}>
                        <Trash2 size={17} />
                      </button>
                    )}
                  </div>
                </td>
              )}
            </tr>
          ))}
          {enseignants.length === 0 && <tr><td colSpan="6" className="vide">Aucun enseignant.</td></tr>}
        </tbody>
      </table>
    </div>
  );
}
