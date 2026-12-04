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
        <div className='mb-4 rounded-xl border border-mocha-200 bg-mocha-400/30 p-4'>
            <div className='flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between'>
                <div className='min-w-0'>
                    <h3 className='mb-1 text-sm font-medium text-cream-50'>
                        {t('ui.account.api_keys.mcp_connect_title')}
                    </h3>
                    <p className='text-xs text-text/50'>{t('ui.account.api_keys.mcp_connect_helper')}</p>
                </div>

                <div className='flex shrink-0 flex-wrap gap-2'>
                    <CopyOnClick text={mcpPrompt(t)}>
                        <Button type='button' variant='secondary' size='sm' disabled={!enabled}>
                            {t('ui.account.api_keys.mcp_copy_prompt')}
                        </Button>
                    </CopyOnClick>
                    <Button
                        type='button'
                        variant='outline'
                        size='sm'
                        disabled={!enabled}
                        onClick={() => setDetailsVisible(true)}
                    >
                        {t('ui.account.api_keys.mcp_advanced_details')}
                    </Button>
                </div>
            </div>

            <div className='mt-3'>
                <p className='mb-2 text-xs text-text/50'>{t('ui.account.api_keys.mcp_endpoint_helper')}</p>
                <CopyOnClick text={mcpServerUrl()}>
                    <code className='inline-block rounded border border-mocha-200 bg-mocha-400 px-2 py-1 font-mono text-xs text-zinc-300'>
                        {mcpServerUrl()}
                    </code>
                </CopyOnClick>
            </div>

            {!enabled && <p className='mt-2 text-xs text-amber-400'>{t('ui.account.api_keys.mcp_disabled')}</p>}

            <McpDetailsModal visible={detailsVisible} onModalDismissed={() => setDetailsVisible(false)} />
        </div>
    );
};

export default McpConnectionCard;
