import { useCallback, useEffect, useState } from 'react';
import { Database, History, RotateCcw, Save, ShieldAlert } from 'lucide-react';
import { ecrireToken, securiteApi } from '../services/api.js';
import { formatClasse } from '../config/constants.js';
import Message from '../components/Message.jsx';

export default function Securite() {
  const [onglet, setOnglet] = useState('notes');
  const [histNotes, setHistNotes] = useState([]);
  const [journal, setJournal] = useState([]);
  const [sauvegardes, setSauvegardes] = useState({ driver: 'sqlite', supporte: true, fichiers: [] });
  const [erreur, setErreur] = useState('');
  const [succes, setSucces] = useState('');
  const [chargement, setChargement] = useState(true);
  const [enCours, setEnCours] = useState(false);

  const charger = useCallback(async () => {
    setChargement(true);
    try {
      const [h, j, s] = await Promise.all([
        securiteApi.historiqueNotes(),
        securiteApi.journal(),
        securiteApi.sauvegardes(),
      ]);
      setHistNotes(Array.isArray(h) ? h : []);
      setJournal(Array.isArray(j) ? j : []);
      setSauvegardes(s || { driver: 'sqlite', supporte: true, fichiers: [] });
    } catch (e) {
      setErreur(e.message);
    } finally {
      setChargement(false);
    }
  }, []);

  useEffect(() => { charger(); }, [charger]);

  async function creerBackup() {
    if (enCours) return;
    setErreur(''); setSucces('');
    setEnCours(true);
    try {
      const res = await securiteApi.creerSauvegarde();
      setSucces(`Sauvegarde créée : ${res.nom} (${Math.round(res.taille / 1024)} Ko).`);
      await charger();
    } catch (e) {
      setErreur(e.message);
    } finally {
      setEnCours(false);
    }
  }

  async function restaurer(nom) {
    if (enCours) return;
    if (!window.confirm(`Restaurer la base depuis « ${nom} » ? Une sauvegarde de sécurité automatique de l'état actuel sera créée juste avant.`)) return;
    setErreur(''); setSucces('');
    setEnCours(true);
    try {
      const res = await securiteApi.restaurerSauvegarde(nom);
      if (res?.token) ecrireToken(res.token);
      setSucces(res?.avertissement ? `${res.message} (${res.avertissement})` : res.message);
      await charger();
    } catch (e) {
      setErreur(e.message);
    } finally {
      setEnCours(false);
    }
  }

  return (
    <section className="fond-campus">
      <div className="bandeau">
        <div>
          <h1>Sécurité, traçabilité et sauvegardes</h1>
          <p>Consultez l’historique complet des modifications de notes, le journal d’audit et gérez les sauvegardes SQLite.</p>
        </div>
      </div>

      <Message erreur={erreur} succes={succes} />

      <div className="onglets" style={{ flexWrap: 'wrap' }}>
        <button type="button" className={onglet === 'notes' ? 'onglet actif' : 'onglet'} onClick={() => setOnglet('notes')}>
          <History size={16} /> Historique des notes ({histNotes.length})
        </button>
        <button type="button" className={onglet === 'audit' ? 'onglet actif' : 'onglet'} onClick={() => setOnglet('audit')}>
          <ShieldAlert size={16} /> Journal d’audit ({journal.length})
        </button>
        <button type="button" className={onglet === 'backups' ? 'onglet actif' : 'onglet'} onClick={() => setOnglet('backups')}>
          <Database size={16} /> Sauvegarde & Restauration
        </button>
      </div>

      {onglet === 'notes' && (
        <div className="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Date</th><th>Auteur</th><th>Étudiant</th><th>Matière · Type</th><th>Action</th><th>Valeurs</th>
              </tr>
            </thead>
            <tbody>
              {histNotes.map((h) => (
                <tr key={h.id}>
                  <td><small>{h.created_at}</small></td>
                  <td><strong>{h.auteur_nom}</strong><small className="sous-ligne">{h.auteur_role}</small></td>
                  <td><strong>{h.etudiant_nom}</strong>{h.classe && <small className="sous-ligne">{formatClasse(h.classe)}</small>}</td>
                  <td><strong>{h.matiere}</strong><small className="sous-ligne">{h.type_note}</small></td>
                  <td><span className={`pastille ${h.action === 'suppression' ? 'ko' : 'ok'}`}>{h.action}</span></td>
                  <td>
                    {h.ancienne_valeur !== null ? `${h.ancienne_valeur}` : '—'}
                    {' → '}
                    <strong>{h.nouvelle_valeur !== null ? `${h.nouvelle_valeur}` : 'supprimée'}</strong>
                  </td>
                </tr>
              ))}
              {!chargement && histNotes.length === 0 && (
                <tr><td colSpan="6" className="vide">Aucune modification de note tracée depuis l’activation de l’audit.</td></tr>
              )}
            </tbody>
          </table>
        </div>
      )}

      {onglet === 'audit' && (
        <div className="table-wrap">
          <table>
            <thead>
              <tr><th>Date</th><th>Acteur</th><th>Action</th><th>Cible</th><th>Détails</th></tr>
            </thead>
            <tbody>
              {journal.map((j) => (
                <tr key={j.id}>
                  <td><small>{j.created_at}</small></td>
                  <td><strong>{j.acteur_nom}</strong><small className="sous-ligne">{j.acteur_role}</small></td>
                  <td><span className="badge">{j.action}</span></td>
                  <td>{j.cible_type ? `${j.cible_type}${j.cible_id ? ` #${j.cible_id}` : ''}` : '—'}</td>
                  <td>{j.details || '—'}</td>
                </tr>
              ))}
              {!chargement && journal.length === 0 && (
                <tr><td colSpan="5" className="vide">Aucune opération enregistrée pour le moment.</td></tr>
              )}
            </tbody>
          </table>
        </div>
      )}

      {onglet === 'backups' && (
        <div className="carte" style={{ marginTop: 0 }}>
          <div className="carte-entete">
            <h2>Sauvegardes de la base de données</h2>
            <button type="button" onClick={creerBackup} disabled={enCours}>
              <Save size={16} /> Créer une sauvegarde
            </button>
          </div>
          <div className="table-wrap" style={{ boxShadow: 'none' }}>
            <table>
              <thead>
                <tr><th>Fichier</th><th>Date</th><th>Taille</th><th className="col-actions">Restauration</th></tr>
              </thead>
              <tbody>
                {(sauvegardes.fichiers || []).map((f) => (
                  <tr key={f.nom}>
                    <td><code>{f.nom}</code></td>
                    <td>{f.date}</td>
                    <td>{Math.round(f.taille / 1024)} Ko</td>
                    <td>
                      <button type="button" className="btn-secondary" style={{ padding: '.35rem .75rem', fontSize: '.82rem' }} onClick={() => restaurer(f.nom)} disabled={enCours}>
                        <RotateCcw size={15} /> Restaurer
                      </button>
                    </td>
                  </tr>
                ))}
                {(!sauvegardes.fichiers || sauvegardes.fichiers.length === 0) && (
                  <tr><td colSpan="4" className="vide">Aucune sauvegarde disponible.</td></tr>
                )}
              </tbody>
            </table>
          </div>
        </div>
      )}
    </section>
  );
}
