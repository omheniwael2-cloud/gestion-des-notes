import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import {
  ArrowRight, Award, BookOpen, CalendarX, FileSpreadsheet, FileText, GraduationCap,
} from 'lucide-react';
import { useAuth } from '../context/AuthContext.jsx';
import { usePreferences } from '../context/PreferencesContext.jsx';
import { formatClasse, nomAffiche } from '../config/constants.js';
import { statistiquesApi } from '../services/api.js';
import { GraphiqueBarres, GraphiqueEvolution } from '../components/GraphiquesStats.jsx';

export default function EspaceEtudiant() {
  const { user } = useAuth();
  const { t } = usePreferences();
  const [stats, setStats] = useState(null);
  const [chargement, setChargement] = useState(true);
  const [erreur, setErreur] = useState('');

  const nomComplet = nomAffiche(user) || 'Étudiant';
  const classe = user?.classe || '1SI';

  useEffect(() => {
    setChargement(true);
    statistiquesApi.globales()
      .then(setStats)
      .catch((e) => setErreur(e.message))
      .finally(() => setChargement(false));
  }, []);

  const moyGen = stats?.moyenne_generale;
  const matieres = stats?.moyennes_par_matiere || [];
  const evolution = (stats?.evolution_semestres || []).map((s) => ({
    label: `S${s.semestre}`,
    valeur: s.moyenne,
  }));
  const barresMatieres = matieres.slice(0, 10).map((m) => ({
    label: m.matiere,
    valeur: m.moyenne,
    sousLabel: `S${m.semestre} · Coef. ${m.coefficient}`,
  }));

  return (
    <section className="fond-campus">
      <div className="bandeau">
        <div>
          <small style={{ fontWeight: 700, letterSpacing: '0.08em', textTransform: 'uppercase', color: 'var(--primary)' }}>
            {t('etudiant.faculte')}
          </small>
          <h1 style={{ marginTop: '.25rem' }}>{t('etudiant.titre', { nom: nomComplet })}</h1>
          <p>{t('etudiant.sousTitre')}</p>
        </div>
        <span className="bandeau-badge">
          <GraduationCap size={18} />
          <span>{formatClasse(classe)} ({classe})</span>
        </span>
      </div>

      {erreur && <p className="erreur">{erreur}</p>}

      <div className="stats-grid">
        <div className="stat-card">
          <div className="stat-row">
            <span className="stat-icon-box"><Award size={20} /></span>
            <span className="stat-value">{moyGen !== null && moyGen !== undefined ? `${Number(moyGen).toFixed(2)}` : '–'}</span>
            <strong className="stat-label">{t('etudiant.moyenneGenerale')}</strong>
          </div>
          <p className="stat-subtext">
            {stats?.mention ? `Mention : ${stats.mention} (${stats.statut})` : t('etudiant.aucuneNoteDispo')}
          </p>
        </div>

        <Link to="/bulletins" className="stat-card lien-carte">
          <div className="stat-row">
            <span className="stat-icon-box"><FileSpreadsheet size={20} /></span>
            <span className="stat-value">{stats ? stats.bulletins_publies : '…'}</span>
            <strong className="stat-label">Bulletins publiés</strong>
          </div>
          <p className="stat-subtext">Consulter et télécharger en PDF A4</p>
        </Link>

        <Link to="/absences" className="stat-card lien-carte">
          <div className="stat-row">
            <span className="stat-icon-box"><CalendarX size={20} /></span>
            <span className="stat-value">{stats ? stats.absences.total : '…'}</span>
            <strong className="stat-label">Mes absences</strong>
          </div>
          <p className="stat-subtext">
            {stats ? `${stats.absences.total_heures} h · ${stats.absences.non_justifiees} non justifiée(s)` : 'Chargement…'}
          </p>
        </Link>
      </div>

      <div className="deux-colonnes">
        <div className="carte">
          <h2>Moyennes par matière</h2>
          {chargement ? <p className="vide">Chargement…</p> : <GraphiqueBarres items={barresMatieres} />}
        </div>

        <div className="carte">
          <h2>Évolution de mes résultats</h2>
          {chargement ? <p className="vide">Chargement…</p> : <GraphiqueEvolution points={evolution} />}
          <div style={{ marginTop: '1rem', display: 'flex', gap: '1rem', flexWrap: 'wrap' }}>
            <Link to="/espace/resultats" className="lien-ligne" style={{ flex: 1 }}>
              <FileText size={16} />
              <span>Relevé détaillé</span>
              <ArrowRight size={16} className="fin" />
            </Link>
            <Link to="/bulletins" className="lien-ligne" style={{ flex: 1 }}>
              <FileSpreadsheet size={16} />
              <span>Mes bulletins PDF</span>
              <ArrowRight size={16} className="fin" />
            </Link>
          </div>
        </div>
      </div>

      <div className="carte">
        <div className="carte-entete">
          <h2>{t('etudiant.detailNotes')}</h2>
          <Link to="/espace/resultats" className="btn-secondary" style={{ textDecoration: 'none', padding: '.45rem .85rem', borderRadius: 10, fontSize: '.85rem' }}>
            Vue imprimable <ArrowRight size={14} />
          </Link>
        </div>

        {!chargement && matieres.length === 0 ? (
          <p className="vide"><BookOpen size={18} style={{ verticalAlign: 'middle', marginRight: 6 }} />{t('etudiant.aucuneNoteDispo')}</p>
        ) : (
          <div className="table-wrap" style={{ boxShadow: 'none' }}>
            <table>
              <thead>
                <tr>
                  <th>{t('etudiant.matiere')}</th>
                  <th>Semestre</th>
                  <th>{t('etudiant.coeff')}</th>
                  <th>Évaluations</th>
                  <th>Moyenne</th>
                </tr>
              </thead>
              <tbody>
                {matieres.map((m) => (
                  <tr key={m.id_matiere}>
                    <td><strong>{m.matiere}</strong></td>
                    <td><span className="badge">S{m.semestre}</span></td>
                    <td>{m.coefficient}</td>
                    <td>{m.nb_notes} / 3</td>
                    <td>
                      <span className={m.moyenne >= 10 ? 'pastille ok' : 'pastille ko'}>
                        {Number(m.moyenne).toFixed(2)} / 20
                      </span>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>
    </section>
  );
}
