import type { Translate } from '@/i18n/types';

export const MCP_SERVER_NAME = 'hydrodactyl';

export const mcpServerUrl = (): string => `${window.location.origin}/mcp`;

export const mcpClientConfig = (apiKey: string = '<your-api-key>'): string =>
    JSON.stringify(
        {
            mcpServers: {
                [MCP_SERVER_NAME]: {
                    type: 'http',
                    url: mcpServerUrl(),
                    headers: {
                        Authorization: `Bearer ${apiKey}`,
                    },
                },
            },
        },
        null,
        2,
    );

export const mcpPrompt = (t: Translate, apiKey?: string): string =>
    t(apiKey ? 'ui.account.api_keys.mcp_prompt_with_key' : 'ui.account.api_keys.mcp_prompt', {
        name: MCP_SERVER_NAME,
        url: mcpServerUrl(),
        ...(apiKey ? { key: apiKey } : {}),
    });
