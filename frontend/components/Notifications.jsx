import { useCallback, useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import {
  Bell, CalendarX, CheckCheck, ClipboardCheck, FileText, Info,
  Megaphone, ShieldCheck, UserPlus,
} from 'lucide-react';
import { notificationsApi } from '../services/api.js';
import { usePreferences } from '../context/PreferencesContext.jsx';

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

// "2026-11-23T19:56:34" -> "23/11 à 19:56"
export function formaterDate(iso) {
  const m = /^\d{4}-(\d{2})-(\d{2})T(\d{2}):(\d{2})/.exec(iso || '');
  return m ? `${m[2]}/${m[1]} à ${m[3]}:${m[4]}` : '';
}

// Récupère les notifications et les rafraîchit toutes les 30 secondes
export function useNotifications() {
  const [data, setData] = useState({ notifications: [], non_lues: 0 });
  const charger = useCallback(() => notificationsApi.liste().then(setData).catch(() => {}), []);
  useEffect(() => {
    charger();
    const t = setInterval(charger, 30000);
    return () => clearInterval(t);
  }, [charger]);
  return { ...data, recharger: charger, setData };
}

export function ListeNotifications({ notifications, onLire }) {
  const { t } = usePreferences();
  if (notifications.length === 0) return <p className="vide">{t('notif.aucune')}</p>;
  return (
    <ul className="notif-liste">
      {notifications.map((n) => {
        const Icone = ICONES[n.type] || Info;
        return (
          <li key={n.id}>
            <button type="button" className={n.lue ? 'notif-item' : 'notif-item non-lue'} onClick={() => onLire && onLire(n)}>
              <span className={`notif-pastille ${n.type}`}><Icone size={16} /></span>
              <span className="notif-texte">
                <span>{n.message}</span>
                <small>{formaterDate(n.date)}</small>
              </span>
              {!n.lue && <span className="notif-point" aria-label="non lue" />}
            </button>
          </li>
        );
      })}
    </ul>
  );
}

// Icône cloche + panneau déroulant
export default function Notifications() {
  const { t } = usePreferences();
  const { notifications, non_lues, recharger, setData } = useNotifications();
  const [ouvert, setOuvert] = useState(false);
  const zone = useRef(null);

  useEffect(() => {
    if (!ouvert) return undefined;
    const dehors = (e) => { if (zone.current && !zone.current.contains(e.target)) setOuvert(false); };
    const echap = (e) => { if (e.key === 'Escape') setOuvert(false); };
    document.addEventListener('mousedown', dehors);
    document.addEventListener('keydown', echap);
    return () => { document.removeEventListener('mousedown', dehors); document.removeEventListener('keydown', echap); };
  }, [ouvert]);

  async function lire(n) {
    if (n.lue) return;
    setData((d) => ({
      notifications: d.notifications.map((x) => (x.id === n.id ? { ...x, lue: true } : x)),
      non_lues: Math.max(0, d.non_lues - 1),
    }));
    try { await notificationsApi.lire(n.id); } catch { recharger(); }
  }
  async function toutLire() {
    setData((d) => ({ notifications: d.notifications.map((x) => ({ ...x, lue: true })), non_lues: 0 }));
    try { await notificationsApi.toutLire(); } catch { recharger(); }
  }

  return (
    <div className="notif" ref={zone}>
      <button type="button" className="btn-icone grand" aria-label={t('notif.aria', { count: non_lues })}
              aria-expanded={ouvert} onClick={() => { setOuvert(!ouvert); if (!ouvert) recharger(); }}>
        <Bell size={20} />
        {non_lues > 0 && <span className="notif-badge">{non_lues > 9 ? '9+' : non_lues}</span>}
      </button>
      {ouvert && (
        <div className="notif-panneau" role="dialog" aria-label={t('notif.titre')}>
          <div className="notif-entete">
            <strong>{t('notif.titre')}</strong>
            <button type="button" className="lien-bouton" onClick={toutLire} disabled={non_lues === 0}>
              <CheckCheck size={15} />{t('notif.toutLire')}
            </button>
          </div>
          <ListeNotifications notifications={notifications} onLire={lire} />
          <div className="notif-pied">
            <Link to="/notifications" onClick={() => setOuvert(false)}>
              Voir tout l’historique
            </Link>
          </div>
        </div>
      )}
    </div>
  );
}
