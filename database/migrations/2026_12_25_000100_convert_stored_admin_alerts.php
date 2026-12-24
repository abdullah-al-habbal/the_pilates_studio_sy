<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Alerts already in the bell were stored in another shape, under a class that no longer exists.
 * They become what UrgentVacancyNotification stores: title, body, url, url_label.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('notifications')
            ->where('type', 'not like', 'App\\\\%')
            ->select(['id', 'data'])
            ->chunkById(200, function ($rows): void {
                foreach ($rows as $row) {
                    $data = json_decode((string) $row->data, true);
                    $link = $data['actions'][0] ?? [];

                    DB::table('notifications')->where('id', $row->id)->update([
                        'type' => 'App\\Notifications\\UrgentVacancyNotification',
                        'data' => json_encode([
                            'title' => (string) ($data['title'] ?? ''),
                            'body' => (string) ($data['body'] ?? ''),
                            'url' => $link['url'] ?? null,
                            'url_label' => $link['label'] ?? null,
                        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    ]);
                }
            });
    }

    /** Nothing to undo: the texts and links are kept, only the unused display options are gone. */
    public function down(): void {}
};
