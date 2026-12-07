import { useEffect } from 'react';

// Fenêtre centrée : se ferme avec Échap, un clic à l'extérieur ou le bouton Fermer
export default function Modal({ onFermer, children }) {
  useEffect(() => {
    const touche = (e) => { if (e.key === 'Escape') onFermer(); };
    document.addEventListener('keydown', touche);
    const avant = document.body.style.overflow;
    document.body.style.overflow = 'hidden';        // la page derrière ne défile plus
    return () => {
      document.removeEventListener('keydown', touche);
      document.body.style.overflow = avant;
    };
  }, [onFermer]);

  return (
    <div className="modal-fond" onClick={onFermer}>
      <div className="modal" role="dialog" aria-modal="true" onClick={(e) => e.stopPropagation()}>
        {children}
      </div>
    </div>
  );
}
