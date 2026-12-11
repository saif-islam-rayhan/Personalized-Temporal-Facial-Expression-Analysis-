<form method="POST" action="{{ route('admin.settings.analysis') }}" class="set-form" data-dirty-guard>
    @csrf @method('PATCH')

    <section class="a-card">
        <div class="a-card-h"><div><h2>Defaults for new analyses</h2><p>Pre-selected on <a class="a-link" href="{{ route('admin.analyses.create') }}">New analysis</a>, the live camera and the public demo. Each run can still override them.</p></div></div>
        <div class="a-grid g-2">
            <div class="a-field">
                <label>Feature backend</label>
                <div class="a-seg">
                    <label><input type="radio" name="default_backend" value="fer" @checked(old('default_backend', $app['default_backend']) === 'fer')><span>FER ResNet18</span></label>
                    <label><input type="radio" name="default_backend" value="landmarks" @checked(old('default_backend', $app['default_backend']) === 'landmarks')><span>Landmarks</span></label>
                </div>
                <small>FER reads emotion from the face image; landmarks use face geometry only (faster, less accurate).</small>
            </div>
            <div class="a-field">
                <label for="dbs">Baseline window: <output id="dbsOut">{{ rtrim(rtrim(number_format(old('default_baseline_seconds', $app['default_baseline_seconds']), 1), '0'), '.') }}</output> s</label>
                <input id="dbs" type="range" name="default_baseline_seconds" min="3" max="30" step="0.5" value="{{ old('default_baseline_seconds', $app['default_baseline_seconds']) }}" oninput="dbsOut.value=this.value">
                <small>The opening seconds treated as the person’s calm, normal face.</small>
            </div>
            <div class="a-field">
                <label for="dsm">Smoothing</label>
                <select id="dsm" name="default_smooth">
                    <option value="moving_average" @selected(old('default_smooth', $app['default_smooth']) === 'moving_average')>Moving average</option>
                    <option value="median" @selected(old('default_smooth', $app['default_smooth']) === 'median')>Median</option>
                </select>
            </div>
        </div>
    </section>

    <section class="a-card">
        <div class="a-card-h"><div><h2>Uploads &amp; public demo</h2><p>Limits and who may run the pipeline.</p></div></div>
        <div class="a-grid g-2">
            <div class="a-field">
                <label for="mum">Maximum video size (MB)</label>
                <input id="mum" type="number" name="max_upload_mb" min="1" max="2048" step="1" value="{{ old('max_upload_mb', $app['max_upload_mb']) }}">
                <small>
                    PHP on this server accepts up to <b>{{ $phpLimitMb > 100000 ? 'unlimited' : $phpLimitMb.' MB' }}</b>, so the effective limit is <b>{{ $effectiveMb }} MB</b>.
                    @if($phpLimitMb < $app['max_upload_mb']) Start the app with <code>backend/serve.sh</code> to raise PHP’s limit. @endif
                </small>
            </div>
            <div class="a-field">
                <label>Public demo</label>
                <input type="hidden" name="public_uploads" value="0">
                <label class="a-switch"><input type="checkbox" name="public_uploads" value="1" @checked(old('public_uploads', $app['public_uploads']))><span></span><b>Visitors may upload videos and run samples on <code>/analyze</code></b></label>
                <small>When off, the public page explains that the demo is paused. Admins can always run analyses.</small>
            </div>
        </div>
        <div class="a-alert info" style="margin:.4rem 0 0;"><x-icon name="flask"/><div>Detection thresholds (τ, minimum segment length, T<sub>short</sub>/T<sub>long</sub>) are research parameters and live in <code>configs/default.yaml</code> at the repository root, so every result stays reproducible.</div></div>
    </section>

    <div class="set-save">
        <span class="dirty-note"><x-icon name="alert" :size="15"/> Unsaved changes</span>
        <a class="btn btn-ghost btn-sm" href="{{ route('admin.settings', 'analysis') }}">Discard</a>
        <button class="btn btn-primary btn-sm" type="submit"><x-icon name="check" :size="15"/> Save changes</button>
    </div>
</form>
