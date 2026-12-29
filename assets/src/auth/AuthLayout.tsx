import { bootstrap } from '../bootstrap';
import type { ReactNode } from 'react';
import { LocaleSelect } from '../components/Flag';
import { useI18n, LANGUAGE_NAMES } from '../i18n';
import logoLight from '../design/logo-light.svg';
import logoDark from '../design/logo-dark.svg';
import background from '../design/login-background.jpg';

/* deep brand panel: the illustration sits under a navy wash (design tokens) so the white copy stays crisp */
const heroBackground = `linear-gradient(152deg, color-mix(in srgb, var(--c-navy) 94%, transparent) 0%, color-mix(in srgb, var(--c-navy-2) 88%, transparent) 100%), url(${background})`;

/** The form card on the left, the dark brand panel on the right; the panel drops away on small screens. */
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
      <aside className="auth-hero" style={{ backgroundImage: heroBackground }}>
        <img className="auth-hero-logo" src={bootstrap.theme?.logo_inverse ?? logoDark} alt={bootstrap.title} />
        <div className="auth-hero-main">
          <div className="auth-hero-body">
            <h2>{t('auth.heroTitle')}</h2>
            <p>{t('auth.heroText')}</p>
          </div>
          {/* decorative product snapshot: pure CSS, no figures */}
          <div className="auth-dash" aria-hidden="true">
            <div className="auth-dash-bars">
              {[52, 68, 45, 80, 61, 94, 73].map((h, i) => (
                <span key={i} className={i === 5 ? 'is-peak' : undefined} style={{ height: `${h}%` }} />
              ))}
            </div>
            <ul className="auth-dash-foot">
              <li>{t('auth.heroChip1')}</li>
              <li>{t('auth.heroChip2')}</li>
              <li>{t('auth.heroChip3')}</li>
            </ul>
          </div>
        </div>
        <p className="auth-hero-foot">{t('auth.footer')}</p>
      </aside>
      <main className="auth-main">
        <div className="auth-card">
          <div className="auth-card-head">
            <img className="auth-logo" src={bootstrap.theme?.logo ?? logoLight} alt={bootstrap.title} />
            {!bootstrap.languageLocked && (
              <LocaleSelect label={t('auth.language')} value={language} onChange={onLanguage} locales={bootstrap.uiLanguages} names={LANGUAGE_NAMES} small />
            )}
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
