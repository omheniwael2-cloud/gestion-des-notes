import { Navigate, Route, Routes } from 'react-router-dom';

import { useAuth } from '../context/AuthContext.jsx';
import { ACCUEIL } from '../config/constants.js';

import Layout from '../components/Layout.jsx';
import RouteProtegee from '../components/RouteProtegee.jsx';

import Accueil from '../pages/Accueil.jsx';
import Login from '../pages/Login.jsx';
import Register from '../pages/Register.jsx';
import MotDePasseOublie from '../pages/MotDePasseOublie.jsx';
import Profil from '../pages/Profil.jsx';
import Parametres from '../pages/Parametres.jsx';
import EspaceEtudiant from '../pages/EspaceEtudiant.jsx';
import ResultatsEtudiant from '../pages/ResultatsEtudiant.jsx';
import Tableau from '../pages/Tableau.jsx';
import Etudiants from '../pages/Etudiants.jsx';
import Matieres from '../pages/Matieres.jsx';
import Enseignants from '../pages/Enseignants.jsx';
import Notes from '../pages/Notes.jsx';
import Moyenne from '../pages/Moyenne.jsx';
import Majors from '../pages/Majors.jsx';
import Bulletins from '../pages/Bulletins.jsx';
import Absences from '../pages/Absences.jsx';
import Academique from '../pages/Academique.jsx';
import NotificationsPage from '../pages/NotificationsPage.jsx';
import Securite from '../pages/Securite.jsx';

const protege = (roles, page) => (
  <RouteProtegee roles={roles}>
    {page}
  </RouteProtegee>
);

const PERSONNEL = ['admin', 'enseignant'];
const TOUS = ['admin', 'enseignant', 'etudiant'];

function AccueilPublicRoute() {
  const { user } = useAuth();
  if (user) {
    return <Navigate to={ACCUEIL[user.role] || '/'} replace />;
  }
  return <Accueil />;
}

export default function App() {
  const { user } = useAuth();

  const routes = (
    <Routes>
      <Route path="/" element={<AccueilPublicRoute />} />

      <Route path="/login" element={<Login />} />
      <Route path="/inscription" element={<Register />} />
      <Route path="/mot-de-passe-oublie" element={<MotDePasseOublie />} />

      <Route path="/profil" element={protege(TOUS, <Profil />)} />
      <Route path="/parametres" element={protege(TOUS, <Parametres />)} />

      <Route path="/espace" element={protege(['etudiant'], <EspaceEtudiant />)} />
      <Route path="/espace/resultats" element={protege(['etudiant'], <ResultatsEtudiant />)} />

      <Route path="/enseignant" element={protege(['enseignant'], <Tableau />)} />
      <Route path="/admin" element={protege(['admin'], <Tableau />)} />

      <Route path="/etudiants" element={protege(PERSONNEL, <Etudiants />)} />
      <Route path="/matieres" element={protege(PERSONNEL, <Matieres />)} />
      <Route path="/enseignants" element={protege(['admin'], <Enseignants />)} />
      <Route path="/notes" element={protege(PERSONNEL, <Notes />)} />
      <Route path="/moyenne" element={protege(PERSONNEL, <Moyenne />)} />
      <Route path="/majors" element={protege(['admin'], <Majors />)} />
      <Route path="/bulletins" element={protege(['admin', 'etudiant'], <Bulletins />)} />
      <Route path="/absences" element={protege(TOUS, <Absences />)} />
      <Route path="/academique" element={protege(['admin'], <Academique />)} />
      <Route path="/notifications" element={protege(TOUS, <NotificationsPage />)} />
      <Route path="/securite" element={protege(['admin'], <Securite />)} />

      <Route path="*" element={<p>Page introuvable.</p>} />
    </Routes>
  );

  return user ? <Layout>{routes}</Layout> : routes;
}
