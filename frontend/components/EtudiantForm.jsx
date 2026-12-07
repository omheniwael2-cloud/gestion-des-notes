import { IdCard, Mail, Plus, Save, X } from 'lucide-react';
import { CLASSES } from '../config/constants.js';
import Champ from './Champ.jsx';

export default function EtudiantForm({ form, erreurs, enEdition, onChange, onSubmit, onCancel }) {
  return (
    <form onSubmit={onSubmit} className="form" noValidate>
      <Champ label="Nom" value={form.nom} erreur={erreurs.nom} onChange={(e) => onChange('nom', e.target.value)} />
      <Champ label="Prénom" value={form.prenom} erreur={erreurs.prenom} onChange={(e) => onChange('prenom', e.target.value)} />
      <Champ label="Classe" as="select" value={form.classe} erreur={erreurs.classe} onChange={(e) => onChange('classe', e.target.value)}>
        {CLASSES.map((c) => <option key={c}>{c}</option>)}
      </Champ>
      <Champ label="Email" icone={Mail} value={form.email} erreur={erreurs.email} onChange={(e) => onChange('email', e.target.value)} />
      <Champ label="N° CIN (8 chiffres)" icone={IdCard} value={form.cin} maxLength={8} inputMode="numeric"
             erreur={erreurs.cin} onChange={(e) => onChange('cin', e.target.value)} />
      <Champ label={enEdition ? 'Nouveau mot de passe (facultatif)' : 'Mot de passe'} type="password"
             autoComplete="new-password" value={form.password} erreur={erreurs.password}
             onChange={(e) => onChange('password', e.target.value)} />
      <div className="form-actions">
        <button type="submit">{enEdition ? <Save size={17} /> : <Plus size={17} />}{enEdition ? 'Enregistrer' : 'Ajouter'}</button>
        {enEdition && <button type="button" className="btn-secondary" onClick={onCancel}><X size={17} />Annuler</button>}
      </div>
    </form>
  );
}
