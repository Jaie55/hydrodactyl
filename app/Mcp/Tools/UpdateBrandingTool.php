<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Services\Admin\LogoService;
use Pterodactyl\Exceptions\DisplayException;
use Laravel\Mcp\Server\Attributes\Description;
use Pterodactyl\Mcp\Support\BrandingPresenter;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Pterodactyl\Contracts\Repository\SettingsRepositoryInterface;

#[Description('Update the panel logo or brand color. Requires a root administrator.')]
class UpdateBrandingTool extends AdminTool
{
    public function __construct(
        ServerAccess $access,
        private LogoService $logo,
        private SettingsRepositoryInterface $settings,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);

        $missing = new \stdClass();
        $brandColor = $request->get('brand_color', $missing);
        $logoUrl = $request->get('logo_url', $missing);
        $logoBase64 = $request->get('logo_base64', $missing);
        $logoFilename = $request->get('logo_filename', $missing);
        $removeLogo = (bool) $request->get('remove_logo', false);
        $rewind = $request->get('rewind', $missing);

        Validator::make([
            'brand_color' => $brandColor === $missing ? null : $brandColor,
            'logo_url' => $logoUrl === $missing ? null : $logoUrl,
            'logo_base64' => $logoBase64 === $missing ? null : $logoBase64,
            'logo_filename' => $logoFilename === $missing ? null : $logoFilename,
            'remove_logo' => $removeLogo,
            'rewind' => $rewind === $missing ? null : $rewind,
        ], [
            'brand_color' => ['nullable', 'string', 'max:7', 'regex:/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/'],
            'logo_url' => [
                'nullable',
                'string',
                'max:2048',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (!is_string($value) || $value === '') {
                        return;
                    }

                    $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));

                    if (filter_var($value, FILTER_VALIDATE_URL) === false || !in_array($scheme, ['http', 'https'], true)) {
                        $fail(__('validation.json_api.logo_url_invalid'));
                    }
                },
            ],
            'logo_base64' => ['nullable', 'string'],
            'logo_filename' => ['nullable', 'string', 'max:255'],
            'remove_logo' => ['boolean'],
            'rewind' => ['nullable', 'integer', 'min:0'],
        ])->validate();

        try {
            $logoFile = null;

            if ($brandColor !== $missing) {
                if (is_null($brandColor)) {
                    $this->settings->forget('settings::app:brand_color');
                } else {
                    $this->settings->set('settings::app:brand_color', $brandColor);
                }

                config([
                    'app.brand_color' => $this->settings->get(
                        'settings::app:brand_color',
                        config('app.brand_color_default'),
                    ),
                ]);
            }

            $data = [];
            if ($removeLogo) {
                $data['remove'] = true;
            } elseif ($rewind !== $missing) {
                $data['rewind'] = (int) $rewind;
            } elseif ($logoUrl !== $missing && !empty($logoUrl)) {
                $data['logo_url'] = $logoUrl;
            } elseif ($logoBase64 !== $missing && !empty($logoBase64)) {
                $data['logo_file'] = $logoFile = $this->uploadedLogo(
                    (string) $logoBase64,
                    $logoFilename === $missing ? 'logo' : (string) $logoFilename,
                );
            }

            $this->logo->handle($data);
        } catch (DisplayException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            throw new DisplayException(__('exceptions.admin.logo_update_failed'), $exception);
        } finally {
            if (isset($logoFile)) {
                @unlink($logoFile->getPathname());
            }
        }

        return Response::structured([
            'branding' => BrandingPresenter::present($this->logo),
        ]);
    }

    private function uploadedLogo(string $base64, string $filename): UploadedFile
    {
        $base64 = preg_replace('/^data:image\/[a-zA-Z0-9.+-]+;base64,/', '', $base64) ?? $base64;
        $maxEncodedLength = intdiv(2048 * 1024 + 2, 3) * 4;

        if (strlen($base64) > $maxEncodedLength) {
            throw new DisplayException(__('validation.json_api.logo_max'));
        }

        $content = base64_decode($base64, true);

        if ($content === false) {
            throw new DisplayException(__('validation.json_api.logo_mimes'));
        }

        if (strlen($content) > 2048 * 1024) {
            throw new DisplayException(__('validation.json_api.logo_max'));
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($content) ?: 'application/octet-stream';

        if ($mime !== 'image/svg+xml' && $this->isSvgDocument($content)) {
            $mime = 'image/svg+xml';
        }

        $extensions = [
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
            'image/svg+xml' => 'svg',
        ];

        if (!array_key_exists($mime, $extensions)) {
            throw new DisplayException(__('validation.json_api.logo_mimes'));
        }

        $name = trim($filename) !== '' ? trim($filename) : 'logo.' . $extensions[$mime];
        if (!str_contains($name, '.')) {
            $name .= '.' . $extensions[$mime];
        }

        $path = tempnam(sys_get_temp_dir(), 'mcp-logo-');
        if ($path === false || file_put_contents($path, $content) === false) {
            throw new DisplayException(__('exceptions.admin.logo_update_failed'));
        }

        return new UploadedFile($path, $name, $mime, null, true);
    }

    private function isSvgDocument(string $content): bool
    {
        if (!in_array((new \finfo(FILEINFO_MIME_TYPE))->buffer($content), ['image/svg+xml', 'text/xml', 'application/xml', 'text/plain', 'text/html'], true)) {
            return false;
        }

        $content = ltrim(preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content);

        return preg_match('/^(?:<\?xml[^>]*>\s*)?(?:<!--.*?-->\s*)*<svg(?:\s|>)/is', $content) === 1;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'brand_color' => $schema->string()->description('Brand color as #RGB or #RRGGBB. Send null to reset.')->nullable(),
            'logo_url' => $schema->string()->description('HTTP(S) URL for the logo.'),
            'logo_base64' => $schema->string()->description('Base64 logo contents, optionally a data URI.'),
            'logo_filename' => $schema->string()->description('Original filename for the uploaded logo.'),
            'remove_logo' => $schema->boolean()->description('Remove the current logo.')->default(false),
            'rewind' => $schema->integer()->description('Restore a logo from history by index.'),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
