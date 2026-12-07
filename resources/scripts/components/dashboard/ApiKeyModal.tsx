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
        <div className='w-full min-w-0 space-y-6 rounded-lg p-6 shadow-lg'>
            {/* Flash message section */}
            <FlashMessageRender byKey='account' />

            {/* Modal Header */}
            <p className='mt-2 break-words text-sm text-white-600'>{t('ui.account.api_keys.modal_description')}</p>

            {/* API Key Display Section */}
            <div className='relative mt-6 min-w-0'>
                <div className='w-full max-w-full overflow-hidden rounded-lg bg-gray-900 p-4 font-mono text-primary'>
                    <CopyOnClick text={apiKey}>
                        <code className='block whitespace-pre-wrap break-all text-sm'>{apiKey}</code>
                    </CopyOnClick>
                </div>
            </div>

            {/* Where to connect the agent */}
            <p className='break-words text-sm text-white-600'>{t('ui.account.api_keys.mcp_settings_hint')}</p>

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
