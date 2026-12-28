import { Formik, type FormikHelpers } from 'formik';
import { useEffect } from 'react';
import { useLocation, useParams } from 'react-router-dom';
import { object, ref, string } from 'yup';
import performPasswordReset from '@/api/auth/performPasswordReset';
import LoginFormContainer, { TitleSection } from '@/components/auth/LoginFormContainer';
import Button from '@/components/elements/Button';
import Captcha, { getCaptchaResponse } from '@/components/elements/Captcha';
import Field from '@/components/elements/Field';
import { useTranslation } from '@/i18n/I18nProvider';
import CaptchaManager from '@/lib/captcha';

import useFlash from '@/plugins/useFlash';

import SecondaryLink from '../ui/secondary-link';

interface Values {
    email: string;
    password: string;
    password_confirmation: string;
}

function ResetPasswordContainer() {
    const { clearFlashes, clearAndAddHttpError } = useFlash();
    const { t } = useTranslation();
    const { search } = useLocation();
    const email = new URLSearchParams(search).get('email') || '';

    useEffect(() => {
        clearFlashes();
    }, [clearFlashes]);

    const params = useParams<'token'>();

    const submit = (
        { email: submittedEmail, password, password_confirmation }: Values,
        { setSubmitting }: FormikHelpers<Values>,
    ) => {
        clearFlashes();

        // Get captcha response if enabled
        const captchaResponse = getCaptchaResponse();

        let resetData: Record<string, unknown> = {
            token: params.token ?? '',
            password,
            password_confirmation,
        };
        if (CaptchaManager.isEnabled()) {
            const fieldName = CaptchaManager.getProviderInstance().getResponseFieldName();

            if (fieldName) {
                if (captchaResponse) {
                    resetData = {
                        ...resetData,
                        [fieldName]: captchaResponse,
                    };
                } else {
                    clearAndAddHttpError({
                        error: new Error(t('ui.auth.captcha.verification_required')),
                    });
                    setSubmitting(false);
                    return;
                }
            }
        }

        performPasswordReset(submittedEmail, resetData)
            .then(() => {
                // @ts-expect-error this is valid
                window.location = '/';
            })
            .catch((error) => {
                console.error(error);

                setSubmitting(false);
                clearAndAddHttpError({
                    error: new Error(error),
                });
            });
    };

    return (
        <Formik
            onSubmit={submit}
            initialValues={{
                email,
                password: '',
                password_confirmation: '',
            }}
            validationSchema={object().shape({
                password: string()
                    .required(t('ui.auth.reset_password.password_required'))
                    .min(8, t('ui.auth.reset_password.password_min')),
                password_confirmation: string()
                    .required(t('ui.auth.reset_password.password_mismatch'))
                    .oneOf([ref('password')], t('ui.auth.reset_password.password_mismatch')),
            })}
        >
            {({ isSubmitting }) => (
                <LoginFormContainer className='mx-auto flex w-full max-w-md flex-col gap-6 rounded-2xl border border-cream-500/10 bg-bg-raised p-8 shadow-xl shadow-black/40'>
                    <TitleSection title={t('ui.auth.reset_password.title')} />
                    <Field id='email' type='email' label={t('ui.auth.email_label')} name='email' disabled />
                    <Field
                        id='password'
                        label={t('ui.auth.reset_password.new_password_label')}
                        name='password'
                        type='password'
                        description={t('ui.auth.reset_password.password_description')}
                    />
                    <Field
                        id='password_confirmation'
                        label={t('ui.auth.reset_password.confirm_password_label')}
                        name='password_confirmation'
                        type='password'
                    />
                    <Captcha
                        className='mt-6'
                        onError={(error) => {
                            console.error('Captcha error:', error);
                            clearAndAddHttpError({
                                error: new Error(t('ui.auth.captcha.verification_failed')),
                            });
                        }}
                    />
                    <div className='flex w-full flex-col gap-4'>
                        <Button
                            className='bg-mocha-100 rounded-lg p-2 px-4 text-black hover:cursor-pointer hover:bg-mocha-200 ease-in-out w-full'
                            size='xlarge'
                            type='submit'
                            disabled={isSubmitting}
                            isLoading={isSubmitting}
                        >
                            {t('ui.auth.reset_password.submit')}
                        </Button>
                        <SecondaryLink to='/auth/login' className='text-center'>
                            {t('ui.auth.reset_password.return_to_login')}
                        </SecondaryLink>
                    </div>
                </LoginFormContainer>
            )}
        </Formik>
    );
}

export default ResetPasswordContainer;
