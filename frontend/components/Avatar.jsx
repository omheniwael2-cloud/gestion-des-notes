import { nomAffiche } from '../config/constants.js';

// Pastille avec les initiales de l'utilisateur
export default function Avatar({ user, grand = false }) {
  const affiche = nomAffiche(user);
  const initiales = affiche === 'Admin'
    ? 'AD'
    : `${(user.prenom || '?')[0]}${(user.nom || '')[0] || ''}`.toUpperCase();
  return <span className={grand ? 'avatar grand' : 'avatar'} aria-hidden="true">{initiales}</span>;
}
