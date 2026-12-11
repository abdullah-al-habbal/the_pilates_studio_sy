<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * app_settings.description becomes translatable (Spatie, {"en": …, "ar": …}), the same json type
 * as every other translatable column. Clients now read it through the API in their language.
 *
 * - Existing text, including text an admin changed, becomes the `en` value. No English is overwritten,
 *   except the waitlist rows whose text is still the first draft (internal QA notes).
 * - `ar` is filled only where it is missing, from the map below. The map is copied here on purpose:
 *   a migration must not read config/app_settings.php, which keeps changing.
 */
return new class extends Migration
{
    /** @var array<string, array{0: string, 1: string}> key => [en, ar] */
    private const TEXTS = [
        'maintenance_mode' => ['Whether the app is in maintenance mode', 'هل التطبيق في وضع الصيانة'],
        'site_name' => ['Studio name', 'اسم الاستوديو'],
        'site_tagline' => ['Studio tagline', 'العبارة التعريفية للاستوديو'],
        'site_description' => ['Short description of the studio', 'وصف مختصر للاستوديو'],
        'site_logo' => ['Studio logo', 'شعار الاستوديو'],
        'contact_email' => ['Contact email', 'البريد الإلكتروني للتواصل'],
        'contact_phone' => ['Contact phone number', 'رقم الهاتف للتواصل'],
        'contact_address' => ['Studio address', 'عنوان الاستوديو'],
        'opening_hours_weekdays' => ['Opening hours on weekdays', 'ساعات العمل في أيام الأسبوع'],
        'opening_hours_weekends' => ['Opening hours at the weekend', 'ساعات العمل في عطلة نهاية الأسبوع'],
        'hero_title' => ['Main heading of the home page', 'العنوان الرئيسي في الصفحة الرئيسية'],
        'hero_subtitle' => ['Text under the main heading of the home page', 'النص الظاهر تحت العنوان الرئيسي في الصفحة الرئيسية'],
        'hero_stats_classes' => ['Number of weekly classes shown on the home page', 'عدد الحصص الأسبوعية المعروض في الصفحة الرئيسية'],
        'hero_stats_instructors' => ['Number of instructors shown on the home page', 'عدد المدربين المعروض في الصفحة الرئيسية'],
        'features_title' => ['Features section title', 'عنوان قسم المزايا'],
        'features_subtitle' => ['Features section text', 'نص قسم المزايا'],
        'classes_title' => ['Classes section title', 'عنوان قسم الحصص'],
        'schedule_title' => ['Schedule section title', 'عنوان قسم الجدول'],
        'instructors_title' => ['Instructors section title', 'عنوان قسم المدربين'],
        'packages_title' => ['Packages section title', 'عنوان قسم الباقات'],
        'packages_subtitle' => ['Packages section text', 'نص قسم الباقات'],
        'how_it_works_title' => ['"How it works" section title', 'عنوان قسم «كيف يعمل»'],
        'testimonials_title' => ['Client reviews section title', 'عنوان قسم آراء العملاء'],
        'cta_title' => ['App download section title', 'عنوان قسم تحميل التطبيق'],
        'cta_subtitle' => ['App download section text', 'نص قسم تحميل التطبيق'],
        'deep_link_scheme' => ['Link prefix that opens the mobile app (without ://)', 'بادئة الروابط التي تفتح تطبيق الهاتف (من دون ://)'],
        'footer_copyright' => ['Copyright text at the bottom of the page', 'نص حقوق النشر أسفل الصفحة'],
        'social_instagram' => ['Instagram link and icon (JSON with url and icon)', 'رابط إنستغرام وأيقونته (JSON فيه url وicon)'],
        'social_facebook' => ['Facebook link and icon (JSON with url and icon)', 'رابط فيسبوك وأيقونته (JSON فيه url وicon)'],
        'social_twitter' => ['Twitter link and icon (JSON with url and icon)', 'رابط تويتر وأيقونته (JSON فيه url وicon)'],
        'social_youtube' => ['YouTube link and icon (JSON with url and icon)', 'رابط يوتيوب وأيقونته (JSON فيه url وicon)'],
        'brand_primary_color' => ['Primary brand color (dark charcoal)', 'اللون الأساسي للعلامة (رمادي فحمي داكن)'],
        'brand_secondary_color' => ['Secondary brand color (cream)', 'اللون الثانوي للعلامة (كريمي)'],
        'brand_accent_color' => ['Accent brand color (sand)', 'لون الإبراز للعلامة (رملي)'],
        'hero_image' => ['Background image of the home page', 'صورة خلفية الصفحة الرئيسية'],
        'walk_in_price' => ['Price of one class without a package, in the base currency', 'سعر الحصة الواحدة من دون باقة، بالعملة الأساسية'],
        'waitlist_response_minutes' => ['Minutes a client has to accept a spot that becomes free', 'عدد الدقائق المتاحة للعميل ليقبل المقعد الذي يشغر'],
        'waitlist_travel_buffer_minutes' => ['Minutes a client needs to reach the studio before the class', 'عدد الدقائق التي يحتاجها العميل للوصول إلى الاستوديو قبل الحصة'],
        'waitlist_join_requires_credits' => ['Joining a waitlist needs an active package with credits', 'الانضمام إلى قائمة الانتظار يتطلب باقة فعّالة فيها رصيد'],
        'waitlist_max_active_per_user' => ['Most waitlists one client can be on at the same time (0 = no limit)', 'أكبر عدد من قوائم الانتظار يمكن أن يكون العميل فيها في الوقت نفسه (0 = بلا حد)'],
        'waitlist_allow_inside_cancellation_window' => ['Clients can join a waitlist in the last 24 hours before the class', 'يمكن للعملاء الانضمام إلى قائمة الانتظار خلال الساعات الـ24 الأخيرة قبل الحصة'],
    ];

    /** @var array<string, string> first-draft English of the waitlist rows (unreleased migration 000200) */
    private const DRAFT_EN = [
        'waitlist_response_minutes' => 'Minutes each waitlisted client has to claim a freed seat',
        'waitlist_travel_buffer_minutes' => 'Minutes a client needs to reach the studio before the class starts',
        'waitlist_join_requires_credits' => 'Joining a waitlist requires an active package with credits (QA Q3)',
        'waitlist_max_active_per_user' => 'Most live waitlist entries one client may hold; 0 = no limit (QA Q6)',
        'waitlist_allow_inside_cancellation_window' => 'Allow joining when the class is inside the 24h cancellation window (QA Q7)',
    ];

    public function up(): void
    {
        DB::statement(<<<'SQL'
            UPDATE app_settings
            SET description = JSON_OBJECT('en', description)
            WHERE description IS NOT NULL
              AND CASE WHEN JSON_VALID(description) THEN JSON_TYPE(description) <> 'OBJECT' ELSE TRUE END
        SQL);

        DB::statement('ALTER TABLE app_settings MODIFY description JSON NULL');

        foreach (self::DRAFT_EN as $key => $draft) {
            DB::update(
                "UPDATE app_settings SET description = JSON_SET(description, '$.en', ?)
                 WHERE `key` = ? AND JSON_UNQUOTE(JSON_EXTRACT(description, '$.en')) = ?",
                [self::TEXTS[$key][0], $key, $draft],
            );
        }

        foreach (self::TEXTS as $key => [$en, $ar]) {
            // No description at all: write both languages.
            DB::update(
                "UPDATE app_settings SET description = JSON_OBJECT('en', ?, 'ar', ?)
                 WHERE `key` = ? AND description IS NULL",
                [$en, $ar, $key],
            );

            // Arabic missing: add it, keep whatever English is there.
            DB::update(
                "UPDATE app_settings SET description = JSON_SET(description, '$.ar', ?)
                 WHERE `key` = ? AND JSON_EXTRACT(description, '$.ar') IS NULL",
                [$ar, $key],
            );
        }
    }

    /**
     * Back to plain English varchar(255). The Arabic text is lost.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE app_settings MODIFY description TEXT NULL');

        DB::statement(<<<'SQL'
            UPDATE app_settings
            SET description = LEFT(JSON_UNQUOTE(JSON_EXTRACT(description, '$.en')), 255)
            WHERE description IS NOT NULL AND JSON_VALID(description)
        SQL);

        DB::statement('ALTER TABLE app_settings MODIFY description VARCHAR(255) NULL');
    }
};
