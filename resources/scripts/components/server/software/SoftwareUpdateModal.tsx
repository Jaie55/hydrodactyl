import { TriangleExclamation } from '@gravity-ui/icons';
import type { SoftwareUpdateStatus } from '@/api/server/softwareUpdate';
import Modal from '@/components/elements/Modal';
import Spinner from '@/components/elements/Spinner';
import { Switch } from '@/components/elements/SwitchV2';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/i18n/I18nProvider';
import { ServerContext } from '@/state/server';

interface Props {
    visible: boolean;
    submitting: boolean;
    currentEggName: string | undefined;
    status: SoftwareUpdateStatus;
    installedDisplay: string | null;
    latestDisplay: string | null;
    canBackup: boolean;
    shouldBackup: boolean;
    onBackupChange: (checked: boolean) => void;
    onDismissed: () => void;
    onConfirm: () => void;
}

const SoftwareUpdateModal = ({
    visible,
    submitting,
    currentEggName,
    status,
    installedDisplay,
    latestDisplay,
    canBackup,
    shouldBackup,
    onBackupChange,
    onDismissed,
    onConfirm,
}: Props) => {
    const { t } = useTranslation();
    const eggFeatures = ServerContext.useStoreState((state) => state.server.data?.eggFeatures);
    const hasModsOrPlugins = (eggFeatures ?? []).some((feature) => /^(?:mod|plugin)\//i.test(feature));

    return (
        <Modal
            visible={visible}
            onDismissed={onDismissed}
            title={t('ui.server.software.update.confirm_title')}
            showSpinnerOverlay={submitting}
        >
            <div className='w-full space-y-4'>
                <div className='p-4 bg-mocha-400/60 border border-mocha-300/60 rounded-lg'>
                    <h3 className='text-lg font-semibold text-cream-100 mb-4'>
                        {t('ui.server.software.review.change_summary')}
                    </h3>
                    <div className='grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm'>
                        <div>
                            <span className='text-cream-400/70'>{t('ui.server.software.update.software_label')}</span>
                            <div className='text-cream-100 font-medium'>{currentEggName ?? status.label}</div>
                        </div>
                        <div>
                            <span className='text-cream-400/70'>{t('ui.server.software.update.installed_label')}</span>
                            <div className='text-cream-100 font-medium'>
                                {installedDisplay ?? t('ui.server.software.update.unknown_version')}
                            </div>
                        </div>
                        <div>
                            <span className='text-cream-400/70'>{t('ui.server.software.update.latest_label')}</span>
                            <div className='text-brand font-medium'>
                                {latestDisplay ?? t('ui.server.software.update.unknown_version')}
                            </div>
                        </div>
                    </div>
                </div>

                {canBackup && (
                    <div className='space-y-4'>
                        <h3 className='text-lg font-semibold text-cream-100'>
                            {t('ui.server.software.review.safety_options')}
                        </h3>
                        <div className='flex items-center justify-between p-4 bg-mocha-400/60 border border-mocha-300/60 rounded-lg hover:border-brand-400/60 transition-colors'>
                            <div className='flex-1 min-w-0 pr-4'>
                                <label
                                    htmlFor='software-update-backup'
                                    className='text-sm font-medium text-cream-100 block mb-1 cursor-pointer'
                                >
                                    {t('ui.server.software.update.create_backup')}
                                </label>
                                <p className='text-xs leading-relaxed text-cream-400/70'>
                                    {t('ui.server.software.update.backup_description')}
                                </p>
                            </div>
                            <div className='flex-shrink-0'>
                                <Switch
                                    id='software-update-backup'
                                    checked={shouldBackup}
                                    onCheckedChange={onBackupChange}
                                />
                            </div>
                        </div>
                    </div>
                )}

                <div className='p-4 bg-amber-500/10 border border-amber-500/20 rounded-lg'>
                    <div className='flex items-start gap-3'>
                        <TriangleExclamation
                            width={22}
                            height={22}
                            fill='currentColor'
                            className='w-5 h-5 text-amber-400 flex-shrink-0 mt-0.5'
                        />
                        <div>
                            <h4 className='text-amber-400 font-semibold mb-2'>
                                {t('ui.server.software.review.warning_title')}
                            </h4>
                            <ul className='text-sm text-cream-400 space-y-1.5'>
                                {[
                                    t('ui.server.software.update.modal_warning_reinstall'),
                                    t('ui.server.software.review.warning_minutes'),
                                    t('ui.server.software.update.modal_warning_files'),
                                ].map((line, index) => (
                                    <li key={index} className='flex items-start gap-2'>
                                        <span className='mt-2 size-1.5 shrink-0 rounded-full bg-cream-400/60' />
                                        <span>{line}</span>
                                    </li>
                                ))}
                            </ul>
                            <span className='block text-sm font-bold mt-4'>
                                {t('ui.server.software.review.warning_backup_notice')}
                            </span>
                        </div>
                    </div>
                </div>

                {hasModsOrPlugins && (
                    <div className='p-4 bg-amber-500/10 border border-amber-500/20 rounded-lg'>
                        <div className='flex items-start gap-3'>
                            <TriangleExclamation
                                width={22}
                                height={22}
                                fill='currentColor'
                                className='w-5 h-5 text-amber-400 flex-shrink-0 mt-0.5'
                            />
                            <div>
                                <h4 className='text-amber-400 font-semibold mb-2'>
                                    {t('ui.server.software.update.mods_warning_title')}
                                </h4>
                                <p className='text-sm text-cream-400'>
                                    {t('ui.server.software.update.mods_warning_text')}
                                </p>
                            </div>
                        </div>
                    </div>
                )}

                <div className='flex flex-col sm:flex-row justify-center gap-3 pt-2'>
                    <Button
                        variant='secondary'
                        onClick={onDismissed}
                        disabled={submitting}
                        className='w-full sm:w-auto'
                    >
                        {t('ui.common.cancel')}
                    </Button>
                    <Button onClick={onConfirm} disabled={submitting} className='w-full sm:w-auto'>
                        {submitting && <Spinner size='small' />}
                        {t('ui.server.software.update.confirm_button')}
                    </Button>
                </div>
            </div>
        </Modal>
    );
};

export default SoftwareUpdateModal;
