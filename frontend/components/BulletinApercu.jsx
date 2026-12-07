import { AlertTriangle, CheckCircle2, Download, Printer, X } from 'lucide-react';
import { formatClasse } from '../config/constants.js';

function formaterNote(val) {
  if (val === null || val === undefined || val === '') return '—';
  const n = Number(val);
  return Number.isNaN(n) ? String(val) : n.toFixed(2);
}

// Feuille officielle A4 du bulletin universitaire (utilisée pour l'aperçu, l'impression et la consultation étudiant)
export default function BulletinApercu({ bulletin, onTelechargerPdf, telechargement = false, onFermer }) {
  if (!bulletin) return null;
  const donnees = bulletin.donnees || {};
  const etudiant = donnees.etudiant || {};
  const matieres = Array.isArray(donnees.matieres) ? donnees.matieres : [];
  const manquantes = Array.isArray(donnees.notes_manquantes) ? donnees.notes_manquantes : [];
  const estComplet = Boolean(bulletin.est_complet ?? donnees.est_complet);
  const statut = bulletin.statut_publication || 'brouillon';

  const libelleStatut = statut === 'publie'
    ? 'Publié'
    : statut === 'archive'
      ? 'Archivé'
      : statut === 'apercu'
        ? 'Aperçu'
        : 'Brouillon';

  return (
    <div className="bulletin-feuille">
      <div className="bulletin-actions-barre no-print">
        <div className="bulletin-badges-barre">
          <span className={`pastille ${statut === 'publie' ? 'ok' : ''}`}>
            {libelleStatut} · v{bulletin.version || 1}
          </span>
          {estComplet ? (
            <span className="pastille ok">
              <CheckCircle2 size={14} /> Données complètes
            </span>
          ) : (
            <span className="pastille ko">
              <AlertTriangle size={14} /> Incomplet ({bulletin.nb_notes_manquantes} note(s) manquante(s))
            </span>
          )}
        </div>
        <div className="actions">
          {bulletin.id && onTelechargerPdf && (
            <button
              type="button"
              onClick={() => onTelechargerPdf(bulletin.id)}
              disabled={telechargement}
            >
              <Download size={16} />
              <span>{telechargement ? 'Export PDF…' : 'Télécharger PDF A4'}</span>
            </button>
          )}
          <button type="button" className="btn-secondary" onClick={() => window.print()}>
            <Printer size={16} />
            <span>Imprimer</span>
          </button>
          {onFermer && (
            <button type="button" className="btn-icone" onClick={onFermer} aria-label="Fermer">
              <X size={18} />
            </button>
          )}
        </div>
      </div>

      <article className="bulletin-a4">
        <header className="bulletin-tete">
          <div className="bulletin-etab">
            <img
              src={donnees.logo || '/images/logo-sidi-bouzid.png'}
              alt="Logo établissement"
              className="bulletin-logo"
            />
            <div>
              <p className="bulletin-etab-nom">
                {donnees.etablissement || 'Faculté des Sciences et Techniques — Sidi Bouzid'}
              </p>
              <h2>BULLETIN DE NOTES</h2>
            </div>
          </div>
          <div className="bulletin-periode">
            <div><small>Année universitaire</small><strong>{bulletin.annee_libelle || donnees.annee_libelle}</strong></div>
            <div><small>Semestre</small><strong>Semestre {bulletin.semestre}</strong></div>
            <div><small>Version</small><strong>v{bulletin.version || 1}</strong></div>
          </div>
        </header>

        <section className="bulletin-identite">
          <div>
            <small>Étudiant(e)</small>
            <strong>{etudiant.prenom} {etudiant.nom}</strong>
          </div>
          <div>
            <small>Identifiant / Matricule</small>
            <strong>{etudiant.matricule || `ETU-${String(bulletin.id_etudiant).padStart(4, '0')}`}</strong>
          </div>
          <div>
            <small>Classe</small>
            <strong>{formatClasse(bulletin.classe || etudiant.classe)}</strong>
          </div>
          <div>
            <small>Statut document</small>
            <strong>{libelleStatut}</strong>
          </div>
        </section>

        {!estComplet && (
          <div className="bulletin-alerte-incomplet">
            <AlertTriangle size={18} />
            <div>
              <strong>Données incomplètes — document provisoire</strong>
              <p>
                {bulletin.nb_notes_manquantes} évaluation(s) manquante(s). Aucune décision définitive ni publication
                officielle ne peut être validée tant que toutes les notes ne sont pas saisies.
              </p>
              {manquantes.length > 0 && (
                <small>
                  Matières concernées : {manquantes.slice(0, 5).map((m) => `${m.matiere} (${m.manquantes.join(', ')})`).join(' · ')}
                  {manquantes.length > 5 ? ` (+${manquantes.length - 5} autre(s))` : ''}
                </small>
              )}
            </div>
          </div>
        )}

        <div className="table-wrap bulletin-table-wrap">
          <table>
            <thead>
              <tr>
                <th>Matière</th>
                <th className="col-note">Coef.</th>
                <th className="col-note">DS</th>
                <th className="col-note">TP</th>
                <th className="col-note">Note CC</th>
                <th className="col-note">Examen</th>
                <th className="col-note">Moyenne</th>
              </tr>
            </thead>
            <tbody>
              {matieres.map((m) => (
                <tr key={m.id_matiere}>
                  <td><strong>{m.intitule}</strong></td>
                  <td className="note-valeur">{Number(m.coefficient).toFixed(2)}</td>
                  <td className="note-valeur">{formaterNote(m.DS)}</td>
                  <td className="note-valeur">{formaterNote(m.TP)}</td>
                  <td className="note-valeur">{formaterNote(m.note_cc)}</td>
                  <td className="note-valeur">{formaterNote(m.examen)}</td>
                  <td className="note-valeur">
                    {m.moyenne_matiere !== null && m.moyenne_matiere !== undefined ? (
                      <strong style={{ color: Number(m.moyenne_matiere) >= 10 ? 'var(--ok)' : 'var(--ko)' }}>
                        {formaterNote(m.moyenne_matiere)}
                      </strong>
                    ) : (
                      <span className="muet">Indisponible</span>
                    )}
                  </td>
                </tr>
              ))}
              {matieres.length === 0 && (
                <tr>
                  <td colSpan="7" className="vide">Aucune matière enregistrée pour ce semestre.</td>
                </tr>
              )}
            </tbody>
          </table>
        </div>

        <section className="bulletin-resume">
          <div className="tuiles">
            <div className="tuile">
              <span>Moyenne générale pondérée</span>
              <strong>
                {bulletin.moyenne_generale !== null && bulletin.moyenne_generale !== undefined
                  ? `${Number(bulletin.moyenne_generale).toFixed(2)} / 20`
                  : 'Indisponible'}
              </strong>
            </div>
            <div className="tuile">
              <span>Total des coefficients</span>
              <strong>{Number(bulletin.total_coefficients || 0).toFixed(2)}</strong>
            </div>
            <div className="tuile">
              <span>Rang dans la classe</span>
              <strong>
                {bulletin.rang && bulletin.effectif_classe
                  ? `${bulletin.rang} / ${bulletin.effectif_classe}`
                  : 'Indisponible'}
              </strong>
            </div>
            <div className="tuile">
              <span>Mention</span>
              <strong>{bulletin.mention || 'Indisponible'}</strong>
            </div>
            <div className={`tuile ${bulletin.decision === 'admis' ? 'ok' : bulletin.decision ? 'ko' : ''}`}>
              <span>Décision</span>
              <strong>{bulletin.decision || 'En attente'}</strong>
            </div>
          </div>
        </section>

        <footer className="bulletin-pied">
          <small>
            Empreinte : {(bulletin.hash_contenu || '').slice(0, 16) || '—'} · Généré le {bulletin.genere_le || '—'}
          </small>
          <small>La Direction des Études — {donnees.etablissement || 'FST Sidi Bouzid'}</small>
        </footer>
      </article>
    </div>
  );
}
