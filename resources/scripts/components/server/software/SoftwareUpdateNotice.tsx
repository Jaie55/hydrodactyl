import { ArrowRotateRight, Box } from '@gravity-ui/icons';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { httpErrorToHuman } from '@/api/http';
import { dismissSoftwareUpdate, getSoftwareUpdateStatus, updateSoftware } from '@/api/server/softwareUpdate';
import useSoftwareUpdateStatus from '@/api/swr/getSoftwareUpdateStatus';
import Spinner from '@/components/elements/Spinner';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/i18n/I18nProvider';
import SoftwareCard from './SoftwareCard';
import SoftwareUpdateModal from './SoftwareUpdateModal';

interface Props {
    uuid: string;
    currentEggName: string | undefined;
    refreshKey: number;
    canUpdate: boolean;
    canCreateBackup: boolean;
    backupLimit: number | null;
    onUpdateStarted: (operationId: string) => void;
}

const joinVersion = (version: string | null, build: string | null): string | null => {
    const parts = [version, build].filter((value): value is string => typeof value === 'string' && value !== '');

    return parts.length > 0 ? parts.join(' · ') : null;
};

const SoftwareUpdateNotice = ({
    uuid,
    currentEggName,
    refreshKey,
    canUpdate,
    canCreateBackup,
    backupLimit,
    onUpdateStarted,
}: Props) => {
    const { t } = useTranslation();
    const { data: status, error, isLoading, mutate } = useSoftwareUpdateStatus();
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [submitting, setSubmitting] = useState(false);
    const [dismissing, setDismissing] = useState(false);
    const [checking, setChecking] = useState(false);
    const [shouldBackup, setShouldBackup] = useState(false);
    const canBackup = canCreateBackup && backupLimit !== 0;

    useEffect(() => {
        if (refreshKey > 0) {
            void mutate();
        }
    }, [refreshKey, mutate]);

    const installedDisplay = status ? joinVersion(status.installed_version, status.installed_build) : null;
    const latestDisplay = status ? joinVersion(status.latest_version, status.latest_build) : null;
    const updateAvailable = status?.update_available === true;
    const upToDate = status?.update_available === false;

    const handleCheck = async () => {
        setChecking(true);
        try {
            const updated = await getSoftwareUpdateStatus(uuid, true);
            await mutate(updated, false);
        } catch (error) {
            console.error('Failed to check software updates:', error);
            toast.error(httpErrorToHuman(error as Error));
        } finally {
            setChecking(false);
        }
    };

    const handleDismiss = async () => {
        setDismissing(true);
        try {
            await dismissSoftwareUpdate(uuid);
            await mutate();
            toast.success(t('ui.server.software.update.dismissed_success'));
        } catch (error) {
            console.error('Failed to dismiss software update:', error);
            toast.error(httpErrorToHuman(error as Error));
        } finally {
            setDismissing(false);
        }
    };

    const handleConfirm = async () => {
        setSubmitting(true);
        try {
            const response = await updateSoftware(uuid, { should_backup: shouldBackup });
            setConfirmOpen(false);
            toast.success(response.message || t('ui.server.software.update.operation_queued'));
            onUpdateStarted(response.operation_id);
        } catch (error) {
            console.error('Failed to queue software update:', error);
            toast.error(httpErrorToHuman(error as Error));
        } finally {
            setSubmitting(false);
        }
    };

    return (
        <>
            <SoftwareCard title={t('ui.server.software.update.title')}>
                {isLoading && !status ? (
                    <div className='flex items-center gap-3 text-cream-400/70'>
                        <Spinner size='small' />
                        <span className='text-sm'>{t('ui.server.software.update.loading')}</span>
                    </div>
                ) : error && !status ? (
                    <div className='flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3'>
                        <p className='text-sm text-cream-400'>{t('ui.server.software.update.load_failed')}</p>
                        <Button variant='secondary' size='sm' onClick={() => void mutate()}>
                            <ArrowRotateRight width={16} height={16} fill='currentColor' />
                            {t('ui.server.software.update.retry')}
                        </Button>
                    </div>
                ) : status ? (
                    <>
                        <div className='flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4'>
                            <div className='flex items-center gap-3 sm:gap-4 min-w-0'>
                                <div className='w-10 h-10 bg-mocha-400 rounded-lg flex items-center justify-center flex-shrink-0'>
                                    <Box
                                        width={22}
                                        height={22}
                                        fill='currentColor'
                                        className='w-5 h-5 text-cream-400'
                                    />
                                </div>
                                <div className='min-w-0'>
                                    <p className='text-cream-100 font-medium text-sm sm:text-base'>
                                        {upToDate
                                            ? t('ui.server.software.update.up_to_date')
                                            : status.dismissed
                                              ? t('ui.server.software.update.dismissed')
                                              : updateAvailable
                                                ? t('ui.server.software.update.update_available')
                                                : t('ui.server.software.update.available')}
                                    </p>
                                    <div className='mt-1 flex flex-wrap gap-x-4 gap-y-1 text-xs sm:text-sm text-cream-400/80'>
                                        <span>
                                            {t('ui.server.software.update.installed_label')}:{' '}
                                            {installedDisplay ?? t('ui.server.software.update.unknown_version')}
                                        </span>
                                        {latestDisplay && (
                                            <span>
                                                {t('ui.server.software.update.latest_label')}: {latestDisplay}
                                            </span>
                                        )}
                                    </div>
                                    {status.message && (
                                        <p className='mt-2 text-xs sm:text-sm text-cream-400/80'>{status.message}</p>
                                    )}
                                </div>
                            </div>
                            <div className='flex flex-col sm:flex-row gap-2 flex-shrink-0 w-full sm:w-auto'>
                                {!upToDate && status.can_update && canUpdate && (
                                    <Button
                                        className='w-full sm:w-auto'
                                        onClick={() => setConfirmOpen(true)}
                                        disabled={submitting}
                                    >
                                        {t('ui.server.software.update.update_button')}
                                    </Button>
                                )}
                                {!upToDate && !status.dismissed && (
                                    <Button
                                        variant='secondary'
                                        className='w-full sm:w-auto'
                                        onClick={handleDismiss}
                                        disabled={dismissing}
                                    >
                                        {dismissing && <Spinner size='small' />}
                                        {t('ui.server.software.update.dismiss_button')}
                                    </Button>
                                )}
                                <Button
                                    variant='secondary'
                                    className='w-full sm:w-auto'
                                    onClick={handleCheck}
                                    disabled={checking}
                                >
                                    {checking ? (
                                        <Spinner size='small' />
                                    ) : (
                                        <ArrowRotateRight width={16} height={16} fill='currentColor' />
                                    )}
                                    {t('ui.server.software.update.check_button')}
                                </Button>
                            </div>
                        </div>
                        {!canUpdate && status.can_update && !upToDate && (
                            <p className='mt-3 text-xs text-cream-400/70'>
                                {t('ui.server.software.update.missing_permissions')}
                            </p>
                        )}
                    </>
                ) : null}
            </SoftwareCard>

            {status && (
                <SoftwareUpdateModal
                    visible={confirmOpen}
                    submitting={submitting}
                    currentEggName={currentEggName}
                    status={status}
                    installedDisplay={installedDisplay}
                    latestDisplay={latestDisplay}
                    canBackup={canBackup}
                    shouldBackup={shouldBackup}
                    onBackupChange={setShouldBackup}
                    onDismissed={() => setConfirmOpen(false)}
                    onConfirm={handleConfirm}
                />
            )}
        </>
    );
};

export default SoftwareUpdateNotice;
