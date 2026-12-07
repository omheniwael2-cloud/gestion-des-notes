import { useCallback, useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import {
  ArrowRight, Award, BookOpen, CalendarX, CheckCircle2, ClipboardList,
  FileSpreadsheet, GraduationCap, TrendingUp, Trophy, UserCog, Users,
} from 'lucide-react';
import { useAuth } from '../context/AuthContext.jsx';
import { usePreferences } from '../context/PreferencesContext.jsx';
import { CLASSES, formatClasse, nomAffiche } from '../config/constants.js';
import {
  enseignantsApi, etudiantsApi, matieresApi, statistiquesApi,
} from '../services/api.js';
import EnseignantsTable from '../components/EnseignantsTable.jsx';
import EtudiantsTable from '../components/EtudiantsTable.jsx';
import MoyenneCard from '../components/MoyenneCard.jsx';
import Modal from '../components/Modal.jsx';
import BarreTaux from '../components/BarreTaux.jsx';
import { ListeNotifications, useNotifications } from '../components/Notifications.jsx';
import {
  GraphiqueBarres, GraphiqueDonutReussite, GraphiqueEvolution,
} from '../components/GraphiquesStats.jsx';

function Stat({ icone: Icone, valeur, titre, texte, to }) {
  const contenu = (
    <>
      <div className="stat-row">
        <span className="stat-icon-box"><Icone size={20} strokeWidth={2} /></span>
        <span className="stat-value">{valeur}</span>
        <strong className="stat-label">{titre}</strong>
      </div>
      {texte && <p className="stat-subtext">{texte}</p>}
    </>
  );
  return to ? <Link to={to} className="stat-card lien-carte">{contenu}</Link> : <div className="stat-card">{contenu}</div>;
}

// ---------- Administrateur : statistiques avancées, graphiques, listes rapides & activité ----------
function TableauAdmin({ user }) {
  const { t } = usePreferences();
  const [vue, setVue] = useState('etudiants');
  const [etudiants, setEtudiants] = useState(null);
  const [enseignants, setEnseignants] = useState(null);
  const [matieres, setMatieres] = useState(null);
  const [stats, setStats] = useState(null);
  const [filtreClasse, setFiltreClasse] = useState('');
  const [filtreSemestre, setFiltreSemestre] = useState('');
  const [erreur, setErreur] = useState('');
  const { notifications } = useNotifications();

  useEffect(() => {
    Promise.all([etudiantsApi.liste(), enseignantsApi.liste(), matieresApi.liste()])
      .then(([e, p, m]) => { setEtudiants(e); setEnseignants(p); setMatieres(m); })
      .catch((e) => setErreur(e.message));
  }, []);

  useEffect(() => {
    statistiquesApi.globales({
      classe: filtreClasse || undefined,
      semestre: filtreSemestre || undefined,
    }).then(setStats).catch((e) => setErreur(e.message));
  }, [filtreClasse, filtreSemestre]);

  const nb = (liste) => (liste ? liste.length : '…');

  const barresClasses = (stats?.par_classe || []).map((c) => ({
    label: formatClasse(c.classe),
    valeur: c.moyenne_classe,
    sousLabel: `${c.effectif} étud. · ${c.taux_reussite ?? '–'}% réussite · ${c.nb_absences} abs.`,
    couleur: 'var(--primary)',
  }));

  const barresMatieres = (stats?.par_matiere || [])
    .filter((m) => m.moyenne !== null)
    .slice(0, 8)
    .map((m) => ({
      label: `${m.intitule} (${formatClasse(m.niveau)})`,
      valeur: m.moyenne,
      sousLabel: `S${m.semestre} · Coef. ${m.coefficient}`,
    }));

  const pointsSemestres = (stats?.evolution_semestres || []).map((s) => ({
    label: `S${s.semestre}`,
    valeur: s.moyenne,
  }));

  return (
    <section className="fond-campus">
      <div className="bandeau">
        <div>
          <h1>{t('admin.titre')}</h1>
          <p>{t('admin.bonjour', { nom: nomAffiche(user) })}</p>
        </div>
        <div className="actions" style={{ flexWrap: 'wrap' }}>
          <Link to="/bulletins" className="btn-secondary" style={{ textDecoration: 'none', padding: '.65rem 1rem', borderRadius: 12, fontWeight: 650, display: 'inline-flex', alignItems: 'center', gap: '.45rem' }}>
            <FileSpreadsheet size={17} />
            <span>{t('nav.bulletins')}</span>
          </Link>
          <Link to="/majors" className="btn-majors">
            <Trophy size={18} />
            <span>{t('admin.boutonMajors')}</span>
          </Link>
        </div>
      </div>
      {erreur && <p className="erreur">{erreur}</p>}

      <div className="stats-grid">
        <Stat icone={GraduationCap} valeur={nb(etudiants)} titre={t('admin.etudiants')} texte={t('admin.gererEtudiants')} to="/etudiants" />
        <Stat icone={UserCog} valeur={nb(enseignants)} titre={t('admin.enseignants')} texte={t('admin.gererEnseignants')} to="/enseignants" />
        <Stat icone={BookOpen} valeur={nb(matieres)} titre={t('admin.matieres')} texte={t('admin.gererMatieres')} to="/matieres" />
      </div>

      {stats && (
        <>
          <div className="carte" style={{ marginTop: 0 }}>
            <div className="carte-entete" style={{ flexWrap: 'wrap' }}>
              <h2 style={{ margin: 0 }}>Statistiques universitaires en temps réel</h2>
              <div className="actions" style={{ flexWrap: 'wrap' }}>
                <select aria-label="Filtrer statistiques par classe" value={filtreClasse} onChange={(e) => setFiltreClasse(e.target.value)} style={{ width: 'auto' }}>
                  <option value="">Toutes les classes</option>
                  {CLASSES.map((c) => <option key={c} value={c}>{formatClasse(c)}</option>)}
                </select>
                <select aria-label="Filtrer statistiques par semestre" value={filtreSemestre} onChange={(e) => setFiltreSemestre(e.target.value)} style={{ width: 'auto' }}>
                  <option value="">Tous les semestres</option>
                  {[1, 2, 3, 4, 5, 6].map((s) => <option key={s} value={s}>Semestre {s}</option>)}
                </select>
              </div>
            </div>

            <div className="grille compacte" style={{ marginTop: '1rem', marginBottom: 0 }}>
              <div className="tuile">
                <span>Classes actives</span>
                <strong>{stats.totaux.classes}</strong>
              </div>
              <div className="tuile">
                <span>Moyenne générale</span>
                <strong>{stats.reussite.moyenne_globale !== null ? `${stats.reussite.moyenne_globale} / 20` : '–'}</strong>
              </div>
              <div className="tuile ok">
                <span>Taux de réussite</span>
                <strong>{stats.reussite.taux_reussite !== null ? `${stats.reussite.taux_reussite}%` : '–'}</strong>
              </div>
              <div className="tuile">
                <span>Absences enregistrées</span>
                <strong>{stats.absences.total} ({stats.absences.total_heures}h)</strong>
              </div>
            </div>
          </div>

          <div className="deux-colonnes">
            <div className="carte">
              <h2>Moyennes par classe (SI1 · SI2 · SI3)</h2>
              <GraphiqueBarres items={barresClasses} />
            </div>
            <div className="carte">
              <h2>Réussite académique (Admis / Ajournés)</h2>
              <GraphiqueDonutReussite
                admis={stats.reussite.admis}
                ajournes={stats.reussite.ajournes}
                taux={stats.reussite.taux_reussite}
              />
            </div>
            <div className="carte">
              <h2>Évolution entre semestres (S1–S6)</h2>
              <GraphiqueEvolution points={pointsSemestres} />
            </div>
            <div className="carte">
              <h2>Aperçu des moyennes par matière</h2>
              <GraphiqueBarres items={barresMatieres} />
            </div>
          </div>
        </>
      )}

      <div className="tableau-grille">
        <div>
          <div className="onglets" role="tablist" aria-label="Choisir la liste à afficher">
            <button type="button" role="tab" aria-selected={vue === 'etudiants'} className={vue === 'etudiants' ? 'onglet actif' : 'onglet'}
                    onClick={() => setVue('etudiants')}><GraduationCap size={17} />{t('admin.etudiants')}</button>
            <button type="button" role="tab" aria-selected={vue === 'enseignants'} className={vue === 'enseignants' ? 'onglet actif' : 'onglet'}
                    onClick={() => setVue('enseignants')}><Users size={17} />{t('admin.enseignants')}</button>
          </div>
          {vue === 'etudiants' ? (
            <>
              <EtudiantsTable etudiants={(etudiants || []).slice(0, 8)} admin={false} sansActions />
              <Link to="/etudiants" className="voir-tout">{t('admin.voirEtudiants')} <ArrowRight size={16} /></Link>
            </>
          ) : (
            <>
              <EnseignantsTable enseignants={enseignants || []} compact />
              <Link to="/enseignants" className="voir-tout">{t('admin.voirEnseignants')} <ArrowRight size={16} /></Link>
            </>
          )}
        </div>
        <aside className="carte">
          <h2>{t('admin.activiteRecente')}</h2>
          <ListeNotifications notifications={notifications.slice(0, 6)} />
        </aside>
      </div>
    </section>
  );
}

// ---------- Enseignant : ses matières, statistiques & absences ----------
function TableauEnseignant({ user }) {
  const { t } = usePreferences();
  const matiere = user.matiere;
  const [etudiants, setEtudiants] = useState(null);
  const [stats, setStats] = useState(null);
  const [erreur, setErreur] = useState('');
  const [selection, setSelection] = useState(null);
  const fermer = useCallback(() => setSelection(null), []);

  useEffect(() => {
    etudiantsApi.liste().then(setEtudiants).catch((e) => setErreur(e.message));
    statistiquesApi.globales().then(setStats).catch(() => {});
  }, []);

  if (!matiere) {
    return (
      <section className="fond-campus">
        <h1>{t('enseignant.titre')}</h1>
        <p className="vide">{t('enseignant.aucuneMatiere')}</p>
      </section>
    );
  }

  const liste = etudiants || [];
  const avecMoyenne = liste.filter((e) => e.moyenne_matiere !== null && e.moyenne_matiere !== undefined);
  const moyenne = avecMoyenne.length ? avecMoyenne.reduce((s, e) => s + e.moyenne_matiere, 0) / avecMoyenne.length : null;
  const meilleure = avecMoyenne.length ? Math.max(...avecMoyenne.map((e) => e.moyenne_matiere)) : null;
  const plusFaible = avecMoyenne.length ? Math.min(...avecMoyenne.map((e) => e.moyenne_matiere)) : null;
  const saisies = liste.reduce((s, e) => s + (e.nb_notes || 0), 0);
  const attendues = liste.length * 3;
  const taux = attendues ? Math.round((saisies * 1000) / attendues) / 10 : null;

  const evalBarres = (stats?.evolution_evaluations || []).map((ev) => ({
    label: ev.type,
    valeur: ev.moyenne,
    sousLabel: `${ev.nb} note(s)`,
  }));

  return (
    <section className="fond-campus">
      <div className="bandeau">
        <div>
          <h1>{t('enseignant.titre')}</h1>
          <p>{t('enseignant.bonjour', { nom: nomAffiche(user) })}</p>
        </div>
        <span className="bandeau-badge"><BookOpen size={18} />{matiere.intitule} · {matiere.niveau} · S{matiere.semestre}</span>
      </div>
      {erreur && <p className="erreur">{erreur}</p>}

      <div className="stats-grid">
        <Stat
          icone={GraduationCap}
          valeur={etudiants ? etudiants.length : '…'}
          titre={t('enseignant.etudiantsNiveau', { niveau: matiere.niveau })}
          texte={t('enseignant.inscritsNiveau')}
        />
        <Stat
          icone={TrendingUp}
          valeur={moyenne === null ? '–' : moyenne.toFixed(2)}
          titre={t('enseignant.moyenneMatiere')}
          texte={meilleure === null
            ? t('enseignant.pasEncoreNotes')
            : `${t('enseignant.meilleureMoyenne', { val: meilleure.toFixed(2) })} · Min : ${plusFaible.toFixed(2)}`}
        />
        <div className="stat-card">
          <div className="stat-row">
            <span className="stat-icon-box"><ClipboardList size={20} strokeWidth={2} /></span>
            <span className="stat-value">{taux === null ? '–' : `${taux}%`}</span>
            <strong className="stat-label">{t('enseignant.notesSaisies')}</strong>
          </div>
          <BarreTaux valeur={taux} detail={attendues ? t('enseignant.notesCompteur', { saisies, attendues }) : null} />
        </div>
      </div>

      {stats && (
        <div className="deux-colonnes">
          <div className="carte">
            <h2>Moyennes par type d’évaluation</h2>
            <GraphiqueBarres items={evalBarres} />
          </div>
          <div className="carte">
            <h2>Absences dans vos classes</h2>
            <div className="tuiles" style={{ marginBottom: 0 }}>
              <div className="tuile"><span>Total absences</span><strong>{stats.absences.total}</strong></div>
              <div className="tuile"><span>Heures cumulées</span><strong>{stats.absences.total_heures} h</strong></div>
              <div className="tuile ko"><span>Non justifiées</span><strong>{stats.absences.non_justifiees}</strong></div>
            </div>
            <Link to="/absences" className="lien-ligne" style={{ marginTop: '1rem' }}>
              <CalendarX size={16} />
              <span>Gérer les absences de mes séances</span>
              <ArrowRight size={16} className="fin" />
            </Link>
          </div>
        </div>
      )}

      <Link to="/notes" className="voir-tout">{t('enseignant.saisirNotes')} <ArrowRight size={16} /></Link>

      <h2 className="titre-section">{t('enseignant.moyennesEn', { matiere: matiere.intitule })}</h2>
      <EtudiantsTable etudiants={etudiants || []} matiere={matiere} onMoyenne={setSelection} />
      {selection && (
        <Modal onFermer={fermer}><MoyenneCard etudiant={selection} onFermer={fermer} /></Modal>
      )}
    </section>
  );
}

// Page d'accueil de l'enseignant et de l'administrateur
export default function Tableau() {
  const { user } = useAuth();
  return user.role === 'admin' ? <TableauAdmin user={user} /> : <TableauEnseignant user={user} />;
}
