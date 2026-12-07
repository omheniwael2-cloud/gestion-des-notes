import { useCallback, useEffect, useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import {
  ArrowLeft, ArrowRight, Award, Eye, GraduationCap, Medal, RefreshCw, Trophy, Users,
} from 'lucide-react';
import { moyennesApi } from '../services/api.js';
import { CLASSES, formatClasse } from '../config/constants.js';
import { usePreferences } from '../context/PreferencesContext.jsx';
import Avatar from '../components/Avatar.jsx';
import Modal from '../components/Modal.jsx';
import MoyenneCard from '../components/MoyenneCard.jsx';
import NotesDetail from '../components/NotesDetail.jsx';

// Calcule les majors (1er ou ex æquo) par niveau à partir des moyennes réelles retournées par le backend
function calculerMajorsParNiveau(etudiants) {
  return CLASSES.map((codeClasse) => {
    const niveauLabel = formatClasse(codeClasse);
    const inscrits = etudiants.filter((e) => e.classe === codeClasse);
    const evalues = inscrits
      .filter((e) => typeof e.moyenne === 'number' && !Number.isNaN(e.moyenne))
      .sort((a, b) => b.moyenne - a.moyenne || a.id - b.id);

    if (inscrits.length === 0) {
      return { codeClasse, niveauLabel, inscrits, evalues, majors: [], meilleureMoyenne: null, etat: 'aucun_etudiant' };
    }
    if (evalues.length === 0) {
      return { codeClasse, niveauLabel, inscrits, evalues, majors: [], meilleureMoyenne: null, etat: 'aucune_moyenne' };
    }

    const meilleureMoyenne = evalues[0].moyenne;
    const majors = evalues.filter((e) => e.moyenne === meilleureMoyenne);
    return { codeClasse, niveauLabel, inscrits, evalues, majors, meilleureMoyenne, etat: 'ok' };
  });
}

export default function Majors() {
  const { t } = usePreferences();
  const [data, setData] = useState(null);
  const [chargement, setChargement] = useState(true);
  const [erreur, setErreur] = useState('');
  const [selection, setSelection] = useState(null);
  const fermerModal = useCallback(() => setSelection(null), []);

  const charger = useCallback(() => {
    setChargement(true);
    setErreur('');
    moyennesApi.liste()
      .then(setData)
      .catch((e) => setErreur(e.message))
      .finally(() => setChargement(false));
  }, []);

  useEffect(() => {
    charger();
  }, [charger]);

  const tous = data?.etudiants || [];
  const promotions = useMemo(() => calculerMajorsParNiveau(tous), [tous]);
  const niveauxAvecMajor = promotions.filter((p) => p.etat === 'ok').length;
  const totalEvalues = promotions.reduce((s, p) => s + p.evalues.length, 0);
  const meilleureGlobale = useMemo(() => {
    const maxParNiveau = promotions.map((p) => p.meilleureMoyenne).filter((m) => m !== null);
    return maxParNiveau.length ? Math.max(...maxParNiveau) : null;
  }, [promotions]);

  return (
    <section className="fond-campus">
      <Link to="/admin" className="lien-retour">
        <ArrowLeft size={16} />
        {t('majors.retour')}
      </Link>

      <div className="bandeau">
        <div>
          <h1>{t('majors.titre')}</h1>
          <p>{t('majors.sousTitre')}</p>
        </div>
        <div className="majors-bandeau-actions">
          <button type="button" className="btn-secondary" onClick={charger} disabled={chargement}>
            <RefreshCw size={16} className={chargement ? 'icone-spin' : ''} />
            <span>{t('majors.actualiser')}</span>
          </button>
          <Link to="/moyenne" className="btn-majors-lien">
            <span>{t('majors.voirClassement')}</span>
            <ArrowRight size={16} />
          </Link>
        </div>
      </div>

      {erreur && <p className="erreur">{erreur}</p>}

      <div className="stats-grid">
        <div className="stat-card">
          <div className="stat-row">
            <span className="stat-icon-box"><Trophy size={20} strokeWidth={2} /></span>
            <span className="stat-value">{data ? `${niveauxAvecMajor}/${CLASSES.length}` : '…'}</span>
            <strong className="stat-label">{t('majors.niveauxCouverts')}</strong>
          </div>
          <p className="stat-subtext">SI1 · SI2 · SI3</p>
        </div>
        <div className="stat-card">
          <div className="stat-row">
            <span className="stat-icon-box"><Users size={20} strokeWidth={2} /></span>
            <span className="stat-value">{data ? `${totalEvalues}/${tous.length}` : '…'}</span>
            <strong className="stat-label">{t('majors.etudiantsEvalues')}</strong>
          </div>
          <p className="stat-subtext">{t('admin.etudiants')}</p>
        </div>
        <div className="stat-card">
          <div className="stat-row">
            <span className="stat-icon-box"><Award size={20} strokeWidth={2} /></span>
            <span className="stat-value">{meilleureGlobale === null ? '–' : `${meilleureGlobale.toFixed(2)}`}</span>
            <strong className="stat-label">{t('majors.meilleureGlobale')}</strong>
          </div>
          <p className="stat-subtext">/ 20</p>
        </div>
      </div>

      {!data && !erreur ? (
        <div className="carte">
          <p className="vide">{t('majors.chargement')}</p>
        </div>
      ) : (
        <div className="majors-niveaux">
          {promotions.map((promo) => {
            const exAequo = promo.majors.length > 1;
            return (
              <section key={promo.codeClasse} className="carte major-niveau-carte" aria-labelledby={`titre-${promo.codeClasse}`}>
                <div className="major-niveau-entete">
                  <div className="major-niveau-titre">
                    <span className="major-niveau-badge">{promo.niveauLabel}</span>
                    <div>
                      <h2 id={`titre-${promo.codeClasse}`}>
                        {t('majors.promotion', { niveau: promo.niveauLabel })}
                      </h2>
                      <small>
                        {t('majors.niveauEvalues', { evalues: promo.evalues.length, total: promo.inscrits.length })}
                      </small>
                    </div>
                  </div>
                  {promo.meilleureMoyenne !== null && (
                    <div className="major-score-pill">
                      <Medal size={17} />
                      <span>{promo.meilleureMoyenne.toFixed(2)} / 20</span>
                    </div>
                  )}
                </div>

                {promo.etat === 'aucun_etudiant' && (
                  <p className="major-etat-vide">
                    <GraduationCap size={18} />
                    <span>{t('majors.aucunEtudiant', { niveau: promo.niveauLabel })}</span>
                  </p>
                )}

                {promo.etat === 'aucune_moyenne' && (
                  <p className="major-etat-vide">
                    <GraduationCap size={18} />
                    <span>{t('majors.aucuneMoyenne', { niveau: promo.niveauLabel, total: promo.inscrits.length })}</span>
                  </p>
                )}

                {promo.etat === 'ok' && (
                  <>
                    {exAequo && (
                      <p className="major-exaequo-note">
                        {t('majors.exAequoNote', { count: promo.majors.length })}
                      </p>
                    )}
                    <div className="majors-cartes">
                      {promo.majors.map((etudiant) => (
                        <article key={etudiant.id} className="major-etudiant-carte">
                          <div className="major-etudiant-haut">
                            <div className="personne">
                              <Avatar user={etudiant} />
                              <div>
                                <h3>{etudiant.prenom} {etudiant.nom}</h3>
                                <span className="badge">{formatClasse(etudiant.classe)}</span>
                              </div>
                            </div>
                            <span className="major-rang-badge">
                              <Trophy size={14} />
                              {exAequo
                                ? t('majors.rangExAequo', { total: promo.evalues.length })
                                : t('majors.rangPremier', { total: promo.evalues.length })}
                            </span>
                          </div>

                          <dl className="major-details">
                            <div>
                              <dt>{t('majors.meilleureMoyenne')}</dt>
                              <dd className="major-moyenne-val">{etudiant.moyenne.toFixed(2)} / 20</dd>
                            </div>
                            <div>
                              <dt>{t('majors.classe')}</dt>
                              <dd>{formatClasse(etudiant.classe)}</dd>
                            </div>
                            <div>
                              <dt>{t('majors.mention')}</dt>
                              <dd style={{ textTransform: 'capitalize' }}>{etudiant.mention || '–'}</dd>
                            </div>
                            <div>
                              <dt>{t('majors.statut')}</dt>
                              <dd>
                                {etudiant.statut ? (
                                  <span className={etudiant.statut === 'admis' ? 'pastille ok' : 'pastille ko'}>
                                    {etudiant.statut}
                                  </span>
                                ) : '–'}
                              </dd>
                            </div>
                          </dl>

                          <div className="major-etudiant-pied">
                            <button
                              type="button"
                              className="btn-secondary"
                              onClick={() => setSelection(etudiant)}
                            >
                              <Eye size={16} />
                              <span>{t('majors.voirReleve')}</span>
                            </button>
                          </div>
                        </article>
                      ))}
                    </div>
                  </>
                )}
              </section>
            );
          })}
        </div>
      )}

      {selection && (
        <Modal onFermer={fermerModal}>
          <MoyenneCard etudiant={selection} onFermer={fermerModal} />
          <h2 className="titre-section">{t('majors.detailNotes')}</h2>
          <NotesDetail etudiantId={selection.id} />
        </Modal>
      )}
    </section>
  );
}
