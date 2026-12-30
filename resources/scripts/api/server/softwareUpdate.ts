import http from '@/api/http';

export interface SoftwareUpdateChannelOption {
    value: string;
    label: string;
    display?: string | null;
}

export interface SoftwareUpdateChannel {
    variable: string;
    current: string | null;
    current_value: string;
    options: SoftwareUpdateChannelOption[];
}

export interface SoftwareUpdateStatus {
    provider: string;
    label: string;
    installed_version: string | null;
    installed_build: string | null;
    latest_version: string | null;
    latest_build: string | null;
    update_available: boolean | null;
    can_update: boolean;
    can_apply?: boolean;
    target_image?: string | null;
    dismissed: boolean;
    message: string | null;
    channel?: SoftwareUpdateChannel | null;
    checked_at: string;
}

export interface SoftwareUpdateQueued {
    message: string;
    operation_id: string | null;
    status: string;
    reinstalled?: boolean;
}

export const getSoftwareUpdateStatus = async (uuid: string, refresh = false): Promise<SoftwareUpdateStatus> => {
    const { data } = await http.get(`/api/client/servers/${uuid}/software/update`, {
        params: refresh ? { refresh: 1 } : undefined,
    });

    return data as SoftwareUpdateStatus;
};

export const dismissSoftwareUpdate = async (uuid: string): Promise<SoftwareUpdateStatus> => {
    const { data } = await http.post(`/api/client/servers/${uuid}/software/update/dismiss`);

    return data as SoftwareUpdateStatus;
};

export const updateSoftware = async (
    uuid: string,
    options: { should_backup?: boolean } = {},
): Promise<SoftwareUpdateQueued> => {
    const { data } = await http.post(`/api/client/servers/${uuid}/software/update`, options);

    return data as SoftwareUpdateQueued;
};

export const changeSoftwareChannel = async (
    uuid: string,
    channel: string,
    options: { should_backup?: boolean } = {},
): Promise<SoftwareUpdateQueued> => {
    const { data } = await http.post(`/api/client/servers/${uuid}/software/channel`, {
        channel,
        ...options,
    });

    return data as SoftwareUpdateQueued;
};
