import { useState } from 'react';

// Gestion des erreurs d'un formulaire : une erreur par champ (case rouge) + un message général
export default function useErreurs(champsConnus) {
  const [erreurs, setErreurs] = useState({});
  const [general, setGeneral] = useState('');

  const effacer = (champ) => setErreurs((e) => {
    if (!e[champ]) return e;
    const suite = { ...e };
    delete suite[champ];
    return suite;
  });
  const reset = () => { setErreurs({}); setGeneral(''); };

  // Erreur renvoyée par l'API : elle désigne un champ si possible
  const depuisServeur = (err) => {
    if (err.champ && champsConnus.includes(err.champ)) setErreurs({ [err.champ]: err.message });
    else setGeneral(err.message);
  };

  return { erreurs, general, setErreurs, setGeneral, effacer, reset, depuisServeur };
}
