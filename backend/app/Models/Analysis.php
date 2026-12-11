<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Analysis extends Model
{
    protected $fillable = [
        'uuid',
        'original_filename',
        'video_path',
        'status',
        'clip_class',
        'baseline_mode',
        'baseline_seconds',
        'smooth',
        'feature_backend',
        'tau',
        'segment_count',
        'result_json',
        'timeline_path',
        'result_path',
        'error',
        'notes',
        'is_starred',
        'duration_ms',
        'source',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'result_json' => 'array',
            'tau' => 'float',
            'baseline_seconds' => 'float',
            'segment_count' => 'integer',
            'is_starred' => 'boolean',
            'duration_ms' => 'integer',
        ];
    }

    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Head class without the stability suffix, e.g. "Recurrent/Unstable" -> "Recurrent". */
    public function getClassHeadAttribute(): ?string
    {
        return $this->clip_class ? explode('/', $this->clip_class)[0] : null;
    }
}
