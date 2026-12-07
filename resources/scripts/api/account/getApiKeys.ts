import http from '@/api/http';

export interface ApiKey {
    identifier: string;
    description: string;
    allowedIps: string[];
    mcpScopes: string[] | null;
    mcpOnly: boolean;
    createdAt: Date | null;
    lastUsedAt: Date | null;
}

export const rawDataToApiKey = (data: Record<string, unknown>): ApiKey => ({
    identifier: data.identifier,
    description: data.description,
    allowedIps: data.allowed_ips,
    mcpScopes: (data.mcp_scopes as string[] | null | undefined) ?? null,
    mcpOnly: Boolean(data.mcp_only),
    createdAt: data.created_at ? new Date(data.created_at) : null,
    lastUsedAt: data.last_used_at ? new Date(data.last_used_at) : null,
});

export default (): Promise<ApiKey[]> => {
    return new Promise((resolve, reject) => {
        http.get('/api/client/account/api-keys')
            .then(({ data }) =>
                resolve(
                    (data.data || []).map((d: Record<string, unknown>) =>
                        rawDataToApiKey(d.attributes as Record<string, unknown>),
                    ),
                ),
            )
            .catch(reject);
    });
};
