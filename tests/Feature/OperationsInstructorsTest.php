<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Classes;
use App\Models\Instructor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class OperationsInstructorsTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/admin/operations/records/instructors';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->actingAs(User::factory()->admin()->create());
    }

    private function show(Instructor $instructor): array
    {
        return $this->getJson(self::URL . "/{$instructor->id}")->assertOk()->json('data');
    }

    #[Test]
    public function an_instructor_is_added_with_photo_and_links_and_edited(): void
    {
        $this->post(self::URL, [
            'name' => ['en' => 'Sara', 'ar' => 'سارة'],
            'social_links' => [['platform' => 'instagram', 'url' => 'https://instagram.com/sara']],
            'image' => UploadedFile::fake()->image('a.jpg'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $instructor = Instructor::query()->sole();
        $first = $instructor->image;
        Storage::disk('public')->assertExists($first);
        $this->assertSame('سارة', $instructor->getTranslation('name', 'ar'));
        $this->assertSame('instagram', $instructor->social_links[0]['platform']);

        $version = $this->show($instructor)['version'];
        $this->postJson(self::URL . "/{$instructor->id}", ['name' => ['en' => 'Sara B', 'ar' => 'سارة'], 'version' => $version, 'remove_image' => 1])->assertOk();
        $instructor->refresh();
        $this->assertSame('Sara B', $instructor->getTranslation('name', 'en'));
        $this->assertSame([], $instructor->social_links);
        $this->assertNull($instructor->image);
        Storage::disk('public')->assertMissing($first);

        $this->postJson(self::URL . "/{$instructor->id}", ['name' => ['en' => 'Late', 'ar' => 'x'], 'version' => $version])
            ->assertStatus(409)->assertJsonPath('code', 'RECORD_CONFLICT');
    }

    #[Test]
    public function both_names_are_required_and_links_must_be_addresses(): void
    {
        $this->postJson(self::URL, ['name' => ['en' => 'Sara', 'ar' => ''], 'social_links' => [['platform' => 'instagram', 'url' => 'javascript:alert(1)']]])
            ->assertUnprocessable()->assertJsonValidationErrors(['name.ar', 'social_links.0.url']);
    }

    #[Test]
    public function one_who_teaches_cannot_be_deleted(): void
    {
        $class = Classes::factory()->create();
        $instructor = $class->instructor ?? tap(Instructor::factory()->create(), fn ($new) => $class->update(['instructor_id' => $new->id]));

        $this->assertNotNull($this->show($instructor)['blocked']);
        $this->postJson(self::URL . "/{$instructor->id}/delete")->assertStatus(422);
        $this->assertNotSoftDeleted($instructor);
        $this->assertCount(1, $this->show($instructor)['detail']['tables'][0]['rows']);

        // A deleted class still names them: delete is possible, permanent delete is not.
        $class->delete();
        $this->postJson(self::URL . "/{$instructor->id}/delete")->assertOk();
        $this->postJson(self::URL . "/{$instructor->id}/force_delete")->assertStatus(422);
        $this->assertDatabaseHas('instructors', ['id' => $instructor->id]);
    }

    #[Test]
    public function delete_restore_and_permanent_delete_work_one_by_one_and_together(): void
    {
        $first = Instructor::factory()->create();
        $second = Instructor::factory()->create();

        $this->postJson(self::URL . '/bulk/delete', ['ids' => [$first->id, $second->id]])->assertOk()->assertJsonPath('data.done', 2);
        $this->assertSoftDeleted($first);
        $this->assertSame([], $this->getJson(self::URL)->json('data'));
        $this->assertCount(2, $this->getJson(self::URL . '?filters[deleted]=deleted')->json('data'));

        $this->postJson(self::URL . "/{$first->id}/restore")->assertOk();
        $this->assertNotSoftDeleted($first);

        $this->postJson(self::URL . "/{$second->id}/force_delete")->assertOk();
        $this->assertDatabaseMissing('instructors', ['id' => $second->id]);
    }
}
