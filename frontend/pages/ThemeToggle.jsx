import { Moon, Sun } from 'lucide-react';
import { usePreferences } from '../context/PreferencesContext.jsx';

export default function ThemeToggle() {
  const { theme, basculerTheme, t } = usePreferences();
  const estSombre = theme === 'dark';

  return (
    <button
      type="button"
      onClick={basculerTheme}
      className="btn-icone sombre"
      aria-label={estSombre ? t('theme.versClair') : t('theme.versSombre')}
      title={estSombre ? t('theme.clair') : t('theme.sombre')}
    >
      {estSombre ? <Sun size={18} /> : <Moon size={18} />}
    </button>
  );
}
