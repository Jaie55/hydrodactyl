import { Box } from '@gravity-ui/icons';
import Spinner from '@/components/elements/Spinner';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/i18n/I18nProvider';
import SoftwareCard from './SoftwareCard';
import { blank_egg_prefix } from './types';

interface Props {
    currentEggName: string | undefined;
    isLoading: boolean;
    canChangeSoftware?: boolean;
    onChangeSoftware: () => void;
}

const SoftwareOverview = ({ currentEggName, isLoading, canChangeSoftware = true, onChangeSoftware }: Props) => {
    const { t } = useTranslation();

    return (
        <SoftwareCard title={t('ui.server.software.overview.current_software')}>
            <div className='flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4'>
                <div className='flex items-center gap-3 sm:gap-4 min-w-0 flex-1'>
                    <div className='w-10 h-10 sm:w-12 sm:h-12 bg-mocha-400 rounded-lg flex items-center justify-center flex-shrink-0'>
                        <Box
                            width={22}
                            height={22}
                            fill='currentColor'
                            className='w-5 h-5 sm:w-6 sm:h-6 text-cream-400'
                        />
                    </div>
                    <div className='min-w-0 flex-1'>
                        {currentEggName ? (
                            currentEggName.includes(blank_egg_prefix) ? (
                                <p className='text-amber-400 font-medium text-sm sm:text-base'>
                                    {t('ui.server.software.overview.no_software_selected')}
                                </p>
                            ) : (
                                <p className='text-cream-100 font-medium text-sm sm:text-base truncate'>
                                    {currentEggName}
                                </p>
                            )
                        ) : (
                            <div className='flex items-center gap-2'>
                                <Spinner size='small' />
                                <span className='text-cream-400/70 text-sm'>{t('ui.common.loading')}</span>
                            </div>
                        )}
                        <p className='text-xs sm:text-sm text-cream-400/70 leading-relaxed'>
                            {t('ui.server.software.overview.description')}
                        </p>
                    </div>
                </div>
                <div className='flex-shrink-0 w-full sm:w-auto'>
                    {canChangeSoftware ? (
                        <Button onClick={onChangeSoftware} className='w-full sm:w-auto' disabled={isLoading}>
                            {isLoading && <Spinner size='small' />}
                            {t('ui.server.software.overview.change_software')}
                        </Button>
                    ) : (
                        <p className='max-w-xs text-xs text-cream-400/70 sm:text-right'>
                            {t('ui.server.software.overview.disabled_by_admin')}
                        </p>
                    )}
                </div>
            </div>
        </SoftwareCard>
    );
};

export default SoftwareOverview;
