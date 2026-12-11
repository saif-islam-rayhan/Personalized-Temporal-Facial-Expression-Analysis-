<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Analysis;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true, 'name' => 'Ada Admin']);
    }

    private function analysis(array $over = []): Analysis
    {
        return Analysis::create(array_merge([
            'uuid' => (string) Str::uuid(),
            'original_filename' => 'clip.mp4',
            'video_path' => '/nonexistent/clip.mp4',
            'status' => 'done',
            'clip_class' => 'Recurrent/Unstable',
            'feature_backend' => 'fer',
            'tau' => 4.2,
            'segment_count' => 2,
            'duration_ms' => 12000,
            'result_json' => [
                'fps' => 10, 'n_frames' => 160, 'class' => 'Recurrent', 'stability_tag' => 'Unstable',
                'calibration' => ['start_s' => 0, 'end_s' => 8, 'n_frames' => 80, 'mu_norm' => 3.2, 'mean_sigma' => 0.04, 'tau' => 4.2, 'warnings' => []],
                'segments' => [
                    ['start_s' => 8.8, 'end_s' => 10.8, 'duration_s' => 2, 'peak' => 75.5, 'mean' => 36.7, 'stability_std' => 29.2, 'returned_to_baseline' => true],
                    ['start_s' => 11.8, 'end_s' => 13.2, 'duration_s' => 1.4, 'peak' => 74.1, 'mean' => 30.0, 'stability_std' => 20.0, 'returned_to_baseline' => true],
                ],
                'aggregates' => ['K' => 2, 'D_max' => 2, 'D_sum' => 3.4, 'M_peak' => 75.5, 'N_return' => 2, 'end_elevated' => false],
                'emotion' => ['baseline_emotion' => 'Neutral', 'sequence' => ['Neutral', 'Happy', 'Neutral', 'Happy', 'Neutral']],
                'warnings' => [],
            ],
        ], $over));
    }

    public function test_every_admin_page_renders(): void
    {
        $admin = $this->admin();
        $a = $this->analysis();
        $b = $this->analysis(['clip_class' => 'Transient', 'segment_count' => 1]);
        $this->analysis(['status' => 'failed', 'clip_class' => null, 'result_json' => null, 'error' => 'No faces detected']);

        $this->actingAs($admin);
        foreach (['/admin', '/admin/analyses', '/admin/analyses/create', '/admin/experiments', '/admin/users', '/admin/activity', '/admin/settings',
            '/admin/analyses?status=failed', '/admin/analyses?starred=1&sort=duration_ms&dir=asc', '/admin/analyses?class=Recurrent&backend=fer&q=clip',
            "/admin/analyses/{$a->uuid}", "/admin/analyses/compare?a={$a->uuid}&b={$b->uuid}"] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get("/admin/analyses/{$a->uuid}")->assertSee('Episode timeline')->assertSee('Recurrent');
    }

    public function test_failed_analysis_detail_renders(): void
    {
        $f = $this->analysis(['status' => 'failed', 'clip_class' => null, 'result_json' => null, 'error' => 'No faces detected']);
        $this->actingAs($this->admin())->get("/admin/analyses/{$f->uuid}")->assertOk()->assertSee('No faces detected');
    }

    public function test_notes_star_bulk_search_and_export(): void
    {
        $this->actingAs($this->admin());
        $a = $this->analysis();
        $b = $this->analysis(['original_filename' => 'second.mp4']);

        $this->patch("/admin/analyses/{$a->uuid}", ['notes' => 'smiled at 9s'])->assertRedirect();
        $this->assertSame('smiled at 9s', $a->fresh()->notes);

        $this->patchJson("/admin/analyses/{$a->uuid}", ['is_starred' => true])->assertOk()->assertJson(['is_starred' => true]);
        $this->assertTrue($a->fresh()->is_starred);

        $this->getJson('/admin/analyses/search?q=second')->assertOk()->assertJsonCount(1)->assertJsonPath('0.title', 'second.mp4');

        $csv = $this->get('/admin/analyses/export')->assertOk()->streamedContent();
        $this->assertStringContainsString('second.mp4', $csv);
        $this->assertStringContainsString('Neutral > Happy', $csv);

        $this->post('/admin/analyses/bulk', ['action' => 'delete', 'ids' => [$a->uuid, $b->uuid]])->assertRedirect();
        $this->assertSame(0, Analysis::count());
        $this->assertTrue(ActivityLog::where('action', 'bulk_delete')->exists());
    }

    public function test_user_management_guards(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        $this->post('/admin/users', ['name' => 'Viewer', 'email' => 'v@example.test', 'password' => 'secret-pass', 'is_admin' => 0])->assertRedirect();
        $viewer = User::where('email', 'v@example.test')->firstOrFail();
        $this->assertFalse($viewer->is_admin);

        $this->patch("/admin/users/{$viewer->id}", ['is_admin' => 1])->assertRedirect();
        $this->assertTrue($viewer->fresh()->is_admin);

        $this->patch("/admin/users/{$admin->id}", ['is_admin' => 0])->assertSessionHas('error');
        $this->assertTrue($admin->fresh()->is_admin);

        $this->delete("/admin/users/{$admin->id}")->assertSessionHas('error');
        $this->delete("/admin/users/{$viewer->id}")->assertSessionHas('success');
        $this->assertNull(User::find($viewer->id));
    }

    public function test_profile_password_change_needs_current_password(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        $this->patch('/admin/settings/profile', ['name' => 'Ada', 'current_password' => 'wrong', 'password' => 'new-pass-123', 'password_confirmation' => 'new-pass-123'])
            ->assertSessionHasErrors('current_password');
        $this->patch('/admin/settings/profile', ['name' => 'Ada', 'current_password' => 'password', 'password' => 'new-pass-123', 'password_confirmation' => 'new-pass-123'])
            ->assertSessionHasNoErrors();
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('new-pass-123', $admin->fresh()->password));
    }

    public function test_login_records_last_login_and_activity(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'email' => 'boss@example.test']);
        $this->post('/login', ['email' => 'boss@example.test', 'password' => 'password'])->assertRedirect('/admin');
        $this->assertNotNull($admin->fresh()->last_login_at);
        $this->assertTrue(ActivityLog::where('action', 'login')->where('user_id', $admin->id)->exists());
    }

    public function test_landing_and_login_pages_render_with_scene(): void
    {
        $this->get('/')->assertOk()->assertSee('heroScene', false)->assertSee('js/landing.js', false);
        $this->get('/login')->assertOk()->assertSee('data-ptfea-scene', false);
    }

    public function test_live_camera_page_and_engine_route(): void
    {
        $admin = $this->admin();
        $token = \App\Support\LiveEngine::token();
        $this->actingAs($admin)->get('/admin/live')->assertOk()
            ->assertSee('data-live', false)->assertSee($token, false)->assertSee('js/live.js', false)
            ->assertSee('aria-selected="true"><svg', false);
        $this->actingAs($admin)->get('/admin/analyses/create')->assertOk()->assertSee('data-mode="live"', false);
        // tests never spawn the Python engine; fake it as down so a running engine does not matter
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response('', 503)]);
        $this->actingAs($admin)->postJson('/admin/live/engine')->assertOk()->assertJson(['ok' => false, 'state' => 'offline']);
        $user = User::factory()->create(['is_admin' => false]);
        $this->actingAs($user)->get('/admin/live')->assertForbidden();
    }
}
