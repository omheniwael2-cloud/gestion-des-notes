<?php
class ReponseTerminee extends Exception {
    public $donnees;
    public int $statut;

    public function __construct($donnees, int $statut = 200) {
        parent::__construct('Réponse terminée');
        $this->donnees = $donnees;
        $this->statut = $statut;
    }
}
