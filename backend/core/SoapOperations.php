<?php
class SoapOperations {
    public static function toutes(): array {
        return [
            'Login' => [
                'method' => 'POST', 'parts' => ['auth', 'login'], 'query' => false,
                'params' => ['role' => 'xsd:string', 'email' => 'xsd:string', 'password' => 'xsd:string'],
            ],
            'Inscription' => [
                'method' => 'POST', 'parts' => ['auth', 'register'], 'query' => false,
                'params' => [
                    'role' => 'xsd:string', 'nom' => 'xsd:string', 'prenom' => 'xsd:string',
                    'email' => 'xsd:string', 'cin' => 'xsd:string', 'password' => 'xsd:string',
                    'classe' => 'xsd:string', 'id_matiere' => 'xsd:int',
                ],
                'optional' => ['classe', 'id_matiere'],
            ],
            'MotDePasseOubli' => [
                'method' => 'POST', 'parts' => ['auth', 'mot-de-passe-oublie'], 'query' => false,
                'params' => ['role' => 'xsd:string', 'email' => 'xsd:string', 'cin' => 'xsd:string'],
            ],
            'ReinitialiserMotDePasse' => [
                'method' => 'POST', 'parts' => ['auth', 'reinitialiser-mot-de-passe'], 'query' => false,
                'params' => [
                    'role' => 'xsd:string', 'email' => 'xsd:string', 'cin' => 'xsd:string',
                    'code' => 'xsd:string', 'password' => 'xsd:string',
                ],
            ],
            'ModifierProfil' => [
                'method' => 'PUT', 'parts' => ['auth', 'profil'], 'query' => false,
                'params' => [
                    'nom' => 'xsd:string', 'prenom' => 'xsd:string', 'email' => 'xsd:string',
                    'cin' => 'xsd:string', 'password' => 'xsd:string', 'ancien_password' => 'xsd:string',
                ],
                'optional' => ['password', 'ancien_password'],
            ],
            'MatieresPubliques' => [
                'method' => 'GET', 'parts' => ['auth', 'matieres'], 'query' => false, 'params' => [],
            ],
            'Me' => [
                'method' => 'GET', 'parts' => ['auth', 'me'], 'query' => false, 'params' => [],
            ],
            'ListerEtudiants' => [
                'method' => 'GET', 'parts' => ['etudiants'], 'query' => true,
                'params' => ['q' => 'xsd:string', 'classe' => 'xsd:string'],
                'optional' => ['q', 'classe'],
            ],
            'DetailEtudiant' => [
                'method' => 'GET', 'parts' => ['etudiants', '{id}'], 'query' => false,
                'params' => ['id' => 'xsd:int'],
            ],
            'CreerEtudiant' => [
                'method' => 'POST', 'parts' => ['etudiants'], 'query' => false,
                'params' => [
                    'nom' => 'xsd:string', 'prenom' => 'xsd:string', 'classe' => 'xsd:string',
                    'email' => 'xsd:string', 'cin' => 'xsd:string', 'password' => 'xsd:string',
                ],
            ],
            'ModifierEtudiant' => [
                'method' => 'PUT', 'parts' => ['etudiants', '{id}'], 'query' => false,
                'params' => [
                    'id' => 'xsd:int', 'nom' => 'xsd:string', 'prenom' => 'xsd:string',
                    'classe' => 'xsd:string', 'email' => 'xsd:string', 'cin' => 'xsd:string',
                    'password' => 'xsd:string',
                ],
                'optional' => ['password'],
            ],
            'SupprimerEtudiant' => [
                'method' => 'DELETE', 'parts' => ['etudiants', '{id}'], 'query' => false,
                'params' => ['id' => 'xsd:int'],
            ],
            'MoyenneEtudiant' => [
                'method' => 'GET', 'parts' => ['etudiants', '{id}', 'moyenne'], 'query' => false,
                'params' => ['id' => 'xsd:int'],
            ],
            'NotesEtudiant' => [
                'method' => 'GET', 'parts' => ['etudiants', '{id}', 'notes'], 'query' => false,
                'params' => ['id' => 'xsd:int'],
            ],
            'ListerMatieres' => [
                'method' => 'GET', 'parts' => ['matieres'], 'query' => true,
                'params' => ['niveau' => 'xsd:string', 'semestre' => 'xsd:int'],
                'optional' => ['niveau', 'semestre'],
            ],
            'CreerMatiere' => [
                'method' => 'POST', 'parts' => ['matieres'], 'query' => false,
                'params' => [
                    'intitule' => 'xsd:string', 'coefficient' => 'xsd:decimal',
                    'niveau' => 'xsd:string', 'semestre' => 'xsd:int',
                ],
            ],
            'ModifierMatiere' => [
                'method' => 'PUT', 'parts' => ['matieres', '{id}'], 'query' => false,
                'params' => [
                    'id' => 'xsd:int', 'intitule' => 'xsd:string', 'coefficient' => 'xsd:decimal',
                    'niveau' => 'xsd:string', 'semestre' => 'xsd:int',
                ],
            ],
            'SupprimerMatiere' => [
                'method' => 'DELETE', 'parts' => ['matieres', '{id}'], 'query' => false,
                'params' => ['id' => 'xsd:int'],
            ],
            'ListerEnseignants' => [
                'method' => 'GET', 'parts' => ['enseignants'], 'query' => false, 'params' => [],
            ],
            'CreerEnseignant' => [
                'method' => 'POST', 'parts' => ['enseignants'], 'query' => false,
                'params' => [
                    'nom' => 'xsd:string', 'prenom' => 'xsd:string', 'email' => 'xsd:string',
                    'cin' => 'xsd:string', 'password' => 'xsd:string', 'id_matiere' => 'xsd:int',
                ],
            ],
            'ModifierEnseignant' => [
                'method' => 'PUT', 'parts' => ['enseignants', '{id}'], 'query' => false,
                'params' => [
                    'id' => 'xsd:int', 'nom' => 'xsd:string', 'prenom' => 'xsd:string',
                    'email' => 'xsd:string', 'cin' => 'xsd:string', 'id_matiere' => 'xsd:int',
                    'password' => 'xsd:string',
                ],
                'optional' => ['password'],
            ],
            'ValiderEnseignant' => [
                'method' => 'PUT', 'parts' => ['enseignants', '{id}', 'valider'], 'query' => false,
                'params' => ['id' => 'xsd:int'],
            ],
            'SupprimerEnseignant' => [
                'method' => 'DELETE', 'parts' => ['enseignants', '{id}'], 'query' => false,
                'params' => ['id' => 'xsd:int'],
            ],
            'CreerNote' => [
                'method' => 'POST', 'parts' => ['notes'], 'query' => false,
                'params' => [
                    'id_etudiant' => 'xsd:int', 'id_matiere' => 'xsd:int',
                    'type' => 'xsd:string', 'valeur' => 'xsd:decimal',
                ],
            ],
            'SupprimerNote' => [
                'method' => 'DELETE', 'parts' => ['notes', '{id}'], 'query' => false,
                'params' => ['id' => 'xsd:int'],
            ],
            'ApercuNotes' => [
                'method' => 'GET', 'parts' => ['notes', 'matieres'], 'query' => false, 'params' => [],
            ],
            'NotesParMatiere' => [
                'method' => 'GET', 'parts' => ['notes', 'matiere', '{idMatiere}'], 'query' => false,
                'params' => ['idMatiere' => 'xsd:int'],
            ],
            'ListerMoyennes' => [
                'method' => 'GET', 'parts' => ['moyennes'], 'query' => false, 'params' => [],
            ],
            'ListerNotifications' => [
                'method' => 'GET', 'parts' => ['notifications'], 'query' => true,
                'params' => ['non_lues' => 'xsd:string', 'limit' => 'xsd:int'],
                'optional' => ['non_lues', 'limit'],
            ],
            'CreerAnnonce' => [
                'method' => 'POST', 'parts' => ['notifications', 'annonce'], 'query' => false,
                'params' => ['cible' => 'xsd:string', 'message' => 'xsd:string'],
            ],
            'ToutLireNotifications' => [
                'method' => 'PUT', 'parts' => ['notifications', 'lues'], 'query' => false, 'params' => [],
            ],
            'LireNotification' => [
                'method' => 'PUT', 'parts' => ['notifications', '{id}', 'lue'], 'query' => false,
                'params' => ['id' => 'xsd:int'],
            ],

            // ---------- MODULE BULLETINS UNIVERSITAIRES ----------
            'ListerBulletins' => [
                'method' => 'GET', 'parts' => ['bulletins'], 'query' => true,
                'params' => [
                    'annee_id' => 'xsd:int', 'classe' => 'xsd:string',
                    'semestre' => 'xsd:int', 'id_etudiant' => 'xsd:int', 'statut' => 'xsd:string',
                ],
                'optional' => ['annee_id', 'classe', 'semestre', 'id_etudiant', 'statut'],
            ],
            'ApercuBulletin' => [
                'method' => 'GET', 'parts' => ['bulletins', 'apercu'], 'query' => true,
                'params' => ['id_etudiant' => 'xsd:int', 'semestre' => 'xsd:int', 'annee_id' => 'xsd:int'],
                'optional' => ['annee_id'],
            ],
            'DetailBulletin' => [
                'method' => 'GET', 'parts' => ['bulletins', '{id}'], 'query' => false,
                'params' => ['id' => 'xsd:int'],
            ],
            'GenererBulletin' => [
                'method' => 'POST', 'parts' => ['bulletins', 'generer'], 'query' => false,
                'params' => ['id_etudiant' => 'xsd:int', 'semestre' => 'xsd:int', 'annee_id' => 'xsd:int'],
                'optional' => ['annee_id'],
            ],
            'GenererBulletinsClasse' => [
                'method' => 'POST', 'parts' => ['bulletins', 'generer-classe'], 'query' => false,
                'params' => ['classe' => 'xsd:string', 'semestre' => 'xsd:int', 'annee_id' => 'xsd:int'],
                'optional' => ['annee_id'],
            ],
            'PublierBulletin' => [
                'method' => 'PUT', 'parts' => ['bulletins', '{id}', 'publier'], 'query' => false,
                'params' => ['id' => 'xsd:int'],
            ],
            'DepublierBulletin' => [
                'method' => 'PUT', 'parts' => ['bulletins', '{id}', 'depublier'], 'query' => false,
                'params' => ['id' => 'xsd:int'],
            ],
            'PublierBulletinsClasse' => [
                'method' => 'POST', 'parts' => ['bulletins', 'publier-classe'], 'query' => false,
                'params' => ['classe' => 'xsd:string', 'semestre' => 'xsd:int', 'annee_id' => 'xsd:int'],
                'optional' => ['annee_id'],
            ],
            'TelechargerBulletinPdf' => [
                'method' => 'GET', 'parts' => ['bulletins', '{id}', 'pdf'], 'query' => false,
                'params' => ['id' => 'xsd:int'],
            ],

            // ---------- MODULE GESTION DES ABSENCES ----------
            'ListerAbsences' => [
                'method' => 'GET', 'parts' => ['absences'], 'query' => true,
                'params' => [
                    'id_etudiant' => 'xsd:int', 'classe' => 'xsd:string', 'id_matiere' => 'xsd:int',
                    'id_enseignant' => 'xsd:int', 'statut' => 'xsd:string',
                    'date_debut' => 'xsd:string', 'date_fin' => 'xsd:string',
                ],
                'optional' => ['id_etudiant', 'classe', 'id_matiere', 'id_enseignant', 'statut', 'date_debut', 'date_fin'],
            ],
            'StatistiquesAbsences' => [
                'method' => 'GET', 'parts' => ['absences', 'statistiques'], 'query' => false, 'params' => [],
            ],
            'CreerAbsence' => [
                'method' => 'POST', 'parts' => ['absences'], 'query' => false,
                'params' => [
                    'id_etudiant' => 'xsd:int', 'id_matiere' => 'xsd:int', 'date_seance' => 'xsd:string',
                    'seance' => 'xsd:string', 'duree_heures' => 'xsd:decimal',
                    'type_seance' => 'xsd:string', 'motif' => 'xsd:string', 'id_enseignant' => 'xsd:int',
                ],
                'optional' => ['seance', 'duree_heures', 'type_seance', 'motif', 'id_enseignant'],
            ],
            'ModifierAbsence' => [
                'method' => 'PUT', 'parts' => ['absences', '{id}'], 'query' => false,
                'params' => [
                    'id' => 'xsd:int', 'id_etudiant' => 'xsd:int', 'id_matiere' => 'xsd:int',
                    'date_seance' => 'xsd:string', 'seance' => 'xsd:string',
                    'duree_heures' => 'xsd:decimal', 'type_seance' => 'xsd:string', 'motif' => 'xsd:string',
                ],
                'optional' => ['seance', 'duree_heures', 'type_seance', 'motif'],
            ],
            'SupprimerAbsence' => [
                'method' => 'DELETE', 'parts' => ['absences', '{id}'], 'query' => false,
                'params' => ['id' => 'xsd:int'],
            ],
            'JustifierAbsence' => [
                'method' => 'PUT', 'parts' => ['absences', '{id}', 'justifier'], 'query' => false,
                'params' => [
                    'id' => 'xsd:int', 'justification_texte' => 'xsd:string',
                    'justificatif_nom' => 'xsd:string', 'justificatif_mime' => 'xsd:string', 'justificatif_contenu' => 'xsd:string',
                ],
                'optional' => ['justificatif_nom', 'justificatif_mime', 'justificatif_contenu'],
            ],
            'StatuerJustificatif' => [
                'method' => 'PUT', 'parts' => ['absences', '{id}', 'statuer'], 'query' => false,
                'params' => ['id' => 'xsd:int', 'statut' => 'xsd:string', 'decision_admin_note' => 'xsd:string'],
                'optional' => ['decision_admin_note'],
            ],
            'TelechargerJustificatif' => [
                'method' => 'GET', 'parts' => ['absences', '{id}', 'justificatif'], 'query' => false,
                'params' => ['id' => 'xsd:int'],
            ],

            // ---------- MODULE GESTION ACADÉMIQUE ----------
            'ListerAnnees' => [
                'method' => 'GET', 'parts' => ['academique', 'annees'], 'query' => false, 'params' => [],
            ],
            'CreerAnnee' => [
                'method' => 'POST', 'parts' => ['academique', 'annees'], 'query' => false,
                'params' => ['libelle' => 'xsd:string', 'date_debut' => 'xsd:string', 'date_fin' => 'xsd:string', 'est_courante' => 'xsd:boolean'],
                'optional' => ['date_debut', 'date_fin', 'est_courante'],
            ],
            'ModifierAnnee' => [
                'method' => 'PUT', 'parts' => ['academique', 'annees', '{id}'], 'query' => false,
                'params' => ['id' => 'xsd:int', 'libelle' => 'xsd:string', 'date_debut' => 'xsd:string', 'date_fin' => 'xsd:string', 'actif' => 'xsd:boolean'],
                'optional' => ['libelle', 'date_debut', 'date_fin', 'actif'],
            ],
            'ActiverAnneeCourante' => [
                'method' => 'PUT', 'parts' => ['academique', 'annees', '{id}', 'courante'], 'query' => false,
                'params' => ['id' => 'xsd:int'],
            ],
            'ListerGroupes' => [
                'method' => 'GET', 'parts' => ['academique', 'groupes'], 'query' => false, 'params' => [],
            ],
            'CreerGroupe' => [
                'method' => 'POST', 'parts' => ['academique', 'groupes'], 'query' => false,
                'params' => ['nom' => 'xsd:string', 'niveau' => 'xsd:string', 'annee_id' => 'xsd:int'],
                'optional' => ['annee_id'],
            ],
            'ModifierGroupe' => [
                'method' => 'PUT', 'parts' => ['academique', 'groupes', '{id}'], 'query' => false,
                'params' => ['id' => 'xsd:int', 'nom' => 'xsd:string', 'niveau' => 'xsd:string', 'actif' => 'xsd:boolean'],
                'optional' => ['nom', 'niveau', 'actif'],
            ],
            'ListerInscriptions' => [
                'method' => 'GET', 'parts' => ['academique', 'inscriptions'], 'query' => true,
                'params' => ['annee_id' => 'xsd:int', 'classe' => 'xsd:string'],
                'optional' => ['annee_id', 'classe'],
            ],
            'EnregistrerInscription' => [
                'method' => 'POST', 'parts' => ['academique', 'inscriptions'], 'query' => false,
                'params' => ['id_etudiant' => 'xsd:int', 'annee_id' => 'xsd:int', 'classe' => 'xsd:string', 'groupe_id' => 'xsd:int', 'statut' => 'xsd:string', 'matricule' => 'xsd:string'],
                'optional' => ['groupe_id', 'statut', 'matricule'],
            ],
            'ListerAffectations' => [
                'method' => 'GET', 'parts' => ['academique', 'affectations'], 'query' => false, 'params' => [],
            ],
            'CreerAffectation' => [
                'method' => 'POST', 'parts' => ['academique', 'affectations'], 'query' => false,
                'params' => ['id_enseignant' => 'xsd:int', 'id_matiere' => 'xsd:int', 'classe' => 'xsd:string', 'groupe_id' => 'xsd:int', 'annee_id' => 'xsd:int'],
                'optional' => ['classe', 'groupe_id', 'annee_id'],
            ],
            'BasculerAffectation' => [
                'method' => 'PUT', 'parts' => ['academique', 'affectations', '{id}', 'basculer'], 'query' => false,
                'params' => ['id' => 'xsd:int'],
            ],
            'SupprimerAffectation' => [
                'method' => 'DELETE', 'parts' => ['academique', 'affectations', '{id}'], 'query' => false,
                'params' => ['id' => 'xsd:int'],
            ],
            'BasculerMatiere' => [
                'method' => 'PUT', 'parts' => ['academique', 'matieres', '{id}', 'basculer'], 'query' => false,
                'params' => ['id' => 'xsd:int'],
            ],

            // ---------- MODULE STATISTIQUES AVANCÉES ----------
            'StatistiquesGlobales' => [
                'method' => 'GET', 'parts' => ['statistiques'], 'query' => true,
                'params' => ['classe' => 'xsd:string', 'semestre' => 'xsd:int'],
                'optional' => ['classe', 'semestre'],
            ],

            // ---------- MODULE SÉCURITÉ, TRAÇABILITÉ & SAUVEGARDE ----------
            'HistoriqueNotes' => [
                'method' => 'GET', 'parts' => ['securite', 'historique-notes'], 'query' => true,
                'params' => ['id_etudiant' => 'xsd:int', 'id_matiere' => 'xsd:int'],
                'optional' => ['id_etudiant', 'id_matiere'],
            ],
            'JournalAudit' => [
                'method' => 'GET', 'parts' => ['securite', 'journal'], 'query' => true,
                'params' => ['action_filtre' => 'xsd:string'],
                'optional' => ['action_filtre'],
            ],
            'ListerSauvegardes' => [
                'method' => 'GET', 'parts' => ['securite', 'sauvegardes'], 'query' => false, 'params' => [],
            ],
            'CreerSauvegarde' => [
                'method' => 'POST', 'parts' => ['securite', 'sauvegardes'], 'query' => false, 'params' => [],
            ],
            'RestaurerSauvegarde' => [
                'method' => 'POST', 'parts' => ['securite', 'restaurer'], 'query' => false,
                'params' => ['nom' => 'xsd:string'],
            ],
        ];
    }
}
