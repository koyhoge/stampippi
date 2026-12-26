<?php

namespace Tests\Feature;

use App\Models\StampLocation;
use App\Models\StampRally;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class VenueCsvImportTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private StampRally $rally;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::create([
            'handle' => 'csv_importer',
            'name' => 'CSV Importer',
            'email' => 'csv_importer@example.com',
            'password' => 'password',
        ]);

        $this->rally = StampRally::create([
            'creator_id' => $this->user->id,
            'title' => 'CSVインポートテストラリー',
            'slug' => 'csv-import-rally',
            'visibility' => 'public',
            'completion_condition' => 'all',
        ]);
    }

    private function csvFile(string $contents, string $name = 'venues.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $contents);
    }

    public function test_imports_venues_from_csv_with_defaults(): void
    {
        $csv = implode("\n", [
            'name,latitude,longitude,radius_meters,description,hashtag,stamp_icon_value,stamp_color',
            '会場A,35.681236,139.767125,120,最初の会場,#tag_a,castle,#E11D48',
            '会場B,35.689500,139.691700,,,,,',
        ]);

        $response = $this->actingAs($this->user)->post(route('my.rallies.locations.import', $this->rally), [
            'csv_file' => $this->csvFile($csv),
        ]);

        $response->assertRedirect(route('my.rallies.edit', $this->rally));
        $response->assertSessionHas('import_errors', []);

        $this->assertSame(2, $this->rally->locations()->count());

        $a = StampLocation::where('name', '会場A')->firstOrFail();
        $this->assertSame(120, $a->radius_meters);
        $this->assertSame('#tag_a', $a->hashtag);
        $this->assertSame('preset', $a->stamp_icon_type);
        $this->assertSame('castle', $a->stamp_icon_value);
        $this->assertSame('#E11D48', $a->stamp_color);
        $this->assertEqualsWithDelta(35.681236, $a->latitude, 0.000001);

        // Missing optional values fall back to the defaults.
        $b = StampLocation::where('name', '会場B')->firstOrFail();
        $this->assertSame(100, $b->radius_meters);
        $this->assertSame('star', $b->stamp_icon_value);
        $this->assertSame('#6366F1', $b->stamp_color);
        $this->assertGreaterThan($a->sort_order, $b->sort_order);
    }

    public function test_imports_with_japanese_headers(): void
    {
        $csv = implode("\n", [
            '館名,緯度,経度,半径,説明',
            '日本語ヘッダー会場,34.693700,135.502300,80,大阪の会場',
        ]);

        $this->actingAs($this->user)->post(route('my.rallies.locations.import', $this->rally), [
            'csv_file' => $this->csvFile($csv),
        ])->assertRedirect(route('my.rallies.edit', $this->rally));

        $loc = StampLocation::where('name', '日本語ヘッダー会場')->firstOrFail();
        $this->assertSame(80, $loc->radius_meters);
        $this->assertSame('大阪の会場', $loc->description);
    }

    public function test_imports_shift_jis_csv(): void
    {
        $csv = mb_convert_encoding(implode("\n", [
            '館名,緯度,経度',
            'SJIS会場,35.000000,135.000000',
        ]), 'SJIS-win', 'UTF-8');

        $this->actingAs($this->user)->post(route('my.rallies.locations.import', $this->rally), [
            'csv_file' => $this->csvFile($csv),
        ])->assertRedirect(route('my.rallies.edit', $this->rally));

        $this->assertNotNull(StampLocation::where('name', 'SJIS会場')->first());
    }

    public function test_skips_duplicates_and_invalid_rows(): void
    {
        $this->rally->locations()->create([
            'name' => '既存会場',
            'latitude' => 35.0,
            'longitude' => 139.0,
            'radius_meters' => 100,
            'stamp_icon_type' => 'preset',
            'stamp_icon_value' => 'star',
            'stamp_color' => '#6366F1',
            'sort_order' => 1,
        ]);

        $csv = implode("\n", [
            'name,latitude,longitude',
            '既存会場,35.100000,139.100000',
            '新規会場,35.200000,139.200000',
            '新規会場,35.300000,139.300000',
            '緯度が不正,999,139.400000',
        ]);

        $response = $this->actingAs($this->user)->post(route('my.rallies.locations.import', $this->rally), [
            'csv_file' => $this->csvFile($csv),
        ]);

        $response->assertRedirect(route('my.rallies.edit', $this->rally));
        $response->assertSessionHas('import_errors', fn ($errors) => count($errors) === 3);

        // Only the pre-existing venue and the first 新規会場 exist.
        $this->assertSame(2, $this->rally->locations()->count());
        $this->assertSame(1, StampLocation::where('name', '新規会場')->count());
    }

    public function test_missing_required_column_imports_nothing(): void
    {
        $csv = implode("\n", [
            'name,latitude',
            '会場X,35.681236',
        ]);

        $response = $this->actingAs($this->user)->post(route('my.rallies.locations.import', $this->rally), [
            'csv_file' => $this->csvFile($csv),
        ]);

        $response->assertSessionHasErrors('csv_file');
        $this->assertSame(0, $this->rally->locations()->count());
    }

    public function test_other_user_cannot_import(): void
    {
        $other = User::create([
            'handle' => 'csv_other',
            'name' => 'Other User',
            'email' => 'csv_other@example.com',
            'password' => 'password',
        ]);

        $csv = "name,latitude,longitude\n会場Y,35.0,139.0\n";

        $this->actingAs($other)->post(route('my.rallies.locations.import', $this->rally), [
            'csv_file' => $this->csvFile($csv),
        ])->assertForbidden();

        $this->assertSame(0, $this->rally->locations()->count());
    }

    public function test_template_download(): void
    {
        $response = $this->actingAs($this->user)->get(route('my.rallies.locations.import.template', $this->rally));

        $response->assertOk();
        $this->assertStringContainsString('name,latitude,longitude', $response->streamedContent());
    }
}
