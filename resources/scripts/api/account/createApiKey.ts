import { type ApiKey, rawDataToApiKey } from '@/api/account/getApiKeys';
import http from '@/api/http';

export default (
    description: string,
    allowedIps: string,
    mcpScopes: string[] = [],
    mcpOnly = false,
): Promise<ApiKey & { secretToken: string }> => {
    return new Promise((resolve, reject) => {
        http.post('/api/client/account/api-keys', {
            description,
            allowed_ips: allowedIps.length > 0 ? allowedIps.split('\n') : [],
            mcp_scopes: mcpScopes,
            mcp_only: mcpOnly,
        })
            .then(({ data }) =>
                resolve({
                    ...rawDataToApiKey(data.attributes),

                    secretToken: data.meta?.secret_token ?? '',
                }),
            )
            .catch(reject);
    });
};
