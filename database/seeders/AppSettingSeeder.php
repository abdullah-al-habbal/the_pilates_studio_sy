<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\AppSetting;
use App\Services\AppSetting\SettingCatalog;
use Database\Factories\Concerns\CopiesSourceImage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class AppSettingSeeder extends Seeder
{
    use CopiesSourceImage;

    public function run(): void
    {
        $sourcePath = public_path('assets/images/website/landing_page/hero_section/hero_image.webp');
        $logoPath = public_path('assets/images/website/landing_page/hero_section/logo.jpg');

        foreach (app(SettingCatalog::class)->all() as $definition) {
            $setting = [
                'key' => $definition->key,
                'name' => $definition->name,
                'value' => $definition->default,
                'type' => $definition->kind->storageType()->value,
                'description' => $definition->description,
            ];
            $existing = AppSetting::where('key', $setting['key'])->first();

            // A value an admin may have changed is never reset; only missing texts are filled.
            // An image row without a file still gets the default picture below.
            if ($existing && ($setting['type'] !== 'image' || filled($existing->value))) {
                $this->fillMissingTexts($existing, $setting);

                continue;
            }

            if ($setting['key'] === 'site_logo') {
                if (File::exists($logoPath)) {
                    $setting['value'] = $this->copySourceImage($logoPath, 'app-settings', 'site-logo', 'logo');
                }
            } elseif ($setting['type'] === 'image') {
                $identifier = str_replace('_', '-', $setting['key']);
                $setting['value'] = $this->copySourceImage($sourcePath, 'app-settings', $identifier, $setting['key']);
            }

            if ($existing) {
                $existing->update(['value' => $setting['value']]);
                $this->fillMissingTexts($existing, $setting);
            } else {
                AppSetting::create($setting);
            }
        }
    }

    /** @param array<string, mixed> $defaults */
    private function fillMissingTexts(AppSetting $setting, array $defaults): void
    {
        foreach (['name', 'description'] as $attribute) {
            foreach ($defaults[$attribute] ?? [] as $locale => $text) {
                if (blank($setting->getTranslation($attribute, $locale, false))) {
                    $setting->setTranslation($attribute, $locale, $text);
                }
            }
        }

        $setting->save();
    }
}
