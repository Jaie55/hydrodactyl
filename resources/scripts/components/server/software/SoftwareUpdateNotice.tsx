import { ArrowRotateRight, CircleCheck, CircleExclamation, TriangleExclamation } from '@gravity-ui/icons';
import { useCallback, useEffect, useState } from 'react';
import { toast } from 'sonner';
import { httpErrorToHuman } from '@/api/http';
import { getSoftwareUpdateStatus, type SoftwareUpdateStatus, updateSoftware } from '@/api/server/softwareUpdate';
import ConfirmationModal from '@/components/elements/ConfirmationModal';
import Spinner from '@/components/elements/Spinner';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/i18n/I18nProvider';
import SoftwareCard from './SoftwareCard';

interface Props {
    uuid: string;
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
    refreshKey,
    canUpdate,
    canCreateBackup,
    backupLimit,
    onUpdateStarted,
}: Props) => {
    const { t } = useTranslation();
    const [status, setStatus] = useState<SoftwareUpdateStatus | null>(null);
    const [loading, setLoading] = useState(true);
    const [loadError, setLoadError] = useState<string | null>(null);
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [submitting, setSubmitting] = useState(false);
    const [shouldBackup, setShouldBackup] = useState(false);
    const [retryToken, setRetryToken] = useState(0);

    const canBackup = canCreateBackup && backupLimit !== 0;

    const loadStatus = useCallback(
        async (token: number) => {
            if (token < 0) return;
            setLoading(true);
            setLoadError(null);
            try {
                const result = await getSoftwareUpdateStatus(uuid);
                setStatus(result);
                setShouldBackup(false);
            } catch (error) {
                console.error('Failed to check software updates:', error);
                setLoadError(httpErrorToHuman(error as Error));
            } finally {
                setLoading(false);
            }
        },
        [uuid],
    );

    useEffect(() => {
        void loadStatus(refreshKey + retryToken);
    }, [loadStatus, refreshKey, retryToken]);

    const installedDisplay = status ? joinVersion(status.installed_version, status.installed_build) : null;
    const latestDisplay = status ? joinVersion(status.latest_version, status.latest_build) : null;
    const updateAvailable = status?.update_available === true;
    const upToDate = status?.update_available === false;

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
        <SoftwareCard title={t('ui.server.software.update.title')}>
            {loading ? (
                <div className='flex items-center gap-3 text-cream-400/70'>
                    <Spinner size='small' />
                    <span className='text-sm'>{t('ui.server.software.update.loading')}</span>
                </div>
            ) : loadError ? (
                <div className='flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3'>
                    <p className='text-sm text-cream-400'>{t('ui.server.software.update.load_failed')}</p>
                    <Button variant='secondary' size='sm' onClick={() => setRetryToken((token) => token + 1)}>
                        <ArrowRotateRight width={16} height={16} fill='currentColor' />
                        {t('ui.server.software.update.retry')}
                    </Button>
                </div>
            ) : status ? (
                <div className='space-y-4'>
                    <div className='flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4'>
                        <div className='flex items-start gap-3 min-w-0'>
                            {updateAvailable ? (
                                <CircleExclamation
                                    width={22}
                                    height={22}
                                    fill='currentColor'
                                    className='w-5 h-5 text-amber-400 flex-shrink-0 mt-0.5'
                                />
                            ) : upToDate ? (
                                <CircleCheck
                                    width={22}
                                    height={22}
                                    fill='currentColor'
                                    className='w-5 h-5 text-green-400 flex-shrink-0 mt-0.5'
                                />
                            ) : (
                                <TriangleExclamation
                                    width={22}
                                    height={22}
                                    fill='currentColor'
                                    className='w-5 h-5 text-cream-400 flex-shrink-0 mt-0.5'
                                />
                            )}
                            <div className='min-w-0'>
                                <p className='text-cream-100 font-medium text-sm sm:text-base'>
                                    {updateAvailable
                                        ? t('ui.server.software.update.update_available')
                                        : upToDate
                                          ? t('ui.server.software.update.up_to_date')
                                          : t('ui.server.software.update.available')}
                                </p>
                                <div className='mt-1 flex flex-wrap gap-x-4 gap-y-1 text-xs sm:text-sm text-cream-400/80'>
                                    {installedDisplay && (
                                        <span>
                                            {t('ui.server.software.update.installed_label')}: {installedDisplay}
                                        </span>
                                    )}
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
                        {status.can_update && canUpdate && !upToDate && (
                            <div className='flex-shrink-0 w-full sm:w-auto'>
                                <Button
                                    className='w-full sm:w-auto'
                                    onClick={() => setConfirmOpen(true)}
                                    disabled={submitting}
                                >
                                    {t('ui.server.software.update.update_button')}
                                </Button>
                            </div>
                        )}
                    </div>
                    {!canUpdate && status.can_update && (
                        <p className='text-xs text-cream-400/70'>
                            {t('ui.server.software.update.missing_permissions')}
                        </p>
                    )}
                </div>
            ) : null}

            <ConfirmationModal
                title={t('ui.server.software.update.confirm_title')}
                buttonText={t('ui.server.software.update.confirm_button')}
                visible={confirmOpen}
                onConfirmed={handleConfirm}
                onModalDismissed={() => setConfirmOpen(false)}
                disabled={submitting}
                showSpinnerOverlay={submitting}
            >
                <div className='space-y-4'>
                    <p className='text-sm text-cream-400'>{t('ui.server.software.update.confirm_description')}</p>
                    {installedDisplay && latestDisplay && installedDisplay !== latestDisplay && (
                        <p className='text-sm text-cream-100'>
                            {installedDisplay} → {latestDisplay}
                        </p>
                    )}
                    {canBackup && (
                        <label className='flex items-start gap-2 text-sm text-cream-300 cursor-pointer select-none'>
                            <input
                                type='checkbox'
                                checked={shouldBackup}
                                onChange={(event) => setShouldBackup(event.target.checked)}
                                className='mt-0.5 rounded border-mocha-300'
                            />
                            <span>{t('ui.server.software.update.create_backup')}</span>
                        </label>
                    )}
                </div>
            </ConfirmationModal>
        </SoftwareCard>
    );
};

export default SoftwareUpdateNotice;
