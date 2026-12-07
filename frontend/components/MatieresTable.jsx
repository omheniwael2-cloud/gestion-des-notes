import { Pencil, Trash2 } from 'lucide-react';

export default function MatieresTable({ matieres, onModifier, onSupprimer }) {
  const actions = Boolean(onModifier || onSupprimer);
  return (
    <div className="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Intitulé</th><th>Coefficient</th><th>Niveau</th><th>Semestre</th>
            {actions && <th className="col-actions">Actions</th>}
          </tr>
        </thead>
        <tbody>
          {matieres.map((m) => (
            <tr key={m.id}>
              <td>{m.intitule}</td>
              <td>{m.coefficient}</td>
              <td><span className="badge">{m.niveau}</span></td>
              <td>S{m.semestre}</td>
              {actions && (
                <td>
                  <div className="actions">
                    {onModifier && (
                      <button type="button" className="btn-icone" title="Modifier" aria-label={`Modifier ${m.intitule}`} onClick={() => onModifier(m)}>
                        <Pencil size={17} />
                      </button>
                    )}
                    {onSupprimer && (
                      <button type="button" className="btn-icone danger" title="Supprimer" aria-label={`Supprimer ${m.intitule}`} onClick={() => onSupprimer(m)}>
                        <Trash2 size={17} />
                      </button>
                    )}
                  </div>
                </td>
              )}
            </tr>
          ))}
          {matieres.length === 0 && <tr><td colSpan={actions ? '5' : '4'} className="vide">Aucune matière.</td></tr>}
        </tbody>
      </table>
    </div>
  );
}
