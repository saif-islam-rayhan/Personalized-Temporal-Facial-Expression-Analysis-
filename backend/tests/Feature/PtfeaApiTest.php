<?php

namespace Tests\Feature;

use App\Models\Analysis;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class PtfeaApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_endpoint(): void
    {
        $this->getJson('/api/health')->assertOk()->assertJson(['ok' => true]);
    }

    public function test_public_pages_render(): void
    {
        $this->get('/')->assertOk();
        $this->get('/analyze')->assertOk();
        $this->get('/research')->assertOk();
    }

    public function test_upload_requires_a_video(): void
    {
        $this->postJson('/api/analyses', [])->assertStatus(422)->assertJsonValidationErrors('video');
    }

    public function test_rejects_unknown_backend(): void
    {
        $this->postJson('/api/analyses', [
            'video' => UploadedFile::fake()->create('clip.mp4', 10, 'video/mp4'),
            'feature_backend' => 'magic',
        ])->assertStatus(422)->assertJsonValidationErrors('feature_backend');
    }

    public function test_unknown_analysis_is_404(): void
    {
        $this->getJson('/api/analyses/does-not-exist')->assertNotFound();
    }

    public function test_admin_requires_login_and_admin_flag(): void
    {
        $this->get('/admin')->assertRedirect('/login');

        $user = User::factory()->create(['is_admin' => false]);
        $this->actingAs($user)->get('/admin')->assertForbidden();

        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->get('/admin')->assertOk();
    }

    /**
     * Full bridge: Laravel -> Python pipeline -> fine-tuned FER model -> T/P/R + emotion sequence.
     */
    public function test_end_to_end_transient_clip_through_python(): void
    {
        $video = rtrim((string) config('ptfea.repo_root'), '/').'/data/raw/fer_tpr/fer_transient.mp4';
        if (! is_file($video) || ! is_file((string) config('ptfea.python'))) {
            $this->markTestSkipped('Sample clip or Python venv not available.');
        }

        $tmp = tempnam(sys_get_temp_dir(), 'ptfea').'.mp4';
        copy($video, $tmp);
        $upload = new UploadedFile($tmp, 'fer_transient.mp4', 'video/mp4', null, true);

        $res = $this->post('/api/analyses', ['video' => $upload, 'feature_backend' => 'fer'], ['Accept' => 'application/json']);

        $res->assertCreated()
            ->assertJsonPath('status', 'done')
            ->assertJsonPath('clip_class', 'Transient')
            ->assertJsonPath('baseline_emotion', 'Neutral')
            ->assertJsonPath('emotion_sequence', ['Neutral', 'Happy', 'Neutral']);

        $uuid = $res->json('uuid');
        $this->assertSame('Transient', Analysis::where('uuid', $uuid)->value('clip_class'));
        $this->get("/api/analyses/{$uuid}/timeline")->assertOk();
        $this->get("/analyses/{$uuid}")->assertOk()->assertSee('Emotion sequence');
    }
}
