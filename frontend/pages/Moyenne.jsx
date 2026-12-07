import { useCallback, useEffect, useMemo, useState } from 'react';
import { Award, BarChart3, CheckCircle2, Eye, GraduationCap, Search } from 'lucide-react';
import { useAuth } from '../context/AuthContext.jsx';
import { usePreferences } from '../context/PreferencesContext.jsx';
import { moyennesApi } from '../services/api.js';
import { CLASSES } from '../config/constants.js';
import MoyenneCard from '../components/MoyenneCard.jsx';
import NotesDetail from '../components/NotesDetail.jsx';
import Modal from '../components/Modal.jsx';
import Avatar from '../components/Avatar.jsx';

function Stat({ icone: Icone, valeur, titre, texte }) {
  return (
    <div className="carte stat compact">
      <span className="stat-icone"><Icone size={20} /></span>
      <div>
        <span className="nombre">{valeur}</span>
        <strong>{titre}</strong>
        <span className="stat-texte">{texte}</span>
      </div>
    </div>
  );
}

// Classement des moyennes. Administrateur : moyenne générale pondérée ; enseignant : moyenne de sa matière uniquement.
export default function Moyenne() {
  const { user } = useAuth();
  const { t } = usePreferences();
  const admin = user.role === 'admin';
  const [data, setData] = useState(null);
  const [erreur, setErreur] = useState('');
  const [q, setQ] = useState('');
  const [classe, setClasse] = useState('');
  const [selection, setSelection] = useState(null);
  const fermer = useCallback(() => setSelection(null), []);

  useEffect(() => { moyennesApi.liste().then(setData).catch((e) => setErreur(e.message)); }, []);

  // Classement : meilleure moyenne en premier, étudiants sans note à la fin
  const classement = useMemo(() => {
    const liste = (data ? data.etudiants : []).filter((e) => (!classe || e.classe === classe)
      && (!q.trim() || `${e.prenom} ${e.nom}`.toLowerCase().includes(q.trim().toLowerCase())));
    return liste.sort((a, b) => (b.moyenne ?? -1) - (a.moyenne ?? -1));
  }, [data, q, classe]);

  if (!admin && !user.matiere) {
    return <section className="fond-campus"><h1>{t('page.moyennes')}</h1><p className="vide">{t('enseignant.aucuneMatiere')}</p></section>;
  }

  const tous = data ? data.etudiants : [];
  const notes = tous.filter((e) => e.moyenne !== null);
  const moyenneGenerale = notes.length ? notes.reduce((s, e) => s + e.moyenne, 0) / notes.length : null;
  const meilleur = notes.length ? notes.reduce((m, e) => (e.moyenne > m.moyenne ? e : m)) : null;
  const admis = notes.filter((e) => e.statut === 'admis').length;
  const portee = admin ? 'générale' : `en ${user.matiere.intitule}`;

  return (
    <section className="fond-campus">
      <div className="bandeau">
        <div>
          <h1>{t('page.moyennes')}</h1>
          <p>{admin ? 'Classement des étudiants par moyenne générale pondérée.'
            : `Classement des étudiants de ${user.matiere.niveau} par moyenne en ${user.matiere.intitule}. Vous ne voyez que votre matière.`}</p>
        </div>
        {!admin && <span className="bandeau-badge"><BarChart3 size={18} />{user.matiere.intitule}</span>}
      </div>
      {erreur && <p className="erreur">{erreur}</p>}

      <div className="grille compacte">
        <Stat icone={GraduationCap} valeur={data ? `${notes.length}/${tous.length}` : '…'} titre="Étudiants évalués" texte="Avec au moins une note" />
        <Stat icone={BarChart3} valeur={moyenneGenerale === null ? '–' : moyenneGenerale.toFixed(2)} titre={`Moyenne ${portee}`} texte="Moyenne des étudiants évalués" />
        <Stat icone={Award} valeur={meilleur ? meilleur.moyenne.toFixed(2) : '–'} titre="Meilleure moyenne" texte={meilleur ? `${meilleur.prenom} ${meilleur.nom}` : 'Pas encore de notes'} />
        <Stat icone={CheckCircle2} valeur={notes.length ? `${admis}/${notes.length}` : '–'} titre="Moyenne ≥ 10" texte="Étudiants au-dessus du seuil" />
      </div>

      <div className="recherche">
        <span className="recherche-champ">
          <Search size={17} />
          <input type="search" placeholder="Rechercher un étudiant…" value={q} onChange={(e) => setQ(e.target.value)} />
        </span>
        {admin && (
          <select value={classe} onChange={(e) => setClasse(e.target.value)} aria-label="Filtrer par classe">
            <option value="">Toutes les classes</option>
            {CLASSES.map((c) => <option key={c}>{c}</option>)}
          </select>
        )}
      </div>

      <div className="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Rang</th><th>Étudiant</th><th>Classe</th><th>Moyenne {portee}</th>
              {admin && <th>Mention</th>}<th>Statut</th><th className="col-actions">Relevé</th>
            </tr>
          </thead>
          <tbody>
            {classement.map((e, i) => (
              <tr key={e.id}>
                <td>{e.moyenne === null ? <span className="muet">–</span> : <span className={i < 3 ? 'rang top' : 'rang'}>{i + 1}</span>}</td>
                <td><div className="personne"><Avatar user={e} /><strong>{e.prenom} {e.nom}</strong></div></td>
                <td><span className="badge">{e.classe}</span></td>
                <td className="col-taux">
                  {e.moyenne === null ? <span className="muet">Pas de note</span> : (
                    <div className="taux">
                      <div className="taux-ligne"><strong>{e.moyenne.toFixed(2)}</strong><span>/ 20</span></div>
                      <div className="taux-barre"><div className={e.moyenne >= 10 ? 'taux-rempli' : 'taux-rempli bas'} style={{ width: `${e.moyenne * 5}%` }} /></div>
                    </div>
                  )}
                </td>
                {admin && <td style={{ textTransform: 'capitalize' }}>{e.mention || <span className="muet">–</span>}</td>}
                <td>{e.statut ? <span className={e.statut === 'admis' ? 'pastille ok' : 'pastille ko'}>{e.statut}</span> : <span className="muet">–</span>}</td>
                <td>
                  <div className="actions">
                    <button type="button" className="btn-icone" title="Voir le relevé" aria-label={`Voir le relevé de ${e.prenom} ${e.nom}`}
                            onClick={() => setSelection(e)}><Eye size={17} /></button>
                  </div>
                </td>
              </tr>
            ))}
            {data && classement.length === 0 && <tr><td colSpan="7" className="vide">Aucun étudiant.</td></tr>}
            {!data && !erreur && <tr><td colSpan="7" className="vide">Chargement…</td></tr>}
          </tbody>
        </table>
      </div>

      {selection && (
        <Modal onFermer={fermer}>
          <MoyenneCard etudiant={selection} onFermer={fermer} />
          <h2 className="titre-section">Détail des notes</h2>
          <NotesDetail etudiantId={selection.id} />
        </Modal>
      )}
    </section>
  );
}