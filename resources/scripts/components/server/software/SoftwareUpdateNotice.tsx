import { ArrowRotateRight, CircleInfo } from '@gravity-ui/icons';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { httpErrorToHuman } from '@/api/http';
import {
    changeSoftwareChannel,
    dismissSoftwareUpdate,
    getSoftwareUpdateStatus,
    type SoftwareUpdateChannelOption,
    updateSoftware,
} from '@/api/server/softwareUpdate';
import useSoftwareUpdateStatus from '@/api/swr/getSoftwareUpdateStatus';
import Spinner from '@/components/elements/Spinner';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/i18n/I18nProvider';
import { cn } from '@/lib/utils';
import SoftwareCard from './SoftwareCard';
import SoftwareChannelModal from './SoftwareChannelModal';
import SoftwareUpdateModal from './SoftwareUpdateModal';

interface Props {
    uuid: string;
    currentEggName: string | undefined;
    refreshKey: number;
    canUpdate: boolean;
    canCreateBackup: boolean;
    backupLimit: number | null;
    softwareEnabled?: boolean;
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
    softwareEnabled = true,
    onUpdateStarted,
}: Props) => {
    const { t } = useTranslation();
    const { data: status, error, isLoading, mutate } = useSoftwareUpdateStatus();
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [submitting, setSubmitting] = useState(false);
    const [dismissing, setDismissing] = useState(false);
    const [checking, setChecking] = useState(false);
    const [rateLimitSeconds, setRateLimitSeconds] = useState(0);
    const [shouldBackup, setShouldBackup] = useState(false);
    const [channelTarget, setChannelTarget] = useState<string | null>(null);
    const [channelSubmitting, setChannelSubmitting] = useState(false);
    const [channelShouldBackup, setChannelShouldBackup] = useState(false);
    const canBackup = canCreateBackup && backupLimit !== 0;

    useEffect(() => {
        if (rateLimitSeconds <= 0) return;
        const timer = setTimeout(() => setRateLimitSeconds((seconds) => Math.max(0, seconds - 1)), 1000);

        return () => clearTimeout(timer);
    }, [rateLimitSeconds]);

    useEffect(() => {
        if (refreshKey > 0) {
            void mutate();
        }
    }, [refreshKey, mutate]);

    const installedDisplay = status ? joinVersion(status.installed_version, status.installed_build) : null;
    const latestDisplay = status ? joinVersion(status.latest_version, status.latest_build) : null;
    const updateAvailable = status?.update_available === true;
    const upToDate = status?.update_available === false;
    const channel = status?.channel ?? null;
    const [channelSelection, setChannelSelection] = useState<string | null>(null);
    const channelOptionLabel = (label: string) => {
        const labels: Record<string, string> = {
            stable: t('ui.server.software.channel.options.stable'),
            experimental: t('ui.server.software.channel.options.experimental'),
            snapshot: t('ui.server.software.channel.options.snapshot'),
            recommended: t('ui.server.software.channel.options.recommended'),
            latest: t('ui.server.software.channel.options.latest'),
        };

        return labels[label] ?? label;
    };
    const channelOptionText = (option: SoftwareUpdateChannelOption) =>
        option.display || channelOptionLabel(option.label);
    const channelCurrentOption = channel?.options.find((option) => option.value === channel.current) ?? null;
    const channelCurrentLabel = channel
        ? channelCurrentOption
            ? channelOptionText(channelCurrentOption)
            : channel.current_value
              ? t('ui.server.software.channel.current_custom', { version: channel.current_value })
              : channelOptionText(channel.options[0] ?? { value: '', label: 'stable' })
        : '';
    const channelTargetOption = channel?.options.find((option) => option.value === channelTarget) ?? null;
    const channelTargetLabel = channelTargetOption ? channelOptionText(channelTargetOption) : '';
    const channelSelectionOption = channel?.options.find((option) => option.value === channelSelection) ?? null;

    const handleCheck = async () => {
        if (rateLimitSeconds > 0) {
            toast.error(t('ui.server.software.update.check_rate_limited_toast', { seconds: rateLimitSeconds }));
            return;
        }

        setChecking(true);
        try {
            const updated = await getSoftwareUpdateStatus(uuid, true);
            await mutate(updated, false);
        } catch (error) {
            const response = (error as { response?: { status?: number; data?: { retry_after?: number } } }).response;
            if (response?.status === 429) {
                const retryAfter = Number(response.data?.retry_after ?? 60);
                setRateLimitSeconds(retryAfter > 0 ? Math.ceil(retryAfter) : 60);
                return;
            }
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

    const handleChannelConfirm = async () => {
        if (!channelTarget) return;
        setChannelSubmitting(true);
        try {
            const response = await changeSoftwareChannel(uuid, channelTarget, {
                should_backup: channelShouldBackup,
            });
            setChannelTarget(null);
            setChannelShouldBackup(false);
            toast.success(response.message || t('ui.server.software.channel.queued'));
            onUpdateStarted(response.operation_id);
        } catch (error) {
            console.error('Failed to queue software channel change:', error);
            toast.error(httpErrorToHuman(error as Error));
        } finally {
            setChannelSubmitting(false);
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
                            <div className='flex items-center gap-3 sm:gap-4 min-w-0 flex-1'>
                                <div className='w-10 h-10 sm:w-12 sm:h-12 bg-mocha-400 rounded-lg flex items-center justify-center flex-shrink-0'>
                                    <CircleInfo
                                        width={22}
                                        height={22}
                                        fill='currentColor'
                                        className='w-5 h-5 sm:w-6 sm:h-6 text-cream-400'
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
                                <Button
                                    variant='secondary'
                                    className={cn(
                                        'w-full sm:w-auto',
                                        rateLimitSeconds > 0 && 'cursor-not-allowed opacity-60',
                                    )}
                                    aria-disabled={rateLimitSeconds > 0 || checking}
                                    onClick={handleCheck}
                                    disabled={checking}
                                >
                                    {checking
                                        ? t('ui.server.software.update.checking')
                                        : t('ui.server.software.update.check_button')}
                                </Button>
                                {!upToDate && !status.dismissed && (
                                    <Button
                                        variant='destructive'
                                        className='w-full sm:w-auto'
                                        onClick={handleDismiss}
                                        disabled={dismissing}
                                    >
                                        {dismissing && <Spinner size='small' />}
                                        {t('ui.server.software.update.dismiss_button')}
                                    </Button>
                                )}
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

            {status && channel && channel.options.length > 1 && softwareEnabled && (
                <SoftwareCard title={t('ui.server.software.channel.title')}>
                    <div className='flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4'>
                        <div className='flex items-center gap-3 sm:gap-4 min-w-0 flex-1'>
                            <div className='w-10 h-10 sm:w-12 sm:h-12 bg-mocha-400 rounded-lg flex items-center justify-center flex-shrink-0'>
                                <CircleInfo
                                    width={22}
                                    height={22}
                                    fill='currentColor'
                                    className='w-5 h-5 sm:w-6 sm:h-6 text-cream-400'
                                />
                            </div>
                            <div className='min-w-0'>
                                <p className='text-cream-100 font-medium text-sm sm:text-base'>
                                    {t('ui.server.software.channel.current')}:{' '}
                                    <span className='text-brand'>{channelCurrentLabel}</span>
                                </p>
                                <p className='mt-1 text-xs sm:text-sm text-cream-400/80'>
                                    {t('ui.server.software.channel.description')}
                                </p>
                            </div>
                        </div>
                        <div className='flex flex-col sm:flex-row gap-2 flex-shrink-0 w-full sm:w-auto'>
                            {channel.options.length > 4 ? (
                                <>
                                    <select
                                        value={channelSelection ?? channel.current ?? '__current__'}
                                        onChange={(event) => setChannelSelection(event.target.value)}
                                        disabled={!canUpdate || channelSubmitting}
                                        className='h-10 rounded-lg border border-mocha-300 bg-mocha-400 px-3 text-sm text-cream-100'
                                    >
                                        {channel.current === null && (
                                            <option value='__current__' disabled>
                                                {channelCurrentLabel}
                                            </option>
                                        )}
                                        {channel.options.map((option) => (
                                            <option key={option.value} value={option.value}>
                                                {channelOptionText(option)}
                                            </option>
                                        ))}
                                    </select>
                                    <Button
                                        variant='secondary'
                                        className='w-full sm:w-auto'
                                        disabled={
                                            !canUpdate ||
                                            channelSubmitting ||
                                            !channelSelectionOption ||
                                            channelSelection === channel.current
                                        }
                                        onClick={() => {
                                            if (channelSelection === null) return;
                                            setChannelShouldBackup(false);
                                            setChannelTarget(channelSelection);
                                        }}
                                    >
                                        {t('ui.server.software.channel.apply_button')}
                                    </Button>
                                </>
                            ) : (
                                channel.options.map((option) => {
                                    const isCurrent = channel.current === option.value;
                                    return (
                                        <Button
                                            key={option.value}
                                            variant={isCurrent ? 'default' : 'secondary'}
                                            className='w-full sm:w-auto'
                                            disabled={isCurrent || !canUpdate || channelSubmitting}
                                            onClick={() => {
                                                setChannelShouldBackup(false);
                                                setChannelTarget(option.value);
                                            }}
                                        >
                                            {channelOptionText(option)}
                                        </Button>
                                    );
                                })
                            )}
                        </div>
                    </div>
                    {!canUpdate && (
                        <p className='mt-3 text-xs text-cream-400/70'>
                            {t('ui.server.software.update.missing_permissions')}
                        </p>
                    )}
                </SoftwareCard>
            )}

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

            {channel && channelTarget && (
                <SoftwareChannelModal
                    visible={!!channelTarget}
                    submitting={channelSubmitting}
                    currentEggName={currentEggName}
                    currentLabel={channelCurrentLabel}
                    targetLabel={channelTargetLabel}
                    canBackup={canBackup}
                    shouldBackup={channelShouldBackup}
                    onBackupChange={setChannelShouldBackup}
                    onDismissed={() => {
                        if (channelSubmitting) return;
                        setChannelTarget(null);
                        setChannelShouldBackup(false);
                    }}
                    onConfirm={handleChannelConfirm}
                />
            )}
        </>
    );
};

export default SoftwareUpdateNotice;
