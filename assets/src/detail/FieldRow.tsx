import * as Tooltip from '@radix-ui/react-tooltip';
import type { DetailField } from '../api/types';
import { useI18n } from '../i18n';
import { Icon } from '../layout/icons';
import type { MessageKey } from '../i18n/messages';
import { getFieldTypeUi, isEmpty, resolveFieldUi } from '../fields/registry';

/** Types that bring their own cards; their label goes on top instead of beside them. */
const STACKED = ['objectbricks', 'fieldcollections', 'classificationstore', 'block'];

export function fieldIsEmpty(field: DetailField, value: unknown): boolean {
  const ui = getFieldTypeUi(field.type);
  return (ui?.isEmpty ?? isEmpty)(value);
}

export function fieldIsWide(field: DetailField): boolean {
  const wide = getFieldTypeUi(field.type)?.wide;
  return typeof wide === 'function' ? wide(field) : !!wide;
}

interface Props {
  field: DetailField;
  value: unknown;
  editing: boolean;
  dirty: boolean;
  error?: string;
  className: string;
  locale: string;
  objectId: number | null;
  /** Without the label, e.g. inside a tab that already names the field. */
  bare?: boolean;
  onChange: (value: unknown) => void;
}

/** One attribute: label with badges, then either the read-only view or the editor. */
export function FieldRow({ field, value, editing, dirty, error, className, locale, bare, onChange }: Props) {
  const i18n = useI18n();
  const { t } = i18n;
  const ui = getFieldTypeUi(field.type);
  const id = `f-${field.name}`;
  const canEdit = editing && field.access.edit && !!ui?.editor;
  const locked = editing && !canEdit;
  const lockReason = !field.access.edit ? t(`detail.lock.${field.access.reason ?? "readonly"}` as MessageKey) : t('detail.lock.unsupported');

  let body;
  if (!field.supported) {
    body = <span className="muted">{t('detail.unsupported')}</span>;
  } else if (canEdit) {
    body = ui!.editor!({ id, value, field, i18n, className, locale, onChange, invalid: !!error });
  } else if (ui?.view) {
    body = ui.view({ value, field, i18n, className, locale });
  } else {
    body = resolveFieldUi(field).cell({ value, field, i18n });
  }

  return (
    <div className={`field-row${fieldIsWide(field) ? ' is-wide' : ''}${bare ? ' is-bare' : ''}${error ? ' has-error' : ''}${dirty ? ' is-dirty' : ''}${STACKED.includes(field.type) ? ' is-stacked' : ''}`} data-field={field.name}>
      <div className={bare ? 'sr-only' : 'field-label'}>
        <label htmlFor={canEdit ? id : undefined}>{field.title}</label>
        {field.mandatory && <span className="badge badge-req" title={t('detail.required')}>{t('detail.req')}</span>}
        {field.localized && <span className="badge badge-locale">{locale.toUpperCase()}</span>}
        {(locked || field.access.reason === 'language' || field.access.reason === 'permission') && !canEdit && field.supported && (
          <Tooltip.Root>
            <Tooltip.Trigger asChild>
              <span className="lock" aria-label={lockReason} tabIndex={0}>
                <Icon name="lock" size={12} />
              </span>
            </Tooltip.Trigger>
            <Tooltip.Portal>
              <Tooltip.Content className="tooltip" sideOffset={4}>
                {lockReason}
              </Tooltip.Content>
            </Tooltip.Portal>
          </Tooltip.Root>
        )}
        {field.tooltip && (
          <span className="field-hint muted" title={field.tooltip}>
            <Icon name="info" size={13} />
          </span>
        )}
      </div>
      <div className="field-value">{body}</div>
      {error && (
        <div className="field-error" role="alert">
          {error}
        </div>
      )}
    </div>
  );
}
