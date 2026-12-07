import { Plus } from 'lucide-react';
import { CLASSES, SEMESTRES } from '../config/constants.js';
import Champ from './Champ.jsx';

export default function MatiereForm({ form, erreurs, onChange, onSubmit, edition = false, onAnnuler }) {
  return (
    <form onSubmit={onSubmit} className="form" noValidate>
      <Champ label="Intitulé" value={form.intitule} erreur={erreurs.intitule} onChange={(e) => onChange('intitule', e.target.value)} />
      <Champ label="Coefficient" type="number" step="0.5" value={form.coefficient} erreur={erreurs.coefficient}
             onChange={(e) => onChange('coefficient', e.target.value)} />
      <Champ label="Niveau" as="select" value={form.niveau} erreur={erreurs.niveau} onChange={(e) => onChange('niveau', e.target.value)}>
        {CLASSES.map((c) => <option key={c}>{c}</option>)}
      </Champ>
      <Champ label="Semestre" as="select" value={form.semestre} erreur={erreurs.semestre} onChange={(e) => onChange('semestre', e.target.value)}>
        {SEMESTRES[form.niveau].map((s) => <option key={s}>{s}</option>)}
      </Champ>
      <div className="form-actions">
        <button type="submit"><Plus size={17} />{edition ? 'Enregistrer' : 'Ajouter'}</button>
        {edition && <button type="button" className="btn-secondary" onClick={onAnnuler}>Annuler</button>}
      </div>
    </form>
  );
}
