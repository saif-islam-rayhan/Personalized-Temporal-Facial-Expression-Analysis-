<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Analysis;
use App\Models\User;
use App\Support\AppSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        AppSettings::flush();
    }

    protected function tearDown(): void
    {
        foreach (['logo_path', 'favicon_path'] as $k) {
            $p = AppSettings::get($k);
            if ($p && str_starts_with($p, AppSettings::BRAND_DIR.'/')) {
                File::delete(public_path($p));
            }
        }
        AppSettings::flush();
        parent::tearDown();
    }

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    public function test_every_settings_tab_renders(): void
    {
        $admin = $this->admin();
        foreach (['general', 'analysis', 'account', 'system', 'maintenance'] as $tab) {
            $this->actingAs($admin)->get(route('admin.settings', $tab))->assertOk()->assertSee('Settings');
        }
        $this->actingAs($admin)->get('/admin/settings')->assertOk()->assertSee('Brand identity');
        $this->actingAs($admin)->get('/admin/settings/nope')->assertNotFound();
    }

    public function test_site_name_and_logo_apply_everywhere(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->patch(route('admin.settings.general'), [
            'site_name' => 'Face Lab',
            'site_tagline' => 'Thesis demo',
            'contact_email' => 'lab@example.org',
            'show_admin_link' => '0',
            'logo' => UploadedFile::fake()->image('logo.png', 128, 128),
        ])->assertRedirect(route('admin.settings', 'general'));

        $logo = AppSettings::get('logo_path');
        $this->assertNotNull($logo);
        $this->assertFileExists(public_path($logo));
        $this->assertSame('Face Lab', AppSettings::get('site_name'));
        $this->assertTrue(ActivityLog::where('action', 'settings')->exists());

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertSee('Face Lab')->assertSee($logo);
        auth()->logout();
        $this->get(route('landing'))->assertSee('Face Lab')->assertSee('lab@example.org')->assertDontSee('>Admin</a>', false);
        $this->get(route('login'))->assertSee('Face Lab');

        // replacing the logo removes the old file; "use default" removes the new one
        $this->actingAs($admin)->patch(route('admin.settings.general'), ['site_name' => 'Face Lab', 'logo' => UploadedFile::fake()->image('l2.jpg', 64, 64)]);
        $this->assertFileDoesNotExist(public_path($logo));
        $second = AppSettings::get('logo_path');
        $this->actingAs($admin)->patch(route('admin.settings.general'), ['site_name' => 'Face Lab', 'remove_logo' => '1']);
        $this->assertNull(AppSettings::get('logo_path'));
        $this->assertFileDoesNotExist(public_path($second));
    }

    public function test_general_settings_validation(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->patch(route('admin.settings.general'), ['site_name' => ''])->assertSessionHasErrors('site_name');
        $this->actingAs($admin)->patch(route('admin.settings.general'), [
            'site_name' => 'X', 'logo' => UploadedFile::fake()->create('evil.svg', 4, 'image/svg+xml'),
        ])->assertSessionHasErrors('logo');
        $this->assertNull(AppSettings::get('logo_path'));
    }

    public function test_analysis_defaults_and_public_switch(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->patch(route('admin.settings.analysis'), [
            'default_backend' => 'landmarks', 'default_baseline_seconds' => '6.5',
            'default_smooth' => 'median', 'max_upload_mb' => 50, 'public_uploads' => '0',
        ])->assertRedirect();

        $this->assertSame('landmarks', AppSettings::get('default_backend'));
        $this->assertSame(6.5, AppSettings::get('default_baseline_seconds'));
        $this->assertFalse(AppSettings::get('public_uploads'));
        $this->actingAs($admin)->get(route('admin.analyses.create'))->assertSee('value="6.5"', false);

        auth()->logout();
        $this->get(route('analyze'))->assertSee('The public demo is paused');
        $this->post(route('analyses.store'), [])->assertRedirect(route('analyze'))->assertSessionHas('error');
        $this->postJson('/api/analyses', [])->assertForbidden();
    }

    public function test_sign_out_other_sessions(): void
    {
        config(['session.driver' => 'database']);
        $admin = $this->admin();
        \DB::table('sessions')->insert(['id' => 'other-session', 'user_id' => $admin->id, 'ip_address' => '10.0.0.2', 'user_agent' => 'Mozilla/5.0 (iPhone) Safari/605', 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($admin)->post(route('admin.settings.sessions.logout'), ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->assertDatabaseHas('sessions', ['id' => 'other-session']);

        $this->actingAs($admin)->post(route('admin.settings.sessions.logout'), ['password' => 'password'])->assertRedirect();
        $this->assertDatabaseMissing('sessions', ['id' => 'other-session']);
    }

    public function test_maintenance_tasks(): void
    {
        $admin = $this->admin();
        $mk = fn (array $o) => Analysis::create(array_merge(['uuid' => (string) Str::uuid(), 'original_filename' => 'c.mp4', 'video_path' => '/x', 'status' => 'done'], $o));
        $failed = $mk(['status' => 'failed']);
        $old = $mk([]);
        $oldStar = $mk(['is_starred' => true]);
        $fresh = $mk([]);
        Analysis::whereIn('id', [$old->id, $oldStar->id])->update(['created_at' => now()->subDays(200)]);

        $this->actingAs($admin)->post(route('admin.settings.maintenance', 'failed'))->assertRedirect();
        $this->assertModelMissing($failed);

        $this->actingAs($admin)->post(route('admin.settings.maintenance', 'older'), ['days' => 90])->assertRedirect();
        $this->assertModelMissing($old);
        $this->assertModelExists($oldStar);
        $this->assertModelExists($fresh);

        $this->actingAs($admin)->post(route('admin.settings.maintenance', 'cache'))->assertRedirect()->assertSessionHas('success');
        $this->actingAs($admin)->post(route('admin.settings.maintenance', 'activity'), ['days' => 1])->assertSessionHasErrors('days');
        $this->actingAs($admin)->post(route('admin.settings.maintenance', 'nope'))->assertNotFound();
    }

    public function test_settings_are_admin_only(): void
    {
        $user = User::factory()->create(['is_admin' => false]);
        $this->actingAs($user)->get(route('admin.settings', 'general'))->assertForbidden();
        $this->actingAs($user)->patch(route('admin.settings.general'), ['site_name' => 'Hacked'])->assertForbidden();
        $this->assertSame('PTFEA', AppSettings::get('site_name'));
    }
}
