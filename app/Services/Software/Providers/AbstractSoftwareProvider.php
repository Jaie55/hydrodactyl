<?php

namespace Pterodactyl\Services\Software\Providers;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Pterodactyl\Services\Software\Contracts\SoftwareUpdateProvider;
use RuntimeException;

abstract class AbstractSoftwareProvider implements SoftwareUpdateProvider
{
    protected bool $fresh = false;

    /**
     * Force the next provider requests to bypass the response cache (used by
     * the manual "check for updates" action).
     */
    public function fresh(bool $fresh = true): static
    {
        $this->fresh = $fresh;

        return $this;
    }

    /**
     * Fetch and decode a JSON document, caching successful responses.
     *
     * @return array<string, mixed>
     */
    protected function getJson(string $url, int $ttl = 600): array
    {
        $key = 'software-update:json:' . md5($url);

        $fetch = function () use ($url): array {
            $this->guardOutboundRequest($url);
            $response = Http::withHeaders([
                'User-Agent' => $this->userAgent(),
                'Accept' => 'application/json',
            ])
                ->timeout((int) config('hydrodactyl.software_update.timeout', 15))
                ->get($url);

            if (!$response->successful()) {
                throw new RuntimeException('HTTP ' . $response->status() . ' for ' . $url);
            }

            $data = $response->json();
            if (!is_array($data)) {
                throw new RuntimeException('Invalid JSON response from ' . $url);
            }

            return $data;
        };

        if ($this->fresh) {
            $data = $fetch();
            Cache::put($key, $data, $ttl);

            return $data;
        }

        return Cache::remember($key, $ttl, $fetch);
    }

    /**
     * Fetch and cache a plain text document (XML, YAML, ACFile, ...).
     */
    protected function getText(string $url, int $ttl = 600): string
    {
        $key = 'software-update:text:' . md5($url);

        $fetch = function () use ($url): string {
            $this->guardOutboundRequest($url);
            $response = Http::withHeaders([
                'User-Agent' => $this->userAgent(),
                'Accept' => '*/*',
            ])
                ->timeout((int) config('hydrodactyl.software_update.timeout', 15))
                ->get($url);

            if (!$response->successful()) {
                throw new RuntimeException('HTTP ' . $response->status() . ' for ' . $url);
            }

            return $response->body();
        };

        if ($this->fresh) {
            $body = $fetch();
            Cache::put($key, $body, $ttl);

            return $body;
        }

        return Cache::remember($key, $ttl, $fetch);
    }

    protected function userAgent(): string
    {
        return 'Hydrodactyl-SoftwareUpdater/1.0 (+https://hydrodactyl.dev)';
    }

    /**
     * Keep outbound provider traffic within shared API quotas, especially the
     * unauthenticated GitHub API limit shared by every server on this panel.
     */
    protected function guardOutboundRequest(string $url): void
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($host === '') {
            return;
        }

        $limits = config('hydrodactyl.software_update.outbound_limits', []);
        $limit = is_array($limits[$host] ?? null)
            ? $limits[$host]
            : (is_array($limits['default'] ?? null) ? $limits['default'] : ['max' => 120, 'decay' => 60]);
        $max = max(1, (int) ($limit['max'] ?? 120));
        $decay = max(1, (int) ($limit['decay'] ?? 60));
        $key = 'software-update:outbound:' . $host;

        if (RateLimiter::tooManyAttempts($key, $max)) {
            throw new RuntimeException('Outbound request limit reached for ' . $host);
        }

        RateLimiter::hit($key, $decay);
    }

    /**
     * Treat "latest", "auto" and empty values as unknown so the caller can
     * fall back to inspecting the server files instead of pretending they are
     * concrete versions.
     */
    protected function concrete(mixed $value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);
        if ($value === '' || in_array(strtolower($value), ['latest', 'auto', 'snapshot', 'recommended'], true)) {
            return null;
        }

        return $value;
    }

    protected function compareVersions(string $left, string $right): int
    {
        $normalize = static function (string $value): string {
            $value = trim($value);
            $value = ltrim($value, 'vV');

            return preg_replace('/[^0-9A-Za-z\.\-\+]+/', '', $value) ?? $value;
        };

        return version_compare($normalize($left), $normalize($right));
    }

    /**
     * @param array<string, mixed> $source
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    protected function result(array $source, array $fields): array
    {
        return array_merge([
            'provider' => (string) ($source['provider'] ?? 'generic'),
            'label' => (string) ($source['label'] ?? ''),
            'installed_version' => null,
            'installed_build' => null,
            'latest_version' => null,
            'latest_build' => null,
            'update_available' => null,
            'can_update' => true,
            'can_apply' => true,
            'target_image' => null,
            'message' => null,
            'variables' => [],
        ], $fields);
    }
}
