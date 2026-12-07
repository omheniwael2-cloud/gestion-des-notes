import { IdCard, Mail, Plus } from 'lucide-react';
import Champ from './Champ.jsx';

export default function EnseignantForm({ form, erreurs, matieres, onChange, onSubmit, edition = false, onAnnuler }) {
  return (
    <form onSubmit={onSubmit} className="form" noValidate>
      <Champ label="Nom" value={form.nom} erreur={erreurs.nom} onChange={(e) => onChange('nom', e.target.value)} />
      <Champ label="Prénom" value={form.prenom} erreur={erreurs.prenom} onChange={(e) => onChange('prenom', e.target.value)} />
      <Champ label="Email" icone={Mail} value={form.email} erreur={erreurs.email} onChange={(e) => onChange('email', e.target.value)} />
      <Champ label="N° CIN (8 chiffres)" icone={IdCard} value={form.cin} maxLength={8} inputMode="numeric"
             erreur={erreurs.cin} onChange={(e) => onChange('cin', e.target.value)} />
      <Champ label="Matière enseignée" as="select" value={form.id_matiere} erreur={erreurs.id_matiere}
             onChange={(e) => onChange('id_matiere', e.target.value)}>
        <option value="">— Choisir —</option>
        {matieres.map((m) => <option key={m.id} value={m.id}>{m.intitule} ({m.niveau} · S{m.semestre})</option>)}
      </Champ>
      <Champ label="Mot de passe" type="password" autoComplete="new-password" value={form.password}
              placeholder={edition ? 'Laisser vide pour conserver' : ''} erreur={erreurs.password}
              onChange={(e) => onChange('password', e.target.value)} />
      <div className="form-actions">
        <button type="submit"><Plus size={17} />{edition ? 'Enregistrer' : 'Ajouter'}</button>
        {edition && <button type="button" className="btn-secondary" onClick={onAnnuler}>Annuler</button>}
      </div>
    </form>
  );
}
