import { useCallback, useEffect, useMemo, useState } from 'react';
import {
  BookOpen, CalendarDays, CheckCircle2, GraduationCap, PlusCircle,
  Power, Trash2, UserCheck, Users,
} from 'lucide-react';
import {
  academiqueApi, enseignantsApi, matieresApi,
} from '../services/api.js';
import { CLASSES, formatClasse } from '../config/constants.js';
import Message from '../components/Message.jsx';

export default function Academique() {
  const [onglet, setOnglet] = useState('annees');
  const [annees, setAnnees] = useState([]);
  const [groupes, setGroupes] = useState([]);
  const [inscriptions, setInscriptions] = useState([]);
  const [affectations, setAffectations] = useState([]);
  const [enseignants, setEnseignants] = useState([]);
  const [matieres, setMatieres] = useState([]);
  const [erreur, setErreur] = useState('');
  const [succes, setSucces] = useState('');

  // Formulaires
  const [formAnnee, setFormAnnee] = useState({ libelle: '', date_debut: '', date_fin: '', est_courante: false });
  const [formGroupe, setFormGroupe] = useState({ nom: '', niveau: '1SI', annee_id: '' });
  const [formAff, setFormAff] = useState({ id_enseignant: '', id_matiere: '', groupe_id: '' });
  const [filtreClasse, setFiltreClasse] = useState('');
  const [editIns, setEditIns] = useState(null);

  const charger = useCallback(async () => {
    try {
      const [a, g, ins, aff, ens, mats] = await Promise.all([
        academiqueApi.annees(),
        academiqueApi.groupes(),
        academiqueApi.inscriptions(),
        academiqueApi.affectations(),
        enseignantsApi.liste(),
        matieresApi.liste(),
      ]);
      setAnnees(a || []);
      setGroupes(g || []);
      setInscriptions(ins || []);
      setAffectations(aff || []);
      setEnseignants(ens || []);
      setMatieres(mats || []);
    } catch (e) {
      setErreur(e.message);
    }
  }, []);

  useEffect(() => { charger(); }, [charger]);

  const anneeCourante = useMemo(() => annees.find((a) => a.est_courante) || annees[0], [annees]);

  async function creerAnnee(e) {
    e.preventDefault();
    setErreur(''); setSucces('');
    try {
      await academiqueApi.creerAnnee(formAnnee);
      setFormAnnee({ libelle: '', date_debut: '', date_fin: '', est_courante: false });
      setSucces('Année universitaire ajoutée.');
      charger();
    } catch (err) { setErreur(err.message); }
  }

  async function definirCourante(id) {
    setErreur(''); setSucces('');
    try {
      await academiqueApi.activerAnneeCourante(id);
      setSucces('Année courante mise à jour.');
      charger();
    } catch (err) { setErreur(err.message); }
  }

  async function basculerAnnee(a) {
    setErreur(''); setSucces('');
    try {
      await academiqueApi.modifierAnnee(a.id, { actif: !a.actif });
      setSucces('Statut de l’année mis à jour.');
      charger();
    } catch (err) { setErreur(err.message); }
  }

  async function creerGroupe(e) {
    e.preventDefault();
    setErreur(''); setSucces('');
    try {
      await academiqueApi.creerGroupe({
        ...formGroupe,
        annee_id: formGroupe.annee_id || anneeCourante?.id || '',
      });
      setFormGroupe({ nom: '', niveau: '1SI', annee_id: '' });
      setSucces('Groupe créé.');
      charger();
    } catch (err) { setErreur(err.message); }
  }

  async function basculerGroupe(g) {
    setErreur(''); setSucces('');
    try {
      await academiqueApi.modifierGroupe(g.id, { actif: !g.actif });
      setSucces(`Groupe ${g.nom} ${g.actif ? 'désactivé' : 'activé'}.`);
      charger();
    } catch (err) { setErreur(err.message); }
  }

  async function creerAffectation(e) {
    e.preventDefault();
    setErreur(''); setSucces('');
    const mat = matieres.find((m) => String(m.id) === String(formAff.id_matiere));
    try {
      await academiqueApi.creerAffectation({
        id_enseignant: formAff.id_enseignant,
        id_matiere: formAff.id_matiere,
        classe: mat?.niveau || '',
        groupe_id: formAff.groupe_id || '',
        annee_id: anneeCourante?.id || '',
      });
      setFormAff({ id_enseignant: '', id_matiere: '', groupe_id: '' });
      setSucces('Affectation enregistrée.');
      charger();
    } catch (err) { setErreur(err.message); }
  }

  async function basculerAff(id) {
    setErreur(''); setSucces('');
    try {
      await academiqueApi.basculerAffectation(id);
      setSucces('Affectation mise à jour.');
      charger();
    } catch (err) { setErreur(err.message); }
  }

  async function supprimerAff(id) {
    if (!window.confirm('Supprimer cette affectation ?')) return;
    setErreur(''); setSucces('');
    try {
      await academiqueApi.supprimerAffectation(id);
      setSucces('Affectation supprimée.');
      charger();
    } catch (err) { setErreur(err.message); }
  }

  async function sauverInscription(e) {
    e.preventDefault();
    if (!editIns) return;
    setErreur(''); setSucces('');
    try {
      await academiqueApi.enregistrerInscription(editIns);
      setEditIns(null);
      setSucces('Inscription académique mise à jour.');
      charger();
    } catch (err) { setErreur(err.message); }
  }

  const matiereChoisieAff = matieres.find((m) => String(m.id) === String(formAff.id_matiere));
  const groupesEligiblesAff = matiereChoisieAff
    ? groupes.filter((g) => g.niveau === matiereChoisieAff.niveau && g.actif)
    : groupes.filter((g) => g.actif);

  const inscriptionsFiltrees = useMemo(
    () => inscriptions.filter((i) => !filtreClasse || i.classe === filtreClasse),
    [inscriptions, filtreClasse],
  );

  return (
    <section className="fond-campus">
      <div className="bandeau">
        <div>
          <h1>Gestion académique</h1>
          <p>Organisez les années universitaires, niveaux SI1/SI2/SI3, groupes, affectations enseignants et inscriptions.</p>
        </div>
        {anneeCourante && (
          <span className="bandeau-badge">
            <CalendarDays size={17} /> Année courante : {anneeCourante.libelle}
          </span>
        )}
      </div>

      <Message erreur={erreur} succes={succes} />

      <div className="onglets" role="tablist" aria-label="Modules académiques" style={{ flexWrap: 'wrap' }}>
        <button type="button" role="tab" aria-selected={onglet === 'annees'} className={onglet === 'annees' ? 'onglet actif' : 'onglet'} onClick={() => setOnglet('annees')}>
          <CalendarDays size={16} /> Années universitaires
        </button>
        <button type="button" role="tab" aria-selected={onglet === 'groupes'} className={onglet === 'groupes' ? 'onglet actif' : 'onglet'} onClick={() => setOnglet('groupes')}>
          <Users size={16} /> Classes & Groupes
        </button>
        <button type="button" role="tab" aria-selected={onglet === 'affectations'} className={onglet === 'affectations' ? 'onglet actif' : 'onglet'} onClick={() => setOnglet('affectations')}>
          <BookOpen size={16} /> Affectations enseignants
        </button>
        <button type="button" role="tab" aria-selected={onglet === 'inscriptions'} className={onglet === 'inscriptions' ? 'onglet actif' : 'onglet'} onClick={() => setOnglet('inscriptions')}>
          <GraduationCap size={16} /> Inscriptions étudiants
        </button>
      </div>

      {onglet === 'annees' && (
        <>
          <form onSubmit={creerAnnee} className="form">
            <label className="champ">
              <span className="champ-label">Année (ex. 2027-2028)</span>
              <input type="text" value={formAnnee.libelle} onChange={(e) => setFormAnnee({ ...formAnnee, libelle: e.target.value })} placeholder="2027-2028" required />
            </label>
            <label className="champ">
              <span className="champ-label">Date début</span>
              <input type="date" value={formAnnee.date_debut} onChange={(e) => setFormAnnee({ ...formAnnee, date_debut: e.target.value })} />
            </label>
            <label className="champ">
              <span className="champ-label">Date fin</span>
              <input type="date" value={formAnnee.date_fin} onChange={(e) => setFormAnnee({ ...formAnnee, date_fin: e.target.value })} />
            </label>
            <label className="champ" style={{ flexDirection: 'row', alignItems: 'center', gap: '.5rem' }}>
              <input type="checkbox" style={{ width: 'auto' }} checked={formAnnee.est_courante} onChange={(e) => setFormAnnee({ ...formAnnee, est_courante: e.target.checked })} />
              <span className="champ-label">Définir comme année courante</span>
            </label>
            <div className="form-actions">
              <button type="submit"><PlusCircle size={16} /> Ajouter</button>
            </div>
          </form>

          <div className="table-wrap">
            <table>
              <thead>
                <tr><th>Année</th><th>Période</th><th>Courante</th><th>Statut</th><th className="col-actions">Actions</th></tr>
              </thead>
              <tbody>
                {annees.map((a) => (
                  <tr key={a.id}>
                    <td><strong>{a.libelle}</strong></td>
                    <td>{a.date_debut || '—'} → {a.date_fin || '—'}</td>
                    <td>{a.est_courante ? <span className="pastille ok">Courante</span> : <span className="muet">Non</span>}</td>
                    <td><span className={`pastille ${a.actif ? 'ok' : 'ko'}`}>{a.actif ? 'Active' : 'Désactivée'}</span></td>
                    <td>
                      <div className="actions">
                        {!a.est_courante && (
                          <button type="button" className="btn-icone" title="Définir comme année courante" onClick={() => definirCourante(a.id)}>
                            <CheckCircle2 size={16} />
                          </button>
                        )}
                        <button type="button" className="btn-icone" title={a.actif ? 'Désactiver' : 'Activer'} onClick={() => basculerAnnee(a)}>
                          <Power size={16} />
                        </button>
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </>
      )}

      {onglet === 'groupes' && (
        <>
          <div className="stats-grid">
            {CLASSES.map((c) => {
              const nbE = inscriptions.filter((i) => i.classe === c).length;
              const nbM = matieres.filter((m) => m.niveau === c).length;
              const nbG = groupes.filter((g) => g.niveau === c && g.actif).length;
              return (
                <div key={c} className="stat-card">
                  <div className="stat-row">
                    <span className="stat-icon-box"><GraduationCap size={20} /></span>
                    <span className="stat-value">{formatClasse(c)}</span>
                    <strong className="stat-label">{nbE} étudiant(s)</strong>
                  </div>
                  <p className="stat-subtext">{nbM} matière(s) · {nbG} groupe(s) actif(s)</p>
                </div>
              );
            })}
          </div>

          <form onSubmit={creerGroupe} className="form">
            <label className="champ">
              <span className="champ-label">Nom du groupe (ex. G1, TD-A)</span>
              <input type="text" value={formGroupe.nom} onChange={(e) => setFormGroupe({ ...formGroupe, nom: e.target.value })} required />
            </label>
            <label className="champ">
              <span className="champ-label">Niveau</span>
              <select value={formGroupe.niveau} onChange={(e) => setFormGroupe({ ...formGroupe, niveau: e.target.value })}>
                {CLASSES.map((c) => <option key={c} value={c}>{formatClasse(c)} ({c})</option>)}
              </select>
            </label>
            <div className="form-actions">
              <button type="submit"><PlusCircle size={16} /> Créer le groupe</button>
            </div>
          </form>

          <div className="table-wrap">
            <table>
              <thead>
                <tr><th>Groupe</th><th>Niveau</th><th>Étudiants rattachés</th><th>Statut</th><th className="col-actions">Actions</th></tr>
              </thead>
              <tbody>
                {groupes.map((g) => (
                  <tr key={g.id}>
                    <td><strong>{g.nom}</strong></td>
                    <td><span className="badge">{formatClasse(g.niveau)}</span></td>
                    <td>{g.nb_etudiants}</td>
                    <td><span className={`pastille ${g.actif ? 'ok' : 'ko'}`}>{g.actif ? 'Actif' : 'Inactif'}</span></td>
                    <td>
                      <div className="actions">
                        <button type="button" className="btn-icone" title={g.actif ? 'Désactiver' : 'Activer'} onClick={() => basculerGroupe(g)}>
                          <Power size={16} />
                        </button>
                      </div>
                    </td>
                  </tr>
                ))}
                {groupes.length === 0 && (
                  <tr><td colSpan="5" className="vide">Aucun groupe créé pour le moment.</td></tr>
                )}
              </tbody>
            </table>
          </div>
        </>
      )}

      {onglet === 'affectations' && (
        <>
          <form onSubmit={creerAffectation} className="form">
            <label className="champ">
              <span className="champ-label">Enseignant</span>
              <select value={formAff.id_enseignant} onChange={(e) => setFormAff({ ...formAff, id_enseignant: e.target.value })} required>
                <option value="">— Choisir —</option>
                {enseignants.map((p) => <option key={p.id} value={p.id}>{p.prenom} {p.nom}</option>)}
              </select>
            </label>
            <label className="champ">
              <span className="champ-label">Matière</span>
              <select value={formAff.id_matiere} onChange={(e) => setFormAff({ ...formAff, id_matiere: e.target.value, groupe_id: '' })} required>
                <option value="">— Choisir —</option>
                {matieres.map((m) => (
                  <option key={m.id} value={m.id}>{m.intitule} ({formatClasse(m.niveau)} · S{m.semestre})</option>
                ))}
              </select>
            </label>
            <label className="champ">
              <span className="champ-label">Groupe (optionnel)</span>
              <select value={formAff.groupe_id} onChange={(e) => setFormAff({ ...formAff, groupe_id: e.target.value })}>
                <option value="">Toute la classe</option>
                {groupesEligiblesAff.map((g) => <option key={g.id} value={g.id}>{g.nom} ({formatClasse(g.niveau)})</option>)}
              </select>
            </label>
            <div className="form-actions">
              <button type="submit"><UserCheck size={16} /> Affecter</button>
            </div>
          </form>

          <div className="table-wrap">
            <table>
              <thead>
                <tr><th>Enseignant</th><th>Matière</th><th>Classe · Groupe</th><th>Statut</th><th className="col-actions">Actions</th></tr>
              </thead>
              <tbody>
                {affectations.map((a) => (
                  <tr key={a.id}>
                    <td><strong>{a.enseignant_nom}</strong></td>
                    <td><strong>{a.matiere}</strong><small className="sous-ligne">S{a.semestre} · Coef. {a.coefficient}</small></td>
                    <td><span className="badge">{formatClasse(a.classe)}{a.groupe_nom ? ` · ${a.groupe_nom}` : ''}</span></td>
                    <td><span className={`pastille ${a.actif ? 'ok' : 'ko'}`}>{a.actif ? 'Active' : 'Inactive'}</span></td>
                    <td>
                      <div className="actions">
                        <button type="button" className="btn-icone" title={a.actif ? 'Désactiver' : 'Activer'} onClick={() => basculerAff(a.id)}>
                          <Power size={16} />
                        </button>
                        <button type="button" className="btn-icone danger" title="Supprimer" onClick={() => supprimerAff(a.id)}>
                          <Trash2 size={16} />
                        </button>
                      </div>
                    </td>
                  </tr>
                ))}
                {affectations.length === 0 && (
                  <tr><td colSpan="5" className="vide">Aucune affectation enregistrée.</td></tr>
                )}
              </tbody>
            </table>
          </div>
        </>
      )}

      {onglet === 'inscriptions' && (
        <>
          {editIns && (
            <form onSubmit={sauverInscription} className="form">
              <div style={{ width: '100%' }}>
                <strong>Modifier l’inscription de {editIns.etudiant_nom}</strong>
              </div>
              <label className="champ">
                <span className="champ-label">Classe</span>
                <select value={editIns.classe} onChange={(e) => setEditIns({ ...editIns, classe: e.target.value, groupe_id: '' })}>
                  {CLASSES.map((c) => <option key={c} value={c}>{formatClasse(c)}</option>)}
                </select>
              </label>
              <label className="champ">
                <span className="champ-label">Groupe</span>
                <select value={editIns.groupe_id || ''} onChange={(e) => setEditIns({ ...editIns, groupe_id: e.target.value })}>
                  <option value="">Aucun groupe</option>
                  {groupes.filter((g) => g.niveau === editIns.classe && g.actif).map((g) => (
                    <option key={g.id} value={g.id}>{g.nom}</option>
                  ))}
                </select>
              </label>
              <label className="champ">
                <span className="champ-label">Matricule</span>
                <input type="text" value={editIns.matricule || ''} onChange={(e) => setEditIns({ ...editIns, matricule: e.target.value })} />
              </label>
              <label className="champ">
                <span className="champ-label">Statut</span>
                <select value={editIns.statut} onChange={(e) => setEditIns({ ...editIns, statut: e.target.value })}>
                  <option value="inscrit">Inscrit</option>
                  <option value="suspendu">Suspendu</option>
                  <option value="diplome">Diplômé</option>
                </select>
              </label>
              <div className="form-actions">
                <button type="submit">Enregistrer</button>
                <button type="button" className="btn-secondary" onClick={() => setEditIns(null)}>Annuler</button>
              </div>
            </form>
          )}

          <div className="recherche">
            <select value={filtreClasse} onChange={(e) => setFiltreClasse(e.target.value)}>
              <option value="">Toutes les classes</option>
              {CLASSES.map((c) => <option key={c} value={c}>{formatClasse(c)}</option>)}
            </select>
          </div>

          <div className="table-wrap">
            <table>
              <thead>
                <tr><th>Matricule</th><th>Étudiant</th><th>Année</th><th>Classe · Groupe</th><th>Statut</th><th className="col-actions">Modifier</th></tr>
              </thead>
              <tbody>
                {inscriptionsFiltrees.map((i) => (
                  <tr key={i.id}>
                    <td><code>{i.matricule}</code></td>
                    <td><strong>{i.etudiant_nom}</strong><small className="sous-ligne">{i.email}</small></td>
                    <td>{i.annee_libelle}</td>
                    <td><span className="badge">{formatClasse(i.classe)}{i.groupe_nom ? ` · ${i.groupe_nom}` : ''}</span></td>
                    <td><span className={`pastille ${i.statut === 'inscrit' ? 'ok' : ''}`}>{i.statut}</span></td>
                    <td>
                      <button
                        type="button"
                        className="btn-secondary"
                        style={{ padding: '.35rem .7rem', fontSize: '.82rem' }}
                        onClick={() => setEditIns({
                          id_etudiant: i.id_etudiant,
                          etudiant_nom: i.etudiant_nom,
                          annee_id: i.annee_id,
                          classe: i.classe,
                          groupe_id: i.groupe_id ? String(i.groupe_id) : '',
                          statut: i.statut,
                          matricule: i.matricule,
                        })}
                      >
                        Modifier
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </>
      )}
    </section>
  );
}
