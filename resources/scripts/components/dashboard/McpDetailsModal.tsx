import { useContext, useMemo } from 'react';
import Code from '@/components/elements/Code';
import CopyOnClick from '@/components/elements/CopyOnClick';
import { Button } from '@/components/ui/button';
import ModalContext from '@/context/ModalContext';
import asModal, { type AsModalProps } from '@/hoc/asModal';
import { useTranslation } from '@/i18n/I18nProvider';
import { MCP_SERVER_NAME, mcpClientConfig, mcpServerUrl } from '@/lib/mcp';

interface Props {
    apiKey?: string;
}

const CopyableValue = ({ label, value }: { label: string; value: string }) => {
    const { t } = useTranslation();

    return (
        <div className='space-y-1'>
            <p className='text-xs font-medium uppercase tracking-wide text-zinc-500'>{label}</p>
            <div className='flex items-start gap-2'>
                <div className='min-w-0 flex-1'>
                    <Code className='block max-h-56 max-w-full overflow-auto whitespace-pre-wrap break-words'>
                        {value}
                    </Code>
                </div>
                <CopyOnClick text={value}>
                    <Button type='button' variant='secondary' size='sm' className='shrink-0'>
                        {t('ui.account.api_keys.mcp_copy_value')}
                    </Button>
                </CopyOnClick>
            </div>
        </div>
    );
};

const McpDetailsModalContent = ({ apiKey }: Props) => {
    const { t } = useTranslation();
    const { dismiss } = useContext(ModalContext);

    return (
        <div className='mx-auto max-w-xl space-y-4 p-6'>
            <p className='text-sm text-white-600'>{t('ui.account.api_keys.mcp_details_helper')}</p>

            <CopyableValue label={t('ui.account.api_keys.mcp_server_name_label')} value={MCP_SERVER_NAME} />
            <CopyableValue label={t('ui.account.api_keys.mcp_server_url_label')} value={mcpServerUrl()} />
            <CopyableValue
                label={t('ui.account.api_keys.mcp_transport_label')}
                value={t('ui.account.api_keys.mcp_transport_value')}
            />
            <CopyableValue label={t('ui.account.api_keys.mcp_config_label')} value={mcpClientConfig(apiKey)} />

            <div className='flex justify-end pt-2'>
                <Button variant='destructive' onClick={() => dismiss()}>
                    {t('ui.common.close')}
                </Button>
            </div>
        </div>
    );
};

const McpDetailsModal = ({ apiKey, ...modalProps }: Props & AsModalProps) => {
    const { t } = useTranslation();
    const ModalComponent = useMemo(
        () =>
            asModal<Props>({
                title: t('ui.account.api_keys.mcp_details_title'),
                closeOnEscape: true,
                closeOnBackground: true,
            })(McpDetailsModalContent),
        [t],
    );

    return <ModalComponent apiKey={apiKey} {...modalProps} />;
};

McpDetailsModal.displayName = 'McpDetailsModal';

export default McpDetailsModal;
