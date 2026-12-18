<?php

declare(strict_types=1);

namespace App\ValueObjects\Landing;

use App\Services\AppSetting\AppSettingService;
use App\Services\AppSetting\OpeningHours;
use App\Services\AppSetting\SettingCatalog;
use App\Services\AppSetting\SettingRules;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class LandingSettingsVO
{
    /** Search engines cut a longer description. The full text stays in the setting and in the structured data. */
    public const META_DESCRIPTION_LIMIT = 155;

    private const SOCIAL_KEYS = ['social_instagram', 'social_facebook', 'social_twitter', 'social_youtube'];

    public function __construct(
        public readonly ?string $siteName,
        public readonly ?string $siteTagline,
        public readonly ?string $siteDescription,
        public readonly ?string $logoUrl,
        public readonly ?string $contactEmail,
        public readonly ?string $contactPhone,
        public readonly ?string $contactAddress,
        public readonly ?string $openingHoursWeekdays,
        public readonly ?string $openingHoursWeekends,
        public readonly ?string $heroTitle,
        public readonly ?string $heroSubtitle,
        public readonly ?int $heroStatsClasses,
        public readonly ?int $heroStatsInstructors,
        public readonly ?string $featuresTitle,
        public readonly ?string $featuresSubtitle,
        public readonly ?string $classesTitle,
        public readonly ?string $scheduleTitle,
        public readonly ?string $instructorsTitle,
        public readonly ?string $packagesTitle,
        public readonly ?string $packagesSubtitle,
        public readonly ?string $howItWorksTitle,
        public readonly ?string $testimonialsTitle,
        public readonly ?string $ctaTitle,
        public readonly ?string $ctaSubtitle,
        public readonly ?string $deepLinkScheme,
        public readonly ?string $footerCopyright,
        /** @var list<array{url: string, icon: string}> only real http(s) links */
        public readonly array $socialLinks,
        public readonly ?string $heroImage,
        public readonly string $brandPrimaryColor,
        public readonly string $brandSecondaryColor,
        public readonly string $brandAccentColor,
        public readonly ?string $metaTitle,
        public readonly ?string $metaDescription,
        public readonly ?string $ogImageUrl,
        public readonly ?string $faviconUrl,
        public readonly string $structuredDataJson,
    ) {}

    public static function fromAppSettings(AppSettingService $service): self
    {
        $siteName = $service->getTranslated('site_name');
        $siteTagline = $service->getTranslated('site_tagline');
        $siteDescription = $service->getTranslated('site_description');
        $logoUrl = $service->get('site_logo') ? Storage::disk('public')->url($service->get('site_logo')) : null;
        $hours = array_values(array_filter([(string) $service->get('opening_hours_weekdays'), (string) $service->get('opening_hours_weekends')]));
        $socialLinks = self::socialLinks($service);
        $heroImage = self::resolveHeroImageUrl($service->get('hero_image'));

        return new self(
            siteName: $siteName,
            siteTagline: $siteTagline,
            siteDescription: $siteDescription,
            logoUrl: $logoUrl,
            contactEmail: $service->get('contact_email'),
            contactPhone: $service->get('contact_phone'),
            contactAddress: $service->getTranslated('contact_address'),
            openingHoursWeekdays: OpeningHours::display((string) $service->get('opening_hours_weekdays'), app()->getLocale()),
            openingHoursWeekends: OpeningHours::display((string) $service->get('opening_hours_weekends'), app()->getLocale()),
            heroTitle: $service->getTranslated('hero_title'),
            heroSubtitle: $service->getTranslated('hero_subtitle'),
            heroStatsClasses: $service->get('hero_stats_classes') !== null ? (int) $service->get('hero_stats_classes') : null,
            heroStatsInstructors: $service->get('hero_stats_instructors') !== null ? (int) $service->get('hero_stats_instructors') : null,
            featuresTitle: $service->getTranslated('features_title'),
            featuresSubtitle: $service->getTranslated('features_subtitle'),
            classesTitle: $service->getTranslated('classes_title'),
            scheduleTitle: $service->getTranslated('schedule_title'),
            instructorsTitle: $service->getTranslated('instructors_title'),
            packagesTitle: $service->getTranslated('packages_title'),
            packagesSubtitle: $service->getTranslated('packages_subtitle'),
            howItWorksTitle: $service->getTranslated('how_it_works_title'),
            testimonialsTitle: $service->getTranslated('testimonials_title'),
            ctaTitle: $service->getTranslated('cta_title'),
            ctaSubtitle: $service->getTranslated('cta_subtitle'),
            deepLinkScheme: self::deepLinkScheme($service),
            footerCopyright: $service->getTranslated('footer_copyright'),
            socialLinks: $socialLinks,
            heroImage: $heroImage,
            brandPrimaryColor: $service->value('brand_primary_color'),
            brandSecondaryColor: $service->value('brand_secondary_color'),
            brandAccentColor: $service->value('brand_accent_color'),
            metaTitle: self::buildMetaTitle($siteName, $siteTagline),
            metaDescription: self::buildMetaDescription($siteDescription),
            ogImageUrl: $logoUrl ?? $heroImage,
            faviconUrl: $logoUrl,
            structuredDataJson: self::buildStructuredData(
                siteName: $siteName,
                description: $siteDescription,
                ogImageUrl: $logoUrl ?? $heroImage,
                phone: $service->get('contact_phone'),
                address: $service->getTranslated('contact_address'),
                hours: $hours,
                socialLinks: $socialLinks,
            ),
        );
    }

    /**
     * A configured hero image whose file is missing must not break the page:
     * log a warning and render without it.
     */
    private static function resolveHeroImageUrl(?string $path): ?string
    {
        if (blank($path)) {
            return null;
        }

        $disk = Storage::disk('public');

        if (! $disk->exists($path)) {
            Log::warning('Landing hero image file is missing; rendering without it.', ['path' => $path]);

            return null;
        }

        return $disk->url($path);
    }

    public static function empty(): self
    {
        return new self(
            siteName: null,
            siteTagline: null,
            siteDescription: null,
            logoUrl: null,
            contactEmail: null,
            contactPhone: null,
            contactAddress: null,
            openingHoursWeekdays: null,
            openingHoursWeekends: null,
            heroTitle: null,
            heroSubtitle: null,
            heroStatsClasses: null,
            heroStatsInstructors: null,
            featuresTitle: null,
            featuresSubtitle: null,
            classesTitle: null,
            scheduleTitle: null,
            instructorsTitle: null,
            packagesTitle: null,
            packagesSubtitle: null,
            howItWorksTitle: null,
            testimonialsTitle: null,
            ctaTitle: null,
            ctaSubtitle: null,
            deepLinkScheme: null,
            footerCopyright: null,
            socialLinks: [],
            heroImage: null,
            brandPrimaryColor: '#262D35',
            brandSecondaryColor: '#F3EFE3',
            brandAccentColor: '#B8A18B',
            metaTitle: null,
            metaDescription: null,
            ogImageUrl: null,
            faviconUrl: null,
            structuredDataJson: '{}',
        );
    }

    private static function buildMetaTitle(?string $name, ?string $tagline): ?string
    {
        if (! $name) {
            return null;
        }

        return $tagline ? "{$name} — {$tagline}" : $name;
    }

    private static function buildMetaDescription(?string $description): ?string
    {
        if (! $description) {
            return null;
        }

        return Str::limit(Str::squish($description), self::META_DESCRIPTION_LIMIT - 1, '…', preserveWords: true);
    }

    /**
     * JSON-LD, printed unescaped inside a <script> element. JSON_HEX_TAG keeps "</script>" in a setting from closing
     * that element: "<" becomes \u003C, which every JSON reader turns back into "<".
     *
     * @param  list<string>  $hours
     * @param  list<array{url: string, icon: string}>  $socialLinks
     */
    private static function buildStructuredData(
        ?string $siteName,
        ?string $description,
        ?string $ogImageUrl,
        ?string $phone,
        ?string $address,
        array $hours,
        array $socialLinks,
    ): string {
        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'LocalBusiness',
            'name' => $siteName ?? '',
            'image' => $ogImageUrl ?? '',
            'description' => $description ?? '',
            'url' => url('/'),
            'telephone' => $phone ?? '',
            'address' => [
                '@type' => 'PostalAddress',
                'streetAddress' => $address ?? '',
                'addressLocality' => 'Damascus',
                'addressCountry' => 'SY',
            ],
            'geo' => [
                '@type' => 'GeoCoordinates',
                'latitude' => '33.519551395479155',
                'longitude' => '36.27795941553415',
            ],
            'priceRange' => '$$',
            'sameAs' => array_column($socialLinks, 'url'),
        ];

        // A line whose days cannot be read is left out: wrong days are worse than none.
        $specification = array_merge(...array_map(fn (string $line): array => OpeningHours::parse($line)?->toSchema() ?? [], $hours));

        if ($specification !== []) {
            $data['openingHoursSpecification'] = $specification;
        }

        return json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
    }

    /**
     * Cleared links, and anything that is not http(s) such as javascript:, are left out.
     *
     * @return list<array{url: string, icon: string}>
     */
    private static function socialLinks(AppSettingService $service): array
    {
        $links = [];

        foreach (self::SOCIAL_KEYS as $key) {
            $link = json_decode((string) $service->get($key), true);
            $url = is_array($link) && is_string($link['url'] ?? null) ? $link['url'] : '';

            if (Str::isUrl($url, ['http', 'https'])) {
                $links[] = ['url' => $url, 'icon' => is_string($link['icon'] ?? null) ? $link['icon'] : 'globe'];
            }
        }

        return $links;
    }

    private static function deepLinkScheme(AppSettingService $service): string
    {
        $catalog = app(SettingCatalog::class)->find('deep_link_scheme');
        $scheme = (string) $service->value('deep_link_scheme');

        return app(SettingRules::class)->accepts($catalog, $scheme) ? $scheme : $catalog->default;
    }
}
