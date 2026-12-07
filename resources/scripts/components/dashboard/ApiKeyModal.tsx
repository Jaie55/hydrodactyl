import { useContext, useMemo } from 'react';
import CopyOnClick from '@/components/elements/CopyOnClick';

import FlashMessageRender from '@/components/FlashMessageRender';
import { Button } from '@/components/ui/button';
import ModalContext from '@/context/ModalContext';
import asModal, { type AsModalProps } from '@/hoc/asModal';
import { useTranslation } from '@/i18n/I18nProvider';

interface Props {
    apiKey: string;
}

const ApiKeyModalContent = ({ apiKey }: Props) => {
    const { t } = useTranslation();
    const { dismiss } = useContext(ModalContext);

    return (
        <div className='w-full min-w-0 max-w-lg mx-auto space-y-6 rounded-lg p-6 shadow-lg'>
            {/* Flash message section */}
            <FlashMessageRender byKey='account' />

            {/* Modal Header */}
            <p className='text-sm text-white-600 mt-2'>{t('ui.account.api_keys.modal_description')}</p>

            {/* API Key Display Section */}
            <div className='relative mt-6 min-w-0'>
                <pre className='max-w-full overflow-x-auto whitespace-pre-wrap break-all rounded-lg bg-gray-900 p-4 font-mono text-primary'>
                    <CopyOnClick text={apiKey}>
                        <code className='whitespace-pre-wrap break-all text-sm'>{apiKey}</code>
                    </CopyOnClick>

                    {/* Copy button with icon */}
                    <div className='absolute top-2 right-2'></div>
                </pre>
            </div>

            {/* Where to connect the agent */}
            <p className='text-sm text-white-600'>{t('ui.account.api_keys.mcp_settings_hint')}</p>

            <div className='flex justify-end space-x-4'>
                <Button variant='destructive' onClick={() => dismiss()}>
                    {t('ui.common.close')}
                </Button>
            </div>
        </div>
    );
};

const ApiKeyModal = ({ apiKey, ...modalProps }: Props & AsModalProps) => {
    const { t } = useTranslation();
    const ModalComponent = useMemo(
        () =>
            asModal<Props>({
                title: t('ui.account.api_keys.modal_title'),
                closeOnEscape: true, // Allows closing the modal by pressing Escape
                closeOnBackground: true, // Allows closing by clicking outside the modal
            })(ApiKeyModalContent),
        [t],
    );

    return <ModalComponent apiKey={apiKey} {...modalProps} />;
};

ApiKeyModal.displayName = 'ApiKeyModal';

export default ApiKeyModal;
