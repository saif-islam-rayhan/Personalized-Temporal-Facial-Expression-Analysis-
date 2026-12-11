@php $b = $brandNow; @endphp
<form method="POST" action="{{ route('admin.settings.general') }}" enctype="multipart/form-data" class="set-form" id="generalForm" data-dirty-guard>
    @csrf @method('PATCH')

    <section class="a-card">
        <div class="a-card-h"><div><h2>Brand identity</h2><p>The name and logo appear in the admin sidebar, the public site, the login page and the browser tab.</p></div></div>

        <div class="brand-grid">
            <div>
                <div class="a-field">
                    <label for="site_name">Site name</label>
                    <div class="a-input-count">
                        <input id="site_name" name="site_name" value="{{ old('site_name', $app['site_name']) }}" maxlength="60" required autocomplete="off" data-preview="name">
                        <span class="cnt" data-count-for="site_name">0/60</span>
                    </div>
                    <small>Short names read best next to the logo; long names wrap onto two lines in a smaller size.</small>
                </div>
                <div class="a-field">
                    <label for="site_tagline">Tagline</label>
                    <input id="site_tagline" name="site_tagline" value="{{ old('site_tagline', $app['site_tagline']) }}" maxlength="140" data-preview="tagline">
                    <small>Shown in the public footer and search-engine description.</small>
                </div>

                <div class="logo-row">
                    <div class="a-field">
                        <label>Logo</label>
                        <label class="logo-drop" id="logoDrop" title="Click to choose a logo">
                            <input type="file" name="logo" accept="image/png,image/jpeg,image/webp" data-image-input="logo">
                            <span class="logo-img" data-img="logo" @if($b['logo']) style="background-image:url('{{ $b['logo'] }}')" @endif>@unless($b['logo'])<span class="a-logo"></span>@endunless</span>
                            <span class="logo-cta"><b>{{ $b['logo'] ? 'Replace logo' : 'Upload logo' }}</b><small>Click or drop an image<br>PNG, JPG or WebP, square, up to 2 MB</small></span>
                        </label>
                        <input type="hidden" name="remove_logo" value="0" data-remove="logo">
                        <button type="button" class="btn btn-ghost btn-xs" data-remove-btn="logo" @unless($b['logo']) hidden @endunless><x-icon name="trash" :size="14"/> Use default logo</button>
                    </div>
                    <div class="a-field">
                        <label>Favicon</label>
                        <label class="logo-drop sm" title="Click to choose a favicon">
                            <input type="file" name="favicon" accept="image/png,image/x-icon,.ico" data-image-input="favicon">
                            <span class="logo-img" data-img="favicon" @if($app['favicon_path'] && $b['favicon']) style="background-image:url('{{ $b['favicon'] }}')" @endif>@unless($app['favicon_path'])<x-icon name="image" :size="18"/>@endunless</span>
                            <span class="logo-cta"><b>{{ $app['favicon_path'] ? 'Replace' : 'Upload' }}</b><small>PNG or ICO, 512 KB.<br>Empty = uses the logo</small></span>
                        </label>
                        <input type="hidden" name="remove_favicon" value="0" data-remove="favicon">
                        <button type="button" class="btn btn-ghost btn-xs" data-remove-btn="favicon" @unless($app['favicon_path']) hidden @endunless><x-icon name="trash" :size="14"/> Remove</button>
                    </div>
                </div>
            </div>

            <aside class="brand-preview" aria-label="Live preview">
                <p class="pv-h">Live preview</p>
                <div class="pv-tab"><span class="pv-fav" data-img="faviconPv" @if($b['favicon']) style="background-image:url('{{ $b['favicon'] }}')" @endif></span><span data-text="name">{{ $b['name'] }}</span><span class="pv-x">×</span></div>
                <div class="pv-side">
                    <span class="pv-logo" data-img="logoPv" @if($b['logo']) style="background-image:url('{{ $b['logo'] }}')" @endif>@unless($b['logo'])<span class="a-logo"></span>@endunless</span>
                    <span @class(['a-brand-t', 'is-long' => $b['long']])><span class="a-brand-n" data-text="name">{{ $b['name'] }}</span><small>Admin</small></span>
                </div>
                <div class="pv-site">
                    <div class="pv-nav"><span class="pv-logo sm" data-img="logoPv2" @if($b['logo']) style="background-image:url('{{ $b['logo'] }}')" @endif>@unless($b['logo'])<span class="a-logo"></span>@endunless</span><b data-text="name">{{ $b['name'] }}</b><i></i><i></i><i></i></div>
                    <div class="pv-foot"><b data-text="name">{{ $b['name'] }}</b><span data-text="tagline">{{ $b['tagline'] }}</span></div>
                </div>
            </aside>
        </div>
    </section>

    <section class="a-card">
        <div class="a-card-h"><div><h2>Contact &amp; public site</h2><p>What visitors see on the public pages.</p></div></div>
        <div class="a-grid g-2">
            <div class="a-field">
                <label for="contact_email">Contact email</label>
                <input id="contact_email" type="email" name="contact_email" value="{{ old('contact_email', $app['contact_email']) }}" placeholder="research@example.org">
                <small>Shown in the public footer. Leave empty to hide it.</small>
            </div>
            <div class="a-field">
                <label>Admin link on the public site</label>
                <input type="hidden" name="show_admin_link" value="0">
                <label class="a-switch"><input type="checkbox" name="show_admin_link" value="1" @checked(old('show_admin_link', $app['show_admin_link']))><span></span><b>Show “Admin” in the site menu and footer</b></label>
                <small>Turn off to keep the login page unlisted; it stays reachable at <code>/login</code>.</small>
            </div>
        </div>
    </section>

    <div class="set-save">
        <span class="dirty-note"><x-icon name="alert" :size="15"/> Unsaved changes</span>
        <a class="btn btn-ghost btn-sm" href="{{ route('admin.settings', 'general') }}">Discard</a>
        <button class="btn btn-primary btn-sm" type="submit"><x-icon name="check" :size="15"/> Save changes</button>
    </div>
</form>
