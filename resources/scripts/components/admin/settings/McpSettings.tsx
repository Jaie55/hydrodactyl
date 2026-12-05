import { useState } from 'react';
import { toast } from 'sonner';
import { errorToMessage, parseValidationErrors } from '@/api/admin/errors';
import { type McpSettings as McpValues, updateSettings } from '@/api/admin/settings';
import { useSettings } from '@/api/admin/useSettings';
import { Field } from '@/components/admin/Field';
import Code from '@/components/elements/Code';
import CopyOnClick from '@/components/elements/CopyOnClick';
import Dropdown from '@/components/elements/Dropdown';
import Spinner from '@/components/elements/Spinner';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/i18n/I18nProvider';

const Toggle = ({ value, onChange }: { value: boolean; onChange: (value: boolean) => void }) => {
    const { t } = useTranslation();

    return (
        <Dropdown
            value={value ? 'true' : 'false'}
            onChange={(next) => onChange(next === 'true')}
            options={[
                { value: 'false', label: t('ui.common.disabled') },
                { value: 'true', label: t('ui.common.enabled') },
            ]}
        />
    );
};

const McpForm = ({ settings, onSaved }: { settings: McpValues; onSaved: () => void }) => {
    const { t } = useTranslation();
    const [enabled, setEnabled] = useState(settings['pterodactyl:mcp:enabled']);
    const [submitting, setSubmitting] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    const save = async () => {
        setSubmitting(true);
        setErrors({});

        try {
            await updateSettings('mcp', {
                'pterodactyl:mcp:enabled': String(enabled),
            });
            await onSaved();
            toast.success(t('ui.admin.settings.saved'));
        } catch (error) {
            setErrors(parseValidationErrors(error));
            toast.error(errorToMessage(error, t('ui.admin.settings.save_failed')));
        } finally {
            setSubmitting(false);
        }
    };

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                void save();
            }}
            className='space-y-4'
        >
            <div className='space-y-4 rounded-xl border border-mocha-400 bg-mocha-500 p-4'>
                <h2 className='text-sm font-semibold text-cream-50'>{t('ui.admin.settings.mcp_title')}</h2>
                <Field
                    label={t('ui.admin.common.status')}
                    error={errors['pterodactyl:mcp:enabled']}
                    hint={t('ui.admin.settings.mcp_hint')}
                >
                    <Toggle value={enabled} onChange={setEnabled} />
                </Field>

                <div>
                    <p className='mb-2 text-xs font-medium uppercase tracking-wide text-zinc-500'>
                        {t('ui.admin.settings.mcp_endpoint_label')}
                    </p>
                    <CopyOnClick text={`${window.location.origin}/mcp`}>
                        <Code>{window.location.origin}/mcp</Code>
                    </CopyOnClick>
                </div>
            </div>

            <div className='flex justify-end'>
                <Button type='submit' disabled={submitting}>
                    {t('ui.common.save')}
                </Button>
            </div>
        </form>
    );
};

const McpSettings = () => {
    const { data, mutate } = useSettings();

    if (!data) {
        return (
            <div className='flex items-center justify-center py-16'>
                <Spinner centered size={Spinner.Size.LARGE} />
            </div>
        );
    }

    return <McpForm settings={data.mcp} onSaved={mutate} />;
};

export default McpSettings;
