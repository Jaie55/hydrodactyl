import useSWR from 'swr';
import { getSoftwareUpdateStatus, type SoftwareUpdateStatus } from '@/api/server/softwareUpdate';
import { ServerContext } from '@/state/server';

export default (enabled = true) => {
    const uuid = ServerContext.useStoreState((state) => state.server.data?.uuid);

    return useSWR<SoftwareUpdateStatus>(
        enabled && uuid ? ['server:software-update', uuid] : null,
        () => getSoftwareUpdateStatus(uuid as string),
        {
            revalidateOnFocus: false,
            revalidateOnReconnect: true,
        },
    );
};
