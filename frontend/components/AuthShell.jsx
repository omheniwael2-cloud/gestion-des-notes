import React, { useState } from 'react';
import { Link } from 'react-router-dom';
import { ArrowLeft } from 'lucide-react';

export default function AuthShell({ children }) {
  const [hovered, setHovered] = useState(false);

  return (
    <div
      style={{
        minHeight: '100vh',
        width: '100%',
        display: 'flex',
        flexDirection: 'column',
        alignItems: 'center',
        justifyContent: 'center',
        padding: '24px 16px',
        boxSizing: 'border-box',
        background:
          'radial-gradient(circle at 15% 20%, rgba(251, 191, 36, 0.16) 0%, transparent 42%), radial-gradient(circle at 88% 82%, rgba(224, 242, 254, 0.25) 0%, transparent 48%), linear-gradient(135deg, #0f3b6e 0%, #0072b8 55%, #0ea5e9 100%)',
      }}
    >
      <div style={{ width: '100%', maxWidth: '460px', marginBottom: '14px' }}>
        <Link
          to="/"
          onMouseEnter={() => setHovered(true)}
          onMouseLeave={() => setHovered(false)}
          style={{
            display: 'inline-flex',
            alignItems: 'center',
            gap: '8px',
            padding: '8px 14px',
            borderRadius: '10px',
            background: hovered ? 'rgba(251, 191, 36, 0.22)' : 'rgba(255, 255, 255, 0.16)',
            border: hovered ? '1px solid rgba(251, 191, 36, 0.75)' : '1px solid rgba(255, 255, 255, 0.32)',
            color: hovered ? '#fde047' : '#ffffff',
            fontSize: '13px',
            fontWeight: 700,
            textDecoration: 'none',
            boxShadow: '0 6px 18px rgba(15, 59, 110, 0.22)',
            transition: 'all 0.2s ease',
          }}
        >
          <ArrowLeft size={16} />
          <span>Retour à l&apos;accueil</span>
        </Link>
      </div>

      <div
        style={{
          width: '100%',
          maxWidth: '460px',
          background: '#ffffff',
          borderRadius: '24px',
          padding: '28px',
          boxSizing: 'border-box',
          boxShadow: '0 24px 60px rgba(15, 59, 110, 0.28)',
          border: '1px solid rgba(255, 255, 255, 0.7)',
          color: '#0f172a',
        }}
      >
        {children}
      </div>
    </div>
  );
}