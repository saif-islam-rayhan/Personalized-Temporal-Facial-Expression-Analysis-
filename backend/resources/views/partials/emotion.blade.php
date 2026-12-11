{{-- Emotion layer: baseline emotion, state sequence, per-second track. Expects $emo (array|null). --}}
@if(!empty($emo))
    <div class="panel">
        <h2 class="panel-title">Emotion sequence</h2>
        <p class="muted">
            Personal baseline emotion:
            <span class="emo-chip emo-{{ strtolower($emo['baseline_emotion'] ?? 'neutral') }}">{{ $emo['baseline_emotion'] ?? '—' }}</span>
            ({{ number_format(100 * (float) ($emo['baseline_confidence'] ?? 0), 0) }}%).
            Segment emotions are the ones that rose most above this person's own baseline.
        </p>
        <div class="emo-seq">
            @foreach(($emo['sequence'] ?? []) as $i => $label)
                @if($i > 0)<span class="emo-arrow">→</span>@endif
                <span class="emo-chip emo-{{ strtolower($label) }}">{{ $label }}</span>
            @endforeach
        </div>

        @if(!empty($emo['track']))
            <h3 class="panel-sub">Dominant emotion per second</h3>
            <div class="emo-track">
                @foreach($emo['track'] as $b)
                    <div class="emo-cell emo-{{ strtolower($b['emotion'] ?? 'none') }}"
                         title="{{ $b['t'] }}s · {{ $b['emotion'] ?? 'no face' }} ({{ number_format(100 * (float) ($b['confidence'] ?? 0), 0) }}%)"></div>
                @endforeach
            </div>
            <div class="emo-track-axis"><span>0s</span><span>{{ end($emo['track'])['t'] }}s</span></div>
        @endif

        @if(!empty($emo['baseline_distribution']))
            <h3 class="panel-sub">Baseline emotion distribution</h3>
            <div class="emo-bars">
                @foreach($emo['baseline_distribution'] as $label => $p)
                    <div class="emo-bar-row">
                        <span class="emo-bar-label">{{ $label }}</span>
                        <span class="emo-bar"><span class="emo-bar-fill emo-{{ strtolower($label) }}" style="width: {{ max(1, round(100 * (float) $p)) }}%"></span></span>
                        <span class="emo-bar-val">{{ number_format(100 * (float) $p, 1) }}%</span>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
@endif
