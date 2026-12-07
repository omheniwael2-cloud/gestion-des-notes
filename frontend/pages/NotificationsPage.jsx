import { useCallback, useEffect, useMemo, useState } from 'react';
import {
  Bell, CalendarX, CheckCheck, ClipboardCheck, FileText, Info,
  Megaphone, Send, ShieldCheck, UserPlus,
} from 'lucide-react';
import { useAuth } from '../context/AuthContext.jsx';
import { notificationsApi } from '../services/api.js';
import { formaterDate } from '../components/Notifications.jsx';
import Message from '../components/Message.jsx';

const ICONES = {
  inscription: UserPlus,
  securite: ShieldCheck,
  note: ClipboardCheck,
  bulletin: FileText,
  absence: CalendarX,
  justificatif: CheckCheck,
  annonce: Megaphone,
  info: Info,
};

export default function NotificationsPage() {
  const { user } = useAuth();
  const admin = user.role === 'admin';
  const [data, setData] = useState({ notifications: [], non_lues: 0 });
  const [filtre, setFiltre] = useState('toutes'); // 'toutes' | 'non_lues' | type
  const [chargement, setChargement] = useState(true);
  const [erreur, setErreur] = useState('');
  const [succes, setSucces] = useState('');

  // Formulaire annonce admin
  const [cible, setCible] = useState('tous');
  const [messageAnnonce, setMessageAnnonce] = useState('');
  const [envoi, setEnvoi] = useState(false);

  const charger = useCallback(async () => {
    setChargement(true);
    try {
      const res = await notificationsApi.liste({ limit: 150 });
      setData(res || { notifications: [], non_lues: 0 });
    } catch (e) {
      setErreur(e.message);
    } finally {
      setChargement(false);
    }
  }, []);

  useEffect(() => { charger(); }, [charger]);

  async function marquerLue(n) {
    if (n.lue) return;
    setData((d) => ({
      notifications: d.notifications.map((x) => (x.id === n.id ? { ...x, lue: true } : x)),
      non_lues: Math.max(0, d.non_lues - 1),
    }));
    try { await notificationsApi.lire(n.id); } catch { charger(); }
  }

  async function toutMarquerLu() {
    setData((d) => ({ notifications: d.notifications.map((x) => ({ ...x, lue: true })), non_lues: 0 }));
    try { await notificationsApi.toutLire(); } catch { charger(); }
  }

  async function envoyerAnnonce(e) {
    e.preventDefault();
    if (!messageAnnonce.trim()) { setErreur("Saisissez le contenu de l'annonce."); return; }
    setEnvoi(true); setErreur(''); setSucces('');
    try {
      const res = await notificationsApi.creerAnnonce({ cible, message: messageAnnonce.trim() });
      setSucces(res.message || 'Annonce diffusée.');
      setMessageAnnonce('');
      charger();
    } catch (err) {
      setErreur(err.message);
    } finally {
      setEnvoi(false);
    }
  }

  const filtrees = useMemo(() => {
    const liste = data.notifications || [];
    if (filtre === 'toutes') return liste;
    if (filtre === 'non_lues') return liste.filter((n) => !n.lue);
    return liste.filter((n) => n.type === filtre);
  }, [data.notifications, filtre]);

  return (
    <section className="fond-campus">
      <div className="bandeau">
        <div>
          <h1>Centre de notifications</h1>
          <p>Consultez l’historique de vos notifications ({data.non_lues} non lue(s)).</p>
        </div>
        <button type="button" onClick={toutMarquerLu} disabled={data.non_lues === 0}>
          <CheckCheck size={16} /> Tout marquer comme lu
        </button>
      </div>

      <Message erreur={erreur} succes={succes} />

      {admin && (
        <form onSubmit={envoyerAnnonce} className="form">
          <div style={{ width: '100%' }}>
            <h2 style={{ margin: 0, fontSize: '1.08rem', display: 'flex', alignItems: 'center', gap: '.5rem' }}>
              <Megaphone size={18} /> Diffuser une annonce administrative
            </h2>
          </div>
          <label className="champ" style={{ flex: '0 1 220px' }}>
            <span className="champ-label">Destinataires</span>
            <select value={cible} onChange={(e) => setCible(e.target.value)}>
              <option value="tous">Tous (Étudiants + Enseignants)</option>
              <option value="etudiants">Tous les étudiants</option>
              <option value="enseignants">Tous les enseignants</option>
              <option value="1SI">Classe SI1 (1SI)</option>
              <option value="2SI">Classe SI2 (2SI)</option>
              <option value="3SI">Classe SI3 (3SI)</option>
            </select>
          </label>
          <label className="champ" style={{ flex: '2 1 320px' }}>
            <span className="champ-label">Message de l’annonce</span>
            <input
              type="text"
              maxLength={300}
              value={messageAnnonce}
              onChange={(e) => setMessageAnnonce(e.target.value)}
              placeholder="Ex. Délibérations du semestre le vendredi à 14h…"
              required
            />
          </label>
          <div className="form-actions">
            <button type="submit" disabled={envoi}>
              <Send size={16} /> {envoi ? 'Envoi…' : 'Publier l’annonce'}
            </button>
          </div>
        </form>
      )}

      <div className="onglets" style={{ flexWrap: 'wrap' }}>
        {[
          ['toutes', 'Toutes'],
          ['non_lues', `Non lues (${data.non_lues})`],
          ['bulletin', 'Bulletins'],
          ['note', 'Notes'],
          ['absence', 'Absences'],
          ['justificatif', 'Justificatifs'],
          ['annonce', 'Annonces'],
          ['securite', 'Sécurité'],
        ].map(([cle, lib]) => (
          <button
            key={cle}
            type="button"
            className={filtre === cle ? 'onglet actif' : 'onglet'}
            onClick={() => setFiltre(cle)}
          >
            {lib}
          </button>
        ))}
      </div>

      <div className="carte" style={{ marginTop: 0 }}>
        {chargement ? (
          <p className="vide">Chargement…</p>
        ) : filtrees.length === 0 ? (
          <p className="vide"><Bell size={18} style={{ verticalAlign: 'middle', marginRight: 6 }} />Aucune notification dans cette catégorie.</p>
        ) : (
          <ul className="notif-liste">
            {filtrees.map((n) => {
              const Icone = ICONES[n.type] || Info;
              return (
                <li key={n.id}>
                  <button
                    type="button"
                    className={n.lue ? 'notif-item' : 'notif-item non-lue'}
                    onClick={() => marquerLue(n)}
                  >
                    <span className={`notif-pastille ${n.type}`}><Icone size={16} /></span>
                    <span className="notif-texte">
                      <span>{n.message}</span>
                      <small>{formaterDate(n.date)} · {n.type}</small>
                    </span>
                    {!n.lue && <span className="notif-point" aria-label="non lue" />}
                  </button>
                </li>
              );
            })}
          </ul>
        )}
      </div>
    </section>
  );
}
