// Graphiques SVG responsives et accessibles alimentés exclusivement par les données réelles du backend

export function GraphiqueBarres({ items, maxValeur = 20, unite = '/20', hauteur = 210 }) {
  const valides = (items || []).filter((it) => it.valeur !== null && it.valeur !== undefined);
  if (!valides.length) {
    return <p className="vide" style={{ padding: '1.25rem' }}>Aucune donnée exploitable pour ce graphique.</p>;
  }

  return (
    <div className="chart-barres" style={{ minHeight: `${hauteur}px` }}>
      {valides.map((it, idx) => {
        const pct = Math.max(0, Math.min(100, (Number(it.valeur) / maxValeur) * 100));
        const couleur = it.couleur || (Number(it.valeur) >= maxValeur / 2 ? 'var(--primary)' : 'var(--ko)');
        return (
          <div key={`${it.label}-${idx}`} className="chart-barre-ligne" title={`${it.label} : ${it.valeur}${unite}`}>
            <div className="chart-barre-info">
              <span className="chart-barre-label">{it.label}</span>
              <strong className="chart-barre-val">{Number(it.valeur).toFixed(it.decimales ?? 2)}{unite}</strong>
            </div>
            <div className="chart-barre-piste">
              <div className="chart-barre-rempli" style={{ width: `${pct}%`, background: couleur }} />
            </div>
            {it.sousLabel && <small className="chart-barre-sous">{it.sousLabel}</small>}
          </div>
        );
      })}
    </div>
  );
}

export function GraphiqueDonutReussite({ admis = 0, ajournes = 0, taux = null }) {
  const total = admis + ajournes;
  if (total === 0) {
    return <p className="vide" style={{ padding: '1.25rem' }}>Aucun étudiant évalué.</p>;
  }
  const pct = taux !== null ? taux : Math.round((admis * 1000) / total) / 10;
  const r = 46;
  const circ = 2 * Math.PI * r;
  const dash = (pct / 100) * circ;

  return (
    <div className="chart-donut-wrap">
      <svg viewBox="0 0 120 120" className="chart-donut-svg" role="img" aria-label={`Taux de réussite ${pct}%`}>
        <circle cx="60" cy="60" r={r} fill="none" stroke="var(--border)" strokeWidth="12" />
        <circle
          cx="60"
          cy="60"
          r={r}
          fill="none"
          stroke="var(--teal)"
          strokeWidth="12"
          strokeDasharray={`${dash} ${circ}`}
          strokeLinecap="round"
          transform="rotate(-90 60 60)"
        />
        <text x="60" y="57" textAnchor="middle" className="chart-donut-pct">{pct}%</text>
        <text x="60" y="73" textAnchor="middle" className="chart-donut-sub">réussite</text>
      </svg>
      <div className="chart-donut-legende">
        <div><span className="dot ok" /><strong>{admis}</strong> admis</div>
        <div><span className="dot ko" /><strong>{ajournes}</strong> ajourné(s)</div>
        <small>Total évalués : {total}</small>
      </div>
    </div>
  );
}

export function GraphiqueEvolution({ points, maxValeur = 20 }) {
  const valides = (points || []).filter((p) => p.valeur !== null && p.valeur !== undefined);
  if (!valides.length) {
    return <p className="vide" style={{ padding: '1.25rem' }}>Pas assez de semestres évalués pour tracer une évolution.</p>;
  }

  const w = 460;
  const h = 175;
  const padX = 36;
  const padY = 22;
  const usableW = w - padX * 2;
  const usableH = h - padY * 2;

  const coords = valides.map((p, i) => {
    const x = valides.length === 1 ? w / 2 : padX + (i / (valides.length - 1)) * usableW;
    const y = padY + usableH - (Math.max(0, Math.min(maxValeur, Number(p.valeur))) / maxValeur) * usableH;
    return { ...p, x, y };
  });

  const path = coords.map((c, i) => `${i === 0 ? 'M' : 'L'} ${c.x.toFixed(1)} ${c.y.toFixed(1)}`).join(' ');

  return (
    <div className="chart-svg-wrap">
      <svg viewBox={`0 0 ${w} ${h}`} className="chart-evol-svg" role="img" aria-label="Évolution des résultats">
        {[0, 10, 20].map((v) => {
          const y = padY + usableH - (v / maxValeur) * usableH;
          return (
            <g key={v}>
              <line x1={padX} y1={y} x2={w - padX} y2={y} stroke="var(--border)" strokeDasharray={v === 10 ? '4 4' : undefined} />
              <text x="6" y={y + 4} className="chart-axe-txt">{v}</text>
            </g>
          );
        })}
        {coords.length > 1 && <path d={path} fill="none" stroke="var(--primary)" strokeWidth="3" strokeLinecap="round" />}
        {coords.map((c) => (
          <g key={c.label}>
            <circle cx={c.x} cy={c.y} r="5.5" fill="var(--card)" stroke="var(--primary)" strokeWidth="3" />
            <text x={c.x} y={c.y - 10} textAnchor="middle" className="chart-val-txt">{Number(c.valeur).toFixed(2)}</text>
            <text x={c.x} y={h - 4} textAnchor="middle" className="chart-axe-txt">{c.label}</text>
          </g>
        ))}
      </svg>
    </div>
  );
}
