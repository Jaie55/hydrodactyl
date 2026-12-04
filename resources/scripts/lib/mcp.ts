import type { Translate, TranslationKey } from '@/i18n/types';

export const MCP_SERVER_NAME = 'hydrodactyl';

const MCP_SCOPE_KEYS: Record<string, TranslationKey> = {
    read: 'ui.account.api_keys.scope_read',
    write: 'ui.account.api_keys.scope_write',
    destructive: 'ui.account.api_keys.scope_destructive',
    admin: 'ui.account.api_keys.scope_admin',
};

export const mcpScopeKey = (scope: string): TranslationKey => MCP_SCOPE_KEYS[scope] ?? 'ui.account.api_keys.scope_read';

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
