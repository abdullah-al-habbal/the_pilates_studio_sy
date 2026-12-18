<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * app_settings.name: the label admins see instead of the technical key (Spatie, {"en": …, "ar": …}).
 *
 * - Only missing names are filled. `value` is never touched.
 * - Technical or outdated descriptions ("Hero title", "… (JSON with url and icon)") are reworded, only where the text
 *   is still one this project shipped. A text an admin wrote is kept.
 * - The maps are copied here on purpose: a migration must not read config/app_settings.php, which
 *   keeps changing.
 */
return new class extends Migration
{
    /** @var array<string, array{0: string, 1: string}> key => [en, ar] */
    private const NAMES = [
        'site_name' => ['Studio Name', 'اسم الاستوديو'],
        'site_tagline' => ['Studio Tagline', 'العبارة التعريفية'],
        'site_description' => ['Description for Search Engines', 'وصف الاستوديو لمحركات البحث'],
        'site_logo' => ['Studio Logo', 'شعار الاستوديو'],
        'contact_email' => ['Contact Email', 'البريد الإلكتروني للتواصل'],
        'contact_phone' => ['Contact Phone', 'رقم هاتف التواصل'],
        'contact_address' => ['Studio Address', 'عنوان الاستوديو'],
        'opening_hours_weekdays' => ['Opening Hours: First Line', 'ساعات العمل: السطر الأول'],
        'opening_hours_weekends' => ['Opening Hours: Second Line', 'ساعات العمل: السطر الثاني'],
        'hero_title' => ['Main Heading', 'العنوان الرئيسي'],
        'hero_subtitle' => ['Text Under the Main Heading', 'النص أسفل العنوان الرئيسي'],
        'hero_image' => ['Main Background Image', 'صورة الخلفية الرئيسية'],
        'hero_stats_classes' => ['Weekly Classes Shown', 'عدد الحصص الأسبوعية المعروض'],
        'hero_stats_instructors' => ['Instructors Shown', 'عدد المدربين المعروض'],
        'features_title' => ['Features Heading', 'عنوان قسم المزايا'],
        'features_subtitle' => ['Features Text', 'نص قسم المزايا'],
        'classes_title' => ['Classes Heading', 'عنوان قسم الحصص'],
        'schedule_title' => ['Schedule Heading', 'عنوان قسم الجدول'],
        'instructors_title' => ['Instructors Heading', 'عنوان قسم المدربين'],
        'packages_title' => ['Packages Heading', 'عنوان قسم الباقات'],
        'packages_subtitle' => ['Packages Text', 'نص قسم الباقات'],
        'how_it_works_title' => ['How It Works Heading', 'عنوان قسم كيف يعمل'],
        'testimonials_title' => ['Client Reviews Heading', 'عنوان قسم آراء العملاء'],
        'cta_title' => ['App Download Heading', 'عنوان قسم تحميل التطبيق'],
        'cta_subtitle' => ['App Download Text (Not in Use)', 'نص قسم تحميل التطبيق (غير مستخدم)'],
        'footer_copyright' => ['Copyright Text', 'نص حقوق النشر'],
        'brand_primary_color' => ['Main Color', 'اللون الأساسي'],
        'brand_secondary_color' => ['Background Color', 'لون الخلفية'],
        'brand_accent_color' => ['Accent Color', 'لون الإبراز'],
        'social_instagram' => ['Instagram Page', 'صفحة إنستغرام'],
        'social_facebook' => ['Facebook Page', 'صفحة فيسبوك'],
        'social_twitter' => ['Twitter (X) Page', 'صفحة تويتر (X)'],
        'social_youtube' => ['YouTube Channel', 'قناة يوتيوب'],
        'walk_in_price' => ['Single Class Price Without a Package', 'سعر الحصة الواحدة من دون باقة'],
        'waitlist_response_minutes' => ['Time Allowed to Accept an Available Spot', 'المهلة المتاحة لقبول المقعد'],
        'waitlist_travel_buffer_minutes' => ['Required Travel Time Before Class', 'الوقت اللازم للوصول إلى الحصة'],
        'waitlist_join_requires_credits' => ['Package Required to Join the Waiting List', 'اشتراط باقة فيها رصيد للانضمام إلى قائمة الانتظار'],
        'waitlist_max_active_per_user' => ['Maximum Waiting Lists per Client', 'الحد الأقصى لقوائم الانتظار لكل عميل'],
        'waitlist_allow_inside_cancellation_window' => ['Allow Joining in the Last 24 Hours', 'السماح بالانضمام خلال آخر 24 ساعة'],
        'maintenance_mode' => ['Mobile App Maintenance Notice', 'إشعار صيانة تطبيق الهاتف'],
        'deep_link_scheme' => ['Mobile App Link Prefix', 'بادئة روابط تطبيق الهاتف'],
    ];

    /**
     * key => locale => [new text, every text this row ever shipped with]. Anything else was written by an admin.
     *
     * @var array<string, array<string, array{0: string, 1: list<string>}>>
     */
    private const DESCRIPTIONS = [
        'site_name' => [
            'en' => ['Studio name', ['Site name']],
        ],
        'site_tagline' => [
            'en' => ['Studio tagline', ['Site tagline']],
        ],
        'site_description' => [
            'en' => ['Short description of the studio for search engines and shared links', ['Site description', 'Short description of the studio']],
            'ar' => ['وصف مختصر للاستوديو لمحركات البحث والروابط المُشاركة', ['وصف مختصر للاستوديو']],
        ],
        'site_logo' => [
            'en' => ['Logo at the top and bottom of the website and in the browser tab', ['Site logo URL', 'Studio logo']],
            'ar' => ['الشعار أعلى الموقع وأسفله وفي تبويب المتصفح', ['شعار الاستوديو']],
        ],
        'contact_phone' => [
            'en' => ['Contact phone number', ['Contact phone']],
        ],
        'contact_address' => [
            'en' => ['Studio address', ['Contact address']],
        ],
        'opening_hours_weekdays' => [
            'en' => ['Days and times, for example Sun–Thu: 8AM–8PM', ['Weekday opening hours', 'Opening hours on weekdays']],
            'ar' => ['الأيام والأوقات، مثال: الأحد–الخميس: 8 ص–8 م', ['ساعات العمل في أيام الأسبوع']],
        ],
        'opening_hours_weekends' => [
            'en' => ['Other days and times, for example Fri–Sat: 10AM–6PM', ['Weekend opening hours', 'Opening hours at the weekend']],
            'ar' => ['أيام وأوقات أخرى، مثال: الجمعة–السبت: 10 ص–6 م', ['ساعات العمل في عطلة نهاية الأسبوع']],
        ],
        'hero_title' => [
            'en' => ['Main heading of the home page', ['Hero title']],
        ],
        'hero_subtitle' => [
            'en' => ['Text under the main heading of the home page', ['Hero subtitle']],
        ],
        'hero_image' => [
            'en' => ['Background image of the home page', ['Hero section background image']],
        ],
        'hero_stats_classes' => [
            'en' => ['Number of weekly classes shown on the home page', ['Number of weekly classes shown in hero']],
        ],
        'hero_stats_instructors' => [
            'en' => ['Number of instructors shown on the home page', ['Number of instructors shown in hero']],
        ],
        'features_subtitle' => [
            'en' => ['Features section text', ['Features section subtitle']],
        ],
        'packages_subtitle' => [
            'en' => ['Packages section text', ['Packages section subtitle']],
        ],
        'how_it_works_title' => [
            'en' => ['"How it works" section title', ['How it works section title']],
        ],
        'testimonials_title' => [
            'en' => ['Client reviews section title', ['Testimonials section title']],
        ],
        'cta_title' => [
            'en' => ['App download section title', ['CTA section title']],
        ],
        'cta_subtitle' => [
            'en' => ['Not shown on the website now. The app download section shows a fixed text.', ['CTA section subtitle', 'App download section text']],
            'ar' => ['لا يظهر على الموقع حاليًا. يعرض قسم تحميل التطبيق نصًا ثابتًا.', ['نص قسم تحميل التطبيق']],
        ],
        'footer_copyright' => [
            'en' => ['Copyright text at the bottom of the page', ['Footer copyright text']],
        ],
        'brand_primary_color' => [
            'en' => ['Color of buttons, links and the bottom of the website', ['Primary brand color (dark charcoal)']],
            'ar' => ['لون الأزرار والروابط وأسفل الموقع', ['اللون الأساسي للعلامة (رمادي فحمي داكن)']],
        ],
        'brand_secondary_color' => [
            'en' => ['Background of the website in light mode', ['Secondary brand color (cream/linen)', 'Secondary brand color (cream)']],
            'ar' => ['خلفية الموقع في الوضع الفاتح', ['اللون الثانوي للعلامة (كريمي)']],
        ],
        'brand_accent_color' => [
            'en' => ['Color of small highlights and gradients on the website', ['Accent brand color (taupe/sand)', 'Accent brand color (sand)']],
            'ar' => ['لون التفاصيل البارزة والتدرجات في الموقع', ['لون الإبراز للعلامة (رملي)']],
        ],
        'social_instagram' => [
            'en' => ['Link to the studio page on Instagram', ['Instagram URL', 'Instagram link & icon (JSON with url and icon)', 'Instagram link and icon (JSON with url and icon)']],
            'ar' => ['رابط صفحة الاستوديو على إنستغرام', ['رابط إنستغرام وأيقونته (JSON فيه url وicon)']],
        ],
        'social_facebook' => [
            'en' => ['Link to the studio page on Facebook', ['Facebook URL', 'Facebook link & icon (JSON with url and icon)', 'Facebook link and icon (JSON with url and icon)']],
            'ar' => ['رابط صفحة الاستوديو على فيسبوك', ['رابط فيسبوك وأيقونته (JSON فيه url وicon)']],
        ],
        'social_twitter' => [
            'en' => ['Link to the studio page on Twitter (X)', ['Twitter URL', 'Twitter link & icon (JSON with url and icon)', 'Twitter link and icon (JSON with url and icon)']],
            'ar' => ['رابط صفحة الاستوديو على تويتر (X)', ['رابط تويتر وأيقونته (JSON فيه url وicon)']],
        ],
        'social_youtube' => [
            'en' => ['Link to the studio channel on YouTube', ['Youtube URL', 'Youtube link & icon (JSON with url and icon)', 'YouTube link and icon (JSON with url and icon)']],
            'ar' => ['رابط قناة الاستوديو على يوتيوب', ['رابط يوتيوب وأيقونته (JSON فيه url وicon)']],
        ],
        'walk_in_price' => [
            'en' => ['Price of one class without a package, in the base currency', ['Walk-in session price in base currency']],
        ],
        'maintenance_mode' => [
            'en' => ['Tells the mobile app that maintenance is in progress. The website and bookings keep working.', ['Whether the app is in maintenance mode']],
            'ar' => ['يُعلم تطبيق الهاتف بأن الصيانة جارية. يستمر الموقع والحجوزات في العمل.', ['هل التطبيق في وضع الصيانة']],
        ],
        'deep_link_scheme' => [
            'en' => ['Link prefix that opens the mobile app (without ://)', ['Deep link scheme for the mobile app (without ://)']],
        ],
    ];

    public function up(): void
    {
        if (! Schema::hasColumn('app_settings', 'name')) {
            Schema::table('app_settings', function (Blueprint $table): void {
                $table->json('name')->nullable()->after('key');
            });
        }

        foreach (self::NAMES as $key => [$en, $ar]) {
            DB::update(
                "UPDATE app_settings SET name = JSON_OBJECT('en', ?, 'ar', ?) WHERE `key` = ? AND name IS NULL",
                [$en, $ar, $key],
            );
        }

        foreach (self::DESCRIPTIONS as $key => $texts) {
            foreach ($texts as $locale => [$new, $shipped]) {
                foreach ($shipped as $original) {
                    DB::update(
                        'UPDATE app_settings SET description = JSON_SET(description, ?, ?)
                         WHERE `key` = ? AND BINARY JSON_UNQUOTE(JSON_EXTRACT(description, ?)) = ?',
                        ['$.' . $locale, $new, $key, '$.' . $locale, $original],
                    );
                }
            }
        }
    }

    /** The names are lost; keys, values and descriptions stay. */
    public function down(): void
    {
        Schema::table('app_settings', function (Blueprint $table): void {
            $table->dropColumn('name');
        });
    }
};
