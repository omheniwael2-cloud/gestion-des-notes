import { Navigate } from 'react-router-dom';
import { useAuth } from '../context/AuthContext.jsx';
import { ACCUEIL } from '../config/constants.js';

// Laisse passer uniquement les rôles autorisés
export default function RouteProtegee({ roles, children }) {
  const { user, chargement } = useAuth();
  if (chargement) return <p>Chargement…</p>;
  if (!user) return <Navigate to="/login" replace />;
  if (!roles.includes(user.role)) return <Navigate to={ACCUEIL[user.role]} replace />;
  return children;
}
