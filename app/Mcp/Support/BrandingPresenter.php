<?php

namespace Pterodactyl\Mcp\Support;

use Pterodactyl\Services\Admin\LogoService;

class BrandingPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function present(LogoService $logo): array
    {
        $type = $logo->getCurrentType();
        $value = $logo->getCurrentValue();

        $history = collect($logo->getHistory())
            ->map(fn (array $entry) => [
                'type' => $entry['type'],
                'value' => $entry['value'],
                'url' => $entry['type'] === 'upload' ? url('storage/' . $entry['value']) : $entry['value'],
                'current' => $type && $value && $entry['type'] === $type && $entry['value'] === $value,
            ])
            ->values()
            ->all();

        return [
            'type' => $type,
            'value' => $value,
            'url' => $logo->getCurrentUrl(),
            'history' => $history,
            'brand_color' => config('app.brand_color'),
            'default_brand_color' => config('app.brand_color_default'),
            'can_process_images' => $logo->canProcessImages(),
        ];
    }
}
