import { ChevronDown } from '@gravity-ui/icons';
import { useStoreState } from 'easy-peasy';
import { Field, Form, Formik, type FormikHelpers, useField } from 'formik';
import { useMemo, useState } from 'react';
import { object, string } from 'yup';
import { Checkbox } from '@/components/elements/CheckboxNew';
import { Dialog } from '@/components/elements/dialog';
import FormikFieldWrapper from '@/components/elements/FormikFieldWrapper';
import Input from '@/components/elements/Input';
import SpinnerOverlay from '@/components/elements/SpinnerOverlay';
import { useTranslation } from '@/i18n/I18nProvider';
import { mcpScopeKey } from '@/lib/mcp';

interface CreateValues {
    description: string;
    allowedIps: string;
    mcpScopes: string[];
    mcpOnly: boolean;
}

const MCP_SCOPES = ['read', 'write', 'destructive', 'admin'];

const McpOnlyCheckbox = () => {
    const { t } = useTranslation();
    const [field, , helpers] = useField<boolean>('mcpOnly');

    return (
        <div className='mt-3 rounded-lg border border-mocha-400/60 bg-mocha-500/30 p-3'>
            <label htmlFor='mcp-only' className='flex cursor-pointer items-start gap-2'>
                <Checkbox
                    id='mcp-only'
                    checked={field.value}
                    onCheckedChange={(value) => helpers.setValue(value === true)}
                />
                <span className='min-w-0'>
                    <span className='block text-sm font-medium text-zinc-200'>
                        {t('ui.account.api_keys.mcp_only_label')}
                    </span>
                    <span className='mt-0.5 block text-xs text-zinc-400'>
                        {t('ui.account.api_keys.mcp_only_helper')}
                    </span>
                </span>
            </label>
        </div>
    );
};

const ScopeCheckbox = ({ scope }: { scope: string }) => {
    const { t } = useTranslation();
    const [field, , helpers] = useField<string[]>('mcpScopes');
    const [, , mcpOnlyHelpers] = useField<boolean>('mcpOnly');
    const checked = field.value.includes(scope);

    return (
        <label htmlFor={`mcp-scope-${scope}`} className='flex cursor-pointer items-center gap-2 text-sm text-zinc-200'>
            <Checkbox
                id={`mcp-scope-${scope}`}
                checked={checked}
                onCheckedChange={(value) => {
                    const next =
                        value === true ? [...field.value, scope] : field.value.filter((item) => item !== scope);
                    helpers.setValue(next);

                    if (value === true) {
                        mcpOnlyHelpers.setValue(true);
                    } else if (next.length === 0) {
                        mcpOnlyHelpers.setValue(false);
                    }
                }}
            />
            {t(mcpScopeKey(scope))}
        </label>
    );
};

interface CreateApiKeyModalProps {
    open: boolean;
    onClose: () => void;
    onSubmit: (values: CreateValues, helpers: FormikHelpers<CreateValues>) => void;
    isSubmitting?: boolean;
}

export default function CreateApiKeyModal({ open, onClose, onSubmit, isSubmitting = false }: CreateApiKeyModalProps) {
    const { t } = useTranslation();
    const rootAdmin = useStoreState((state) => state.user.data?.rootAdmin ?? false);
    const availableScopes = rootAdmin ? MCP_SCOPES : MCP_SCOPES.filter((scope) => scope !== 'admin');
    const [showMcpScopes, setShowMcpScopes] = useState(false);

    const validationSchema = useMemo(
        () =>
            object().shape({
                description: string()
                    .required(t('ui.account.api_keys.description_required'))
                    .min(4, t('ui.account.api_keys.description_min')),
                allowedIps: string(),
            }),
        [t],
    );

    return (
        <Dialog.Confirm
            open={open}
            onClose={onClose}
            title={t('ui.account.api_keys.create')}
            confirm={t('ui.account.api_keys.create_confirm')}
            onConfirmed={() => {
                // Trigger form submission programmatically
                const form = document.getElementById('create-api-form') as HTMLFormElement;
                if (form) {
                    const submitButton = form.querySelector('button[type="submit"]') as HTMLButtonElement;
                    if (submitButton) submitButton.click();
                }
            }}
            // Optional: disable confirm button while submitting
            confirmDisabled={isSubmitting}
        >
            <Formik
                initialValues={{
                    description: '',
                    allowedIps: '',
                    mcpScopes: availableScopes.includes('read') ? ['read'] : [],
                    mcpOnly: false,
                }}
                validationSchema={validationSchema}
                onSubmit={onSubmit}
            >
                {({ isSubmitting: formikIsSubmitting, setFieldValue }) => (
                    <Form id='create-api-form' className='space-y-4'>
                        <SpinnerOverlay visible={formikIsSubmitting || isSubmitting} />

                        <FormikFieldWrapper
                            label={t('ui.account.api_keys.description_label')}
                            name='description'
                            description={t('ui.account.api_keys.description_helper')}
                        >
                            <Field name='description' as={Input} className='w-full' autoFocus />
                        </FormikFieldWrapper>

                        <FormikFieldWrapper
                            label={t('ui.account.api_keys.allowed_ips_label')}
                            name='allowedIps'
                            description={t('ui.account.api_keys.allowed_ips_helper')}
                        >
                            <Field
                                name='allowedIps'
                                as='textarea'
                                rows={4}
                                className='w-full rounded bg-[#ffffff0d] border border-[#ffffff12] p-3 text-sm text-zinc-100 focus:outline-none focus:border-blue-500'
                            />
                        </FormikFieldWrapper>

                        <div className='rounded-lg border border-mocha-400/60 bg-mocha-500/30'>
                            <button
                                type='button'
                                aria-expanded={showMcpScopes}
                                onClick={() => {
                                    const next = !showMcpScopes;
                                    setShowMcpScopes(next);

                                    if (next) {
                                        setFieldValue('mcpOnly', true);
                                    }
                                }}
                                className='flex w-full items-start justify-between gap-3 p-3 text-left'
                            >
                                <span className='min-w-0'>
                                    <span className='block text-sm font-medium text-zinc-200'>
                                        {t('ui.account.api_keys.mcp_advanced_label')}
                                    </span>
                                    <span className='mt-0.5 block text-xs text-zinc-400'>
                                        {t('ui.account.api_keys.mcp_advanced_helper')}
                                    </span>
                                </span>
                                <ChevronDown
                                    width={18}
                                    height={18}
                                    className={
                                        showMcpScopes
                                            ? 'mt-0.5 shrink-0 rotate-180 transition-transform'
                                            : 'mt-0.5 shrink-0 transition-transform'
                                    }
                                />
                            </button>

                            {showMcpScopes && (
                                <div className='border-t border-mocha-400/60 p-3'>
                                    <p className='mb-3 text-xs text-zinc-400'>
                                        {t('ui.account.api_keys.mcp_scopes_helper')}
                                    </p>
                                    <div className='grid grid-cols-1 gap-2 sm:grid-cols-2'>
                                        {availableScopes.map((scope) => (
                                            <ScopeCheckbox key={scope} scope={scope} />
                                        ))}
                                    </div>
                                </div>
                            )}
                        </div>

                        <McpOnlyCheckbox />

                        {/* Hidden submit button — triggered by Dialog confirm */}
                        <button type='submit' className='hidden' />
                    </Form>
                )}
            </Formik>
        </Dialog.Confirm>
    );
}
