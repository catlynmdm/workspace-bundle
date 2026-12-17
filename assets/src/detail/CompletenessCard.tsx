import type { DetailPayload, ObjectCompleteness } from '../api/types';
import { useI18n } from '../i18n';
import { Icon } from '../layout/icons';
import { scoreTone } from '../components/CompletenessRing';
import { SectionHead } from './SectionHead';
import { LocaleLabel } from '../components/Flag';
import { catlynIcon } from '../components/catlynIcons';

interface Props {
  data: ObjectCompleteness;
  payload: DetailPayload;
  channel: string;
  locale: string;
  onPick: (channel: string, locale: string) => void;
  onJump: (field: string) => void;
}

/** Channel × locale matrix: a bar per pair with the required fields still missing, each a link to its field. */
export function CompletenessCard({ data, payload, channel, locale, onPick, onJump }: Props) {
  const { t } = useI18n();
  const locales = [...new Set(data.channels.flatMap((c) => c.activeLocales))];
  const score = (c: string, l: string) => data.scores.find((s) => s.channel === c && s.locale === l);
  const overall = data.scores.length ? Math.round(data.scores.reduce((sum, s) => sum + s.score, 0) / data.scores.length) : null;

  return (
    <section id="section-_completeness" className="detail-section" aria-labelledby="h-_completeness">
      <SectionHead id="_completeness" icon={catlynIcon('quality')} title={t("completeness.title")} sub={overall !== null ? t('completeness.overall', { score: overall }) : undefined} />
      <div className="section-body">
        <div className="table-scroll">
          <table className="cmatrix">
            <thead>
              <tr>
                <th scope="col">{t('app.channel')}</th>
                {locales.map((l) => (
                  <th key={l} scope="col">
                    <LocaleLabel locale={l} />
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {data.channels.map((c) => (
                <tr key={c.code}>
                  <th scope="row">{c.label ?? c.name}</th>
                  {locales.map((l) => {
                    const s = c.activeLocales.includes(l) ? score(c.code, l) : undefined;
                    const active = c.code === channel && l === locale;
                    if (!s) {
                      return (
                        <td key={l} className="muted">
                          —
                        </td>
                      );
                    }
                    return (
                      <td key={l} className={active ? 'is-active' : undefined}>
                        <button
                          type="button"
                          className={`cbar cbar-${scoreTone(s.score)}`}
                          aria-pressed={active}
                          aria-label={`${c.name} · ${l.toUpperCase()}: ${s.score}%`}
                          onClick={() => onPick(c.code, l)}
                        >
                          <span className="cbar-track">
                            <span className="cbar-fill" style={{ width: `${s.score}%` }} />
                          </span>
                          <span className="cbar-value">{s.score}%</span>
                        </button>
                        {s.missing.length === 0 ? (
                          <div className="cbar-note ok-text">
                            <Icon name="check" size={12} strokeWidth={2.4} /> {t('completeness.allFilledShort')}
                          </div>
                        ) : (
                          <div className="cbar-note">
                            <span className="muted">{t('completeness.missingLabel')}</span>
                            {s.missing.slice(0, 4).map((f) => (
                              <button key={f} type="button" className="chip chip-missing" onClick={() => onJump(f)}>
                                {payload.fields[f]?.title ?? f}
                              </button>
                            ))}
                            {s.missing.length > 4 && <span className="muted small">+{s.missing.length - 4}</span>}
                          </div>
                        )}
                      </td>
                    );
                  })}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        {!score(channel, locale) && <p className="muted small">{t('completeness.noRule')}</p>}
      </div>
    </section>
  );
}
