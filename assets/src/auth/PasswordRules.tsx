import { bootstrap } from '../bootstrap';
import { useI18n } from '../i18n';
import type { MessageKey } from '../i18n/messages';
import { Icon } from '../layout/icons';

/** Same checks as the server's PasswordPolicy, so the user sees them while typing. */
export function brokenRules(password: string, username?: string): string[] {
  const p = bootstrap.passwordPolicy;
  const broken: string[] = [];
  if ([...password].length < p.min_length) broken.push('min_length');
  if (p.uppercase && !/\p{Lu}/u.test(password)) broken.push('uppercase');
  if (p.lowercase && !/\p{Ll}/u.test(password)) broken.push('lowercase');
  if (p.digit && !/\d/.test(password)) broken.push('digit');
  if (p.symbol && !/[^\p{L}\d]/u.test(password)) broken.push('symbol');
  if (username && password.toLowerCase().includes(username.toLowerCase())) broken.push('username');
  return broken;
}

export function PasswordRules({ password, username }: { password: string; username?: string }) {
  const { t } = useI18n();
  const p = bootstrap.passwordPolicy;
  const broken = brokenRules(password, username);
  const rules = ['min_length', ...(['uppercase', 'lowercase', 'digit', 'symbol'] as const).filter((r) => p[r])];
  if (username) rules.push('username');

  return (
    <div className="rules">
      <span>{t('auth.rules')}</span>
      <ul>
        {rules.map((rule) => {
          const ok = password !== '' && !broken.includes(rule);
          return (
            <li key={rule} className={ok ? 'ok' : undefined}>
              <Icon name={ok ? 'check' : 'chevronRight'} size={14} />
              {t(`auth.rule.${rule}` as MessageKey, { n: p.min_length })}
            </li>
          );
        })}
      </ul>
    </div>
  );
}
