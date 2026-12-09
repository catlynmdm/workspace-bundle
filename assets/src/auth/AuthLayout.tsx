import { bootstrap } from '../bootstrap';
import type { ReactNode } from 'react';
import { LocaleSelect } from '../components/Flag';
import { useI18n } from '../i18n';
import logoDark from '../design/logo-dark.svg';
import logoLight from '../design/logo-light.svg';
import background from '../design/login-background.jpg';

const LANGUAGES = ['en', 'de'];
const NAMES = { en: 'English', de: 'Deutsch' };

/** Brand panel on the left, the form card on the right; the panel drops away on small screens. */
export function AuthLayout({
  language,
  onLanguage,
  children,
}: {
  language: string;
  onLanguage: (language: string) => void;
  children: ReactNode;
}) {
  const { t } = useI18n();

  return (
    <div className="auth">
      <aside className="auth-hero" style={{ backgroundImage: `url(${background})` }}>
        <img className="auth-hero-logo" src={bootstrap.theme?.logo_inverse ?? logoDark} alt={bootstrap.title} />
        <div className="auth-hero-body">
          <h2>{t('auth.heroTitle')}</h2>
          <p>{t('auth.heroText')}</p>
          <ul className="auth-chips">
            <li>{t('auth.heroChip1')}</li>
            <li>{t('auth.heroChip2')}</li>
            <li>{t('auth.heroChip3')}</li>
          </ul>
        </div>
        <p className="auth-hero-foot">{t('auth.footer')}</p>
      </aside>
      <main className="auth-main">
        <div className="auth-card">
          <div className="auth-card-head">
            <img className="auth-logo" src={bootstrap.theme?.logo ?? logoLight} alt={bootstrap.title} />
            <LocaleSelect label={t('auth.language')} value={language} onChange={onLanguage} locales={LANGUAGES} names={NAMES} small />
          </div>
          {children}
        </div>
      </main>
    </div>
  );
}

export function AuthError({ message }: { message: string | null }) {
  if (!message) return null;
  return (
    <div className="auth-alert" role="alert">
      {message}
    </div>
  );
}
