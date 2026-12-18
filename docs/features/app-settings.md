# App settings

Edited only in Operations → Settings (`#settings`; active admin and main admin, gate `settings.manage`). Settings are
predefined: there is no create or delete route. The Filament resource is read-only and links here; its edit and
create pages are kept without a route and refuse to open (`canEdit`, `canCreate`).

## Where things are
- **Definition:** `config/app_settings.php` is the only source: key, group, order, kind, limits, names, help texts, default,
  `public`, `in_use`, `optional`. `SettingCatalog` reads it; the seeder, validation, panel and public API use the catalog. Only
  the migrations hold copies, on purpose (they must not change later).
- **A key without a definition** is kept, shown read-only under "Other" and never returned by the public API. **A defined key
  without a row** is listed by name in a notice above the list and uses its default.
- **Rules:** `SettingRules` (per kind), used for new values and to flag unreadable stored ones. `SettingValueCodec` converts
  between stored text and edited value. The stored formats are a contract with the website, bookings and the mobile app:
  `true`/`false`, `{"en","ar"}`, `{"url","icon"}` (cleared link: empty `url`), `#RRGGBB`, a path on the public disk, English hours.
- **Reading in code** (`AppSettingService`): `value()` typed with the default from the config, `get()` typed with your own
  default, `raw()` stored text, `getTranslated()` one language. Text that does not fit the type gives the default, never a guess.
- **List:** `GET /admin/operations/settings?group=` or `?search=`; the server filters and searches, the browser never does.

## Saving
- The browser sends only the changed fields, each with the version it loaded (`versions: {value | value_en | value_ar |
  description_en | description_ar}`). Under a row lock, a changed field whose version is old gives 409 `SETTING_CONFLICT` with
  `errors.fields` and `errors.current`; nothing is saved. Other fields never conflict and keep what another admin saved.
- `app_setting_audits` (append-only, migration `2026_12_18_000200`) gets the old and new text of the changed fields, admin, IP
  and time in the same transaction. Shown in the details dialog: `GET /admin/operations/settings/{id}/history`.
- The log line and the removal of a replaced picture come after the commit; their failure never fails the save.

## Opening hours
Each line is `Days: times`: `Sun–Thu: 8AM–8PM`, `Sat: 9AM–12PM, 4PM–9PM`, `Fri: Closed`, in English or Arabic
(`OpeningHours`). Stored in English, shown in the visitor's language; search engines get exactly the written days. Text in
another form is shown unchanged and left out of the search data.

## Pictures
JPG, PNG or WebP, checked by content, up to 5 MB or PHP's own limit if that is lower (`UploadLimit`); the panel shows the real number.
For 5 MB the server needs `upload_max_filesize` ≥ 5M and `post_max_size` ≥ 6M.

## Adding a setting
Add it to `config/app_settings.php` and a migration that inserts the row in existing databases. It is private until `'public' => true`.

## All settings
```csv
key,English name,Arabic name,group,kind,type,used by,effect,public API,validation,note
site_name,Studio Name,اسم الاستوديو,studio,localized_text,json,"LandingSettingsVO, landing.blade.php, _header, _footer","Name in the page title, header, footer and search data",yes,"English and Arabic text, up to 255 characters each",
site_tagline,Studio Tagline,العبارة التعريفية,studio,localized_text,json,"LandingSettingsVO (metaTitle), _hero, _footer",Second half of the page title; also in the hero section and footer,yes,"English and Arabic text, up to 255 characters each",
site_description,Description for Search Engines,وصف الاستوديو لمحركات البحث,studio,localized_text,json,"LandingSettingsVO (metaDescription, JSON-LD)","Search result text, cut to 155 characters there; full text in JSON-LD",yes,"English and Arabic text, up to 1000 characters each",
site_logo,Studio Logo,شعار الاستوديو,studio,image,image,"_header, _footer, landing.blade.php","Logo, browser tab icon and picture of shared links",yes,"JPG, PNG or WebP, up to 5 MB or the PHP limit",
contact_email,Contact Email,البريد الإلكتروني للتواصل,studio,email,string,_footer,Email in the footer,yes,email address,
contact_phone,Contact Phone,رقم هاتف التواصل,studio,phone,string,"_footer, JSON-LD",Phone in the footer and search data,yes,"digits, spaces, ()-, leading +",
contact_address,Studio Address,عنوان الاستوديو,studio,localized_text,json,"_footer, JSON-LD",Address in the footer and search data,yes,"English and Arabic text, up to 255 characters each",
opening_hours_weekdays,Opening Hours: First Line,ساعات العمل: السطر الأول,studio,opening_hours,string,"_footer, JSON-LD","First line of hours, in the language of the visitor; days come from the text",yes,"days: times, English or Arabic; stored in English","Key says weekdays, the value decides. Real operating days to be confirmed"
opening_hours_weekends,Opening Hours: Second Line,ساعات العمل: السطر الثاني,studio,opening_hours,string,"_footer, JSON-LD","Second line of hours, same rules",yes,"days: times, English or Arabic; stored in English","Key says weekends, the value decides"
hero_title,Main Heading,العنوان الرئيسي,website,localized_text,json,_hero,Text of that website section,yes,"English and Arabic text, up to 1000 characters each",
hero_subtitle,Text Under the Main Heading,النص أسفل العنوان الرئيسي,website,localized_text,json,_hero,Text of that website section,yes,"English and Arabic text, up to 1000 characters each",
hero_image,Main Background Image,صورة الخلفية الرئيسية,website,image,image,"_hero, landing.blade.php",Main picture; the website answers 503 without it,yes,"JPG, PNG or WebP, up to 5 MB or the PHP limit",
hero_stats_classes,Weekly Classes Shown,عدد الحصص الأسبوعية المعروض,website,number,number,_hero,Number shown in the top section,yes,whole number 0 to 100000,
hero_stats_instructors,Instructors Shown,عدد المدربين المعروض,website,number,number,_hero,Number shown in the top section,yes,whole number 0 to 100000,
features_title,Features Heading,عنوان قسم المزايا,website,localized_text,json,_features,Text of that website section,yes,"English and Arabic text, up to 255 characters each",
features_subtitle,Features Text,نص قسم المزايا,website,localized_text,json,_features,Text of that website section,yes,"English and Arabic text, up to 1000 characters each",
classes_title,Classes Heading,عنوان قسم الحصص,website,localized_text,json,_classes,Text of that website section,yes,"English and Arabic text, up to 255 characters each",
schedule_title,Schedule Heading,عنوان قسم الجدول,website,localized_text,json,_schedule,Text of that website section,yes,"English and Arabic text, up to 255 characters each",
instructors_title,Instructors Heading,عنوان قسم المدربين,website,localized_text,json,_instructors,Text of that website section,yes,"English and Arabic text, up to 255 characters each",
packages_title,Packages Heading,عنوان قسم الباقات,website,localized_text,json,_packages,Text of that website section,yes,"English and Arabic text, up to 255 characters each",
packages_subtitle,Packages Text,نص قسم الباقات,website,localized_text,json,_packages,Text of that website section,yes,"English and Arabic text, up to 1000 characters each",
how_it_works_title,How It Works Heading,عنوان قسم كيف يعمل,website,localized_text,json,_how-it-works,Text of that website section,yes,"English and Arabic text, up to 255 characters each",
testimonials_title,Client Reviews Heading,عنوان قسم آراء العملاء,website,localized_text,json,_testimonials,Text of that website section,yes,"English and Arabic text, up to 255 characters each",
cta_title,App Download Heading,عنوان قسم تحميل التطبيق,website,localized_text,json,_cta,Text of that website section,yes,"English and Arabic text, up to 255 characters each",
cta_subtitle,App Download Text (Not in Use),نص قسم تحميل التطبيق (غير مستخدم),website,localized_text,json,none (loaded by LandingSettingsVO but never printed),None: the section prints the fixed text landing.first_class_free,yes,"English and Arabic text, up to 1000 characters each",Marked Not in use in the panel
footer_copyright,Copyright Text,نص حقوق النشر,website,localized_text,json,_footer,Line at the bottom of every page,yes,"English and Arabic text, up to 255 characters each",
brand_primary_color,Main Color,اللون الأساسي,branding,color,hex_color,landing.blade.php,"Buttons, links, footer",yes,#RGB or #RRGGBB,
brand_secondary_color,Background Color,لون الخلفية,branding,color,hex_color,landing.blade.php,Page background in light mode,yes,#RGB or #RRGGBB,
brand_accent_color,Accent Color,لون الإبراز,branding,color,hex_color,landing.blade.php,Highlights and gradients,yes,#RGB or #RRGGBB,
social_instagram,Instagram Page,صفحة إنستغرام,social,social_link,string,"_footer, JSON-LD (sameAs)",Icon in the footer and link in search data; hidden when empty,yes,http(s) link or empty,
social_facebook,Facebook Page,صفحة فيسبوك,social,social_link,string,"_footer, JSON-LD (sameAs)",Icon in the footer and link in search data; hidden when empty,yes,http(s) link or empty,
social_twitter,Twitter (X) Page,صفحة تويتر (X),social,social_link,string,"_footer, JSON-LD (sameAs)",Icon in the footer and link in search data; hidden when empty,yes,http(s) link or empty,
social_youtube,YouTube Channel,قناة يوتيوب,social,social_link,string,"_footer, JSON-LD (sameAs)",Icon in the footer and link in search data; hidden when empty,yes,http(s) link or empty,
walk_in_price,Single Class Price Without a Package,سعر الحصة الواحدة من دون باقة,bookings,number,number,"BookingSessionService, PackageEloquentRepository",Price of the Walk-in package at the next walk-in; past bookings keep their amount,yes,whole number 1 to 1000000; confirmation box,A stored price that is not a positive number stops the walk-in
waitlist_response_minutes,Time Allowed to Accept an Available Spot,المهلة المتاحة لقبول المقعد,bookings,number,number,WaitlistSettings,Minutes to claim a freed seat,yes,whole number 1 to 1440,
waitlist_travel_buffer_minutes,Required Travel Time Before Class,الوقت اللازم للوصول إلى الحصة,bookings,number,number,WaitlistSettings,No offers later than this before a class,yes,whole number 0 to 1440,
waitlist_join_requires_credits,Package Required to Join the Waiting List,اشتراط باقة فيها رصيد للانضمام إلى قائمة الانتظار,bookings,toggle,boolean,WaitlistSettings,Joining needs an active package with credits,yes,on or off,
waitlist_max_active_per_user,Maximum Waiting Lists per Client,الحد الأقصى لقوائم الانتظار لكل عميل,bookings,number,number,WaitlistSettings,Waiting lists per client; 0 = no limit,yes,whole number 0 to 100,
waitlist_allow_inside_cancellation_window,Allow Joining in the Last 24 Hours,السماح بالانضمام خلال آخر 24 ساعة,bookings,toggle,boolean,WaitlistSettings,Joining allowed in the last hours before a class,yes,on or off,
maintenance_mode,Mobile App Maintenance Notice,إشعار صيانة تطبيق الهاتف,system,toggle,boolean,mobile API only,Sent to the app; the website and bookings keep working,yes,on or off; confirmation box,What the app does with it is unconfirmed
deep_link_scheme,Mobile App Link Prefix,بادئة روابط تطبيق الهاتف,system,link_prefix,string,"_schedule, landing.js",Start of the link that opens the mobile app from a class,yes,"letters, digits, + . -; not a scheme browsers run; confirmation box",
```

All are public because the repository does not show which keys the mobile app reads. Once the app team confirms, remove
`'public' => true` from the rest; `walk_in_price` and `waitlist_*` are the first candidates.

## Tests
`OperationsAppSettingsTest`, `AppSettingChangesTest`, `AppSettingExposureTest`, `AppSettingTypedValuesTest`, `OpeningHoursTest`,
`UploadLimitTest`, and `tests/Browser/run.sh` (real Chrome; own database, storage and CSS build, removed at the end).
