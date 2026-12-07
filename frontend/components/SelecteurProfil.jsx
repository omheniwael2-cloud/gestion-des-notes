import { Lock } from 'lucide-react';

// Choix du profil. Dès que l'utilisateur commence à remplir le formulaire (`verrouille`),
// les autres profils sont grisés et ne sont plus cliquables.
export default function SelecteurProfil({ profils, valeur, onChoisir, verrouille }) {
  return (
    <div>
      <div className="profils" role="radiogroup" aria-label="Profil">
        {profils.map((p) => {
          const actif = valeur === p.valeur;
          const grise = verrouille && !actif;
          return (
            <button key={p.valeur} type="button" role="radio" aria-checked={actif}
                    disabled={grise} title={grise ? 'Videz le formulaire pour changer de profil' : undefined}
                    className={actif ? 'profil actif' : 'profil'}
                    onClick={() => onChoisir(p.valeur)}>
              {grise && <Lock size={13} />}{p.label}
            </button>
          );
        })}
      </div>
      {verrouille && <p className="astuce">Pour changer de profil, videz d'abord les champs du formulaire.</p>}
    </div>
  );
}
