import { ArrowLeft } from 'lucide-react';
import { Link } from 'react-router-dom';
import { useAuth } from '../context/AuthContext.jsx';
import { usePreferences } from '../context/PreferencesContext.jsx';
import MoyenneCard from '../components/MoyenneCard.jsx';
import NotesDetail from '../components/NotesDetail.jsx';

// Page qui contient les tableaux de résultats (moyenne + détail des notes)
export default function ResultatsEtudiant() {
  const { user } = useAuth();
  const { t } = usePreferences();
  return (
    <section>
      <Link to="/espace" className="lien-retour">
        <ArrowLeft size={16} />
        {t('etudiant.retourEspace')}
      </Link>

      <div
        style={{
          backgroundColor: '#1e75d8',
          backgroundImage:
            "linear-gradient(135deg, rgba(18, 106, 206, 0.72) 0%, rgba(0, 114, 184, 0.58) 100%), url('/images/campus-graduation.jpg')",
          backgroundSize: 'cover',
          backgroundPosition: 'center',
          backgroundRepeat: 'no-repeat',
          borderRadius: '18px',
          padding: '24px',
          marginTop: '12px',
          display: 'flex',
          flexDirection: 'column',
          gap: '20px',
        }}
      >
        <MoyenneCard etudiant={user} />
        <div className="carte">
          <h2>{t('etudiant.detailMesNotes')}</h2>
          <NotesDetail etudiantId={user.id} />
        </div>
      </div>
    </section>
  );
}