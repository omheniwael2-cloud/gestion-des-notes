import { CircleAlert } from 'lucide-react';

export default function Champ({ label, erreur, as = 'input', icone: Icone, action, htmlFor, children, className = '', ...props }) {
  const invalide = Boolean(erreur);
  const Balise = as;
  return (
    <label className={`champ ${className}`} htmlFor={htmlFor}>
      <span className="champ-label">{label}</span>
      {invalide && String(erreur).trim() !== '' && (
        <span className="champ-erreur" role="alert"><CircleAlert size={14} aria-hidden="true" />{erreur}</span>
      )}
      <span className={`champ-boite${Icone ? ' avec-icone' : ''}${action ? ' avec-action' : ''}`}>
        {Icone && <Icone size={17} className="champ-icone" aria-hidden="true" />}
        <Balise {...props} className={invalide ? 'invalide' : ''} aria-invalid={invalide}>{children}</Balise>
        {action}
      </span>
    </label>
  );
}
