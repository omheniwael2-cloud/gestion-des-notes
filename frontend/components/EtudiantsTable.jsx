import { BarChart3, Eye, Pencil, Trash2 } from 'lucide-react';
import { SEUIL_REUSSITE } from '../config/constants.js';

// admin : gestion complète ; enseignant (matiere fournie) : moyenne dans sa matière uniquement
export default function EtudiantsTable({ etudiants, admin, matiere, sansActions = false, onMoyenne, onModifier, onSupprimer }) {
  const colonnes = 4 + (admin ? 1 : 0) + (matiere ? 1 : 0) + (sansActions ? 0 : 1);
  return (
    <div className="table-wrap">
      <table>
        <thead>
          <tr>
            <th>ID</th><th>Nom</th><th>Prénom</th><th>Classe</th><th>Email</th>
            {admin && <th>CIN</th>}
            {matiere && <th>Moyenne en {matiere.intitule}</th>}
            {!sansActions && <th className="col-actions">Actions</th>}
          </tr>
        </thead>
        <tbody>
          {etudiants.map((et) => (
            <tr key={et.id}>
              <td>{et.id}</td>
              <td>{et.nom}</td>
              <td>{et.prenom}</td>
              <td><span className="badge">{et.classe}</span></td>
              <td>{et.email}</td>
              {admin && <td>{et.cin}</td>}
              {matiere && (
                <td>
                  {et.moyenne_matiere === null || et.moyenne_matiere === undefined
                    ? <span className="muet">Pas de note</span>
                    : <span className={et.moyenne_matiere >= SEUIL_REUSSITE ? 'pastille ok' : 'pastille ko'}>
                        {et.moyenne_matiere.toFixed(2)} / 20
                      </span>}
                </td>
              )}
              {!sansActions && <td>
                <div className="actions">
                  <button className="btn-icone" title={matiere ? 'Voir le détail' : 'Voir la moyenne'}
                          aria-label={`Voir la moyenne de ${et.prenom} ${et.nom}`} onClick={() => onMoyenne(et)}>
                    {matiere ? <Eye size={17} /> : <BarChart3 size={17} />}
                  </button>
                  {admin && <button className="btn-icone" title="Modifier" aria-label={`Modifier ${et.prenom} ${et.nom}`} onClick={() => onModifier(et)}><Pencil size={17} /></button>}
                  {admin && <button className="btn-icone danger" title="Supprimer" aria-label={`Supprimer ${et.prenom} ${et.nom}`} onClick={() => onSupprimer(et)}><Trash2 size={17} /></button>}
                </div>
              </td>}
            </tr>
          ))}
          {etudiants.length === 0 && <tr><td colSpan={colonnes + 1} className="vide">Aucun étudiant.</td></tr>}
        </tbody>
      </table>
    </div>
  );
}
