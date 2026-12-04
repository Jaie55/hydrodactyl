import { useState } from 'react';
import CopyOnClick from '@/components/elements/CopyOnClick';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/i18n/I18nProvider';
import { mcpPrompt, mcpServerUrl } from '@/lib/mcp';
import McpDetailsModal from './McpDetailsModal';

interface Props {
    enabled: boolean;
}

const McpConnectionCard = ({ enabled }: Props) => {
    const { t } = useTranslation();
    const [detailsVisible, setDetailsVisible] = useState(false);

    return (
        <>
            <p className='text-sm text-zinc-300'>{t('ui.account.api_keys.mcp_connect_helper')}</p>
            <p className='mt-2 text-xs text-zinc-400'>{t('ui.account.api_keys.mcp_connect_note')}</p>

            <div className='mt-4 flex flex-wrap gap-2'>
                <CopyOnClick text={mcpPrompt(t)}>
                    <Button type='button' variant='secondary' disabled={!enabled}>
                        {t('ui.account.api_keys.mcp_copy_prompt')}
                    </Button>
                </CopyOnClick>
                <Button type='button' variant='outline' disabled={!enabled} onClick={() => setDetailsVisible(true)}>
                    {t('ui.account.api_keys.mcp_advanced_details')}
                </Button>
            </div>

            <div className='mt-4'>
                <p className='mb-2 text-sm text-zinc-300'>{t('ui.account.api_keys.mcp_endpoint_title')}</p>
                <div className='flex flex-col gap-2 sm:flex-row sm:items-stretch'>
                    <div className='min-w-0 flex-1 rounded-lg border border-mocha-400 bg-mocha-400/40 px-3 py-2 font-mono text-xs text-zinc-200 sm:text-sm'>
                        <span className='break-all'>{mcpServerUrl()}</span>
                    </div>
                    <CopyOnClick text={mcpServerUrl()}>
                        <Button type='button' variant='secondary' className='shrink-0'>
                            {t('ui.account.api_keys.mcp_copy_value')}
                        </Button>
                    </CopyOnClick>
                </div>
            </div>

            {!enabled && <p className='mt-3 text-xs text-amber-400'>{t('ui.account.api_keys.mcp_disabled')}</p>}

            <McpDetailsModal visible={detailsVisible} onModalDismissed={() => setDetailsVisible(false)} />
        </>
    );
};

export default McpConnectionCard;
