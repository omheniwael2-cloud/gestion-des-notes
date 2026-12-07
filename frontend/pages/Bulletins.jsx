import { useCallback, useEffect, useMemo, useState } from 'react';
import {
  AlertTriangle, CheckCircle2, Download, Eye, FileCheck2, FileText,
  Layers, RefreshCw, Send, Undo2,
} from 'lucide-react';
import { useAuth } from '../context/AuthContext.jsx';
import { academiqueApi, bulletinsApi, etudiantsApi, telechargerBase64 } from '../services/api.js';
import { CLASSES, SEMESTRES, formatClasse } from '../config/constants.js';
import Message from '../components/Message.jsx';
import Modal from '../components/Modal.jsx';
import BulletinApercu from '../components/BulletinApercu.jsx';

const STATUT_BADGE = {
  publie: ['Publié', 'ok'],
  brouillon: ['Brouillon', ''],
  archive: ['Archivé', ''],
};

function BulletinsAdmin() {
  const [annees, setAnnees] = useState([]);
  const [etudiants, setEtudiants] = useState([]);
  const [bulletins, setBulletins] = useState([]);
  const [anneeId, setAnneeId] = useState('');
  const [classe, setClasse] = useState('1SI');
  const [semestre, setSemestre] = useState(2);
  const [idEtudiant, setIdEtudiant] = useState('');
  const [filtreStatut, setFiltreStatut] = useState('');
  const [chargement, setChargement] = useState(false);
  const [exportId, setExportId] = useState(null);
  const [erreur, setErreur] = useState('');
  const [succes, setSucces] = useState('');
  const [apercu, setApercu] = useState(null);

  const chargerReferentiels = useCallback(async () => {
    try {
      const [ans, etus] = await Promise.all([academiqueApi.annees(), etudiantsApi.liste()]);
      setAnnees(ans || []);
      setEtudiants(etus || []);
      const courante = (ans || []).find((a) => a.est_courante) || (ans || [])[0];
      if (courante) setAnneeId(String(courante.id));
    } catch (e) {
      setErreur(e.message);
    }
  }, []);

  const chargerBulletins = useCallback(async () => {
    setChargement(true);
    try {
      const liste = await bulletinsApi.liste({
        annee_id: anneeId || undefined,
        classe: classe || undefined,
        semestre: semestre || undefined,
        statut: filtreStatut || undefined,
      });
      setBulletins(Array.isArray(liste) ? liste : []);
    } catch (e) {
      setErreur(e.message);
    } finally {
      setChargement(false);
    }
  }, [anneeId, classe, semestre, filtreStatut]);

  useEffect(() => { chargerReferentiels(); }, [chargerReferentiels]);
  useEffect(() => { if (anneeId) chargerBulletins(); }, [anneeId, chargerBulletins]);

  const etudiantsClasse = useMemo(
    () => etudiants.filter((e) => e.classe === classe),
    [etudiants, classe],
  );

  useEffect(() => {
    const sems = SEMESTRES[classe] || [1, 2];
    if (!sems.includes(Number(semestre))) {
      setSemestre(sems[0]);
    }
    setIdEtudiant('');
  }, [classe]);

  async function previsualiserIndividuel() {
    if (!idEtudiant) { setErreur('Sélectionnez un étudiant pour l’aperçu.'); return; }
    setErreur(''); setSucces('');
    try {
      const res = await bulletinsApi.apercu({ id_etudiant: idEtudiant, semestre, annee_id: anneeId });
      setApercu(res);
    } catch (e) { setErreur(e.message); }
  }

  async function genererIndividuel() {
    if (!idEtudiant) { setErreur('Sélectionnez un étudiant à générer.'); return; }
    setErreur(''); setSucces('');
    try {
      const res = await bulletinsApi.generer({ id_etudiant: idEtudiant, semestre, annee_id: anneeId });
      setSucces(`Bulletin généré (v${res.version}) pour ${res.etudiant_nom}.`);
      setApercu(res);
      chargerBulletins();
    } catch (e) { setErreur(e.message); }
  }

  async function genererClasse() {
    setErreur(''); setSucces('');
    try {
      const res = await bulletinsApi.genererClasse({ classe, semestre, annee_id: anneeId });
      setSucces(`${res.total} bulletin(s) généré(s) pour ${formatClasse(classe)} S${semestre} (${res.complets} complet(s), ${res.incomplets} incomplet(s)).`);
      chargerBulletins();
    } catch (e) { setErreur(e.message); }
  }

  async function publierClasse() {
    if (!window.confirm(`Publier les bulletins complets de ${formatClasse(classe)} S${semestre} ? Les étudiants concernés seront notifiés.`)) return;
    setErreur(''); setSucces('');
    try {
      const res = await bulletinsApi.publierClasse({ classe, semestre, annee_id: anneeId });
      setSucces(`Publication collective : ${res.publies} publié(s), ${res.deja_publies} déjà publié(s), ${res.ignores_incomplets} ignoré(s) car incomplet(s).`);
      chargerBulletins();
    } catch (e) { setErreur(e.message); }
  }

  async function ouvrirDetail(id) {
    setErreur('');
    try {
      const res = await bulletinsApi.detail(id);
      setApercu(res);
    } catch (e) { setErreur(e.message); }
  }

  async function basculerPublication(b) {
    setErreur(''); setSucces('');
    try {
      const publier = b.statut_publication !== 'publie';
      if (publier) await bulletinsApi.publier(b.id);
      else await bulletinsApi.depublier(b.id);
      setSucces(publier ? `Bulletin de ${b.etudiant_nom} publié.` : `Bulletin de ${b.etudiant_nom} repassé en brouillon.`);
      chargerBulletins();
    } catch (e) { setErreur(e.message); }
  }

  async function actualiserVersion(b) {
    setErreur(''); setSucces('');
    try {
      const res = await bulletinsApi.generer({ id_etudiant: b.id_etudiant, semestre: b.semestre, annee_id: b.annee_id });
      setSucces(`Nouvelle version v${res.version} générée pour ${b.etudiant_nom}.`);
      chargerBulletins();
    } catch (e) { setErreur(e.message); }
  }

  async function telechargerPdf(id) {
    setExportId(id);
    setErreur('');
    try {
      const res = await bulletinsApi.pdf(id);
      telechargerBase64(res.filename, res.mime, res.base64);
    } catch (e) { setErreur(e.message); }
    finally { setExportId(null); }
  }

  return (
    <section className="fond-campus">
      <div className="bandeau">
        <div>
          <h1>Gestion des bulletins</h1>
          <p>Générez, prévisualisez, publiez et archivez les bulletins universitaires officiels (A4 PDF) à partir des notes réelles.</p>
        </div>
      </div>

      <Message erreur={erreur} succes={succes} />

      <div className="carte">
        <h2>Paramètres de génération</h2>
        <div className="form" style={{ margin: 0, padding: 0, border: 0, boxShadow: 'none', background: 'transparent' }}>
          <label className="champ">
            <span className="champ-label">Année universitaire</span>
            <select value={anneeId} onChange={(e) => setAnneeId(e.target.value)}>
              {annees.map((a) => (
                <option key={a.id} value={a.id}>
                  {a.libelle}{a.est_courante ? ' (courante)' : ''}
                </option>
              ))}
            </select>
          </label>

          <label className="champ">
            <span className="champ-label">Classe</span>
            <select value={classe} onChange={(e) => setClasse(e.target.value)}>
              {CLASSES.map((c) => <option key={c} value={c}>{formatClasse(c)} ({c})</option>)}
            </select>
          </label>

          <label className="champ">
            <span className="champ-label">Semestre</span>
            <select value={semestre} onChange={(e) => setSemestre(Number(e.target.value))}>
              {(SEMESTRES[classe] || [1, 2]).map((s) => <option key={s} value={s}>Semestre {s}</option>)}
            </select>
          </label>

          <label className="champ">
            <span className="champ-label">Étudiant (individuel)</span>
            <select value={idEtudiant} onChange={(e) => setIdEtudiant(e.target.value)}>
              <option value="">— Choisir un étudiant —</option>
              {etudiantsClasse.map((e) => (
                <option key={e.id} value={e.id}>{e.prenom} {e.nom}</option>
              ))}
            </select>
          </label>

          <label className="champ">
            <span className="champ-label">Filtrer par statut</span>
            <select value={filtreStatut} onChange={(e) => setFiltreStatut(e.target.value)}>
              <option value="">Tous les statuts</option>
              <option value="brouillon">Brouillons</option>
              <option value="publie">Publiés</option>
              <option value="archive">Archivés</option>
            </select>
          </label>
        </div>

        <div className="barre-actions" style={{ justifyContent: 'flex-start', flexWrap: 'wrap', marginTop: '1.15rem' }}>
          <button type="button" className="btn-secondary" onClick={previsualiserIndividuel} disabled={!idEtudiant}>
            <Eye size={16} /> Aperçu individuel
          </button>
          <button type="button" onClick={genererIndividuel} disabled={!idEtudiant}>
            <FileText size={16} /> Générer individuel
          </button>
          <button type="button" onClick={genererClasse}>
            <Layers size={16} /> Générer toute la classe
          </button>
          <button type="button" className="btn-secondary" onClick={publierClasse}>
            <Send size={16} /> Publier la classe
          </button>
        </div>
      </div>

      <div className="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Étudiant</th>
              <th>Classe · Sem.</th>
              <th>Version</th>
              <th>Moyenne</th>
              <th>Rang</th>
              <th>État données</th>
              <th>Publication</th>
              <th className="col-actions">Actions</th>
            </tr>
          </thead>
          <tbody>
            {bulletins.map((b) => {
              const [libStat, clsStat] = STATUT_BADGE[b.statut_publication] || ['Brouillon', ''];
              return (
                <tr key={b.id}>
                  <td>
                    <strong>{b.etudiant_nom}</strong>
                    {b.notes_modifiees_depuis && (
                      <small className="puce-attente">Notes modifiées depuis cette version</small>
                    )}
                  </td>
                  <td><span className="badge">{formatClasse(b.classe)} · S{b.semestre}</span></td>
                  <td><strong>v{b.version}</strong><small className="sous-ligne">{b.annee_libelle}</small></td>
                  <td>
                    {b.moyenne_generale !== null && b.moyenne_generale !== undefined
                      ? <strong>{Number(b.moyenne_generale).toFixed(2)} / 20</strong>
                      : <span className="muet">Indisp.</span>}
                  </td>
                  <td>
                    {b.rang && b.effectif_classe
                      ? `${b.rang} / ${b.effectif_classe}`
                      : <span className="muet">–</span>}
                  </td>
                  <td>
                    {b.est_complet ? (
                      <span className="pastille ok"><CheckCircle2 size={13} /> Complet</span>
                    ) : (
                      <span className="pastille ko"><AlertTriangle size={13} /> {b.nb_notes_manquantes} manq.</span>
                    )}
                  </td>
                  <td><span className={`pastille ${clsStat}`}>{libStat}</span></td>
                  <td>
                    <div className="actions">
                      <button type="button" className="btn-icone" title="Aperçu / détail" onClick={() => ouvrirDetail(b.id)}>
                        <Eye size={16} />
                      </button>
                      {b.notes_modifiees_depuis && (
                        <button type="button" className="btn-icone" title="Actualiser (nouvelle version)" onClick={() => actualiserVersion(b)}>
                          <RefreshCw size={16} />
                        </button>
                      )}
                      {b.statut_publication !== 'archive' && (
                        <button
                          type="button"
                          className="btn-icone"
                          title={b.statut_publication === 'publie' ? 'Dépublier' : 'Publier'}
                          onClick={() => basculerPublication(b)}
                        >
                          {b.statut_publication === 'publie' ? <Undo2 size={16} /> : <FileCheck2 size={16} />}
                        </button>
                      )}
                      <button
                        type="button"
                        className="btn-icone"
                        title="Télécharger PDF A4"
                        disabled={exportId === b.id}
                        onClick={() => telechargerPdf(b.id)}
                      >
                        <Download size={16} />
                      </button>
                    </div>
                  </td>
                </tr>
              );
            })}
            {!chargement && bulletins.length === 0 && (
              <tr><td colSpan="8" className="vide">Aucun bulletin généré pour ces critères. Utilisez « Générer toute la classe » ci-dessus.</td></tr>
            )}
            {chargement && (
              <tr><td colSpan="8" className="vide">Chargement…</td></tr>
            )}
          </tbody>
        </table>
      </div>

      {apercu && (
        <Modal onFermer={() => setApercu(null)}>
          <BulletinApercu
            bulletin={apercu}
            onTelechargerPdf={telechargerPdf}
            telechargement={exportId === apercu.id}
            onFermer={() => setApercu(null)}
          />
        </Modal>
      )}
    </section>
  );
}

function BulletinsEtudiant() {
  const [bulletins, setBulletins] = useState([]);
  const [chargement, setChargement] = useState(true);
  const [erreur, setErreur] = useState('');
  const [selection, setSelection] = useState(null);
  const [exportId, setExportId] = useState(null);

  useEffect(() => {
    setChargement(true);
    bulletinsApi.liste()
      .then((res) => setBulletins(Array.isArray(res) ? res : []))
      .catch((e) => setErreur(e.message))
      .finally(() => setChargement(false));
  }, []);

  async function ouvrir(id) {
    setErreur('');
    try { setSelection(await bulletinsApi.detail(id)); }
    catch (e) { setErreur(e.message); }
  }

  async function telechargerPdf(id) {
    setExportId(id);
    setErreur('');
    try {
      const res = await bulletinsApi.pdf(id);
      telechargerBase64(res.filename, res.mime, res.base64);
    } catch (e) { setErreur(e.message); }
    finally { setExportId(null); }
  }

  return (
    <section className="fond-campus">
      <div className="bandeau">
        <div>
          <h1>Mes bulletins</h1>
          <p>Consultez, imprimez et téléchargez au format PDF A4 vos bulletins universitaires publiés.</p>
        </div>
      </div>

      <Message erreur={erreur} />

      <div className="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Année</th>
              <th>Classe · Semestre</th>
              <th>Version</th>
              <th>Moyenne</th>
              <th>Rang</th>
              <th>Décision</th>
              <th>Statut</th>
              <th className="col-actions">Actions</th>
            </tr>
          </thead>
          <tbody>
            {bulletins.map((b) => (
              <tr key={b.id}>
                <td><strong>{b.annee_libelle}</strong></td>
                <td><span className="badge">{formatClasse(b.classe)} · S{b.semestre}</span></td>
                <td>v{b.version}</td>
                <td><strong>{b.moyenne_generale !== null ? `${Number(b.moyenne_generale).toFixed(2)} / 20` : '–'}</strong></td>
                <td>{b.rang && b.effectif_classe ? `${b.rang} / ${b.effectif_classe}` : '–'}</td>
                <td style={{ textTransform: 'capitalize' }}>{b.decision || '–'}{b.mention ? ` (${b.mention})` : ''}</td>
                <td>
                  <span className={`pastille ${b.statut_publication === 'publie' ? 'ok' : ''}`}>
                    {b.statut_publication === 'publie' ? 'Officiel' : 'Archive'}
                  </span>
                </td>
                <td>
                  <div className="actions">
                    <button type="button" className="btn-icone" title="Consulter" onClick={() => ouvrir(b.id)}>
                      <Eye size={16} />
                    </button>
                    <button
                      type="button"
                      className="btn-icone"
                      title="Télécharger PDF A4"
                      disabled={exportId === b.id}
                      onClick={() => telechargerPdf(b.id)}
                    >
                      <Download size={16} />
                    </button>
                  </div>
                </td>
              </tr>
            ))}
            {!chargement && bulletins.length === 0 && (
              <tr><td colSpan="8" className="vide">Aucun bulletin publié pour le moment.</td></tr>
            )}
            {chargement && (
              <tr><td colSpan="8" className="vide">Chargement…</td></tr>
            )}
          </tbody>
        </table>
      </div>

      {selection && (
        <Modal onFermer={() => setSelection(null)}>
          <BulletinApercu
            bulletin={selection}
            onTelechargerPdf={telechargerPdf}
            telechargement={exportId === selection.id}
            onFermer={() => setSelection(null)}
          />
        </Modal>
      )}
    </section>
  );
}

export default function Bulletins() {
  const { user } = useAuth();
  return user.role === 'admin' ? <BulletinsAdmin /> : <BulletinsEtudiant />;
}
