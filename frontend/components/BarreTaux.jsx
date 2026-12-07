// Barre de pourcentage (notes saisies)
export default function BarreTaux({ valeur, detail }) {
  if (valeur === null || valeur === undefined) return <span className="muet">Aucun étudiant</span>;
  return (
    <div className="taux">
      <div className="taux-ligne">
        <strong>{valeur}%</strong>{detail && <span>{detail}</span>}
      </div>
      <div className="taux-barre" role="progressbar" aria-valuenow={valeur} aria-valuemin="0" aria-valuemax="100">
        <div className={valeur >= 100 ? 'taux-rempli complet' : 'taux-rempli'} style={{ width: `${Math.min(valeur, 100)}%` }} />
      </div>
    </div>
  );
}
