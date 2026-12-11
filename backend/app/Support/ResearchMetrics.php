<?php

namespace App\Support;

class ResearchMetrics
{
    public static function load(): array
    {
        $root = rtrim((string) config('ptfea.repo_root'), '/');
        $eval = self::readJson($root.'/experiments/eval/results.json');
        $fer = self::readJson($root.'/experiments/runs/fer_embedding_e2e/summary.json');
        $ftV2 = self::readJson($root.'/experiments/fer_finetune_v2/metrics.json');
        $ft = $ftV2 ?: ($eval['fer_finetune'] ?? self::readJson($root.'/experiments/fer_finetune/metrics.json'));
        $real = self::readJson($root.'/experiments/real_eval/results.json')['backends'] ?? [];
        $tuned = self::readJson($root.'/experiments/real_eval_tuned/results.json')['backends'] ?? [];
        $learned = self::readJson($root.'/experiments/real_learned/results.json');
        $learnedBest = $learned['runs'][$learned['best'] ?? ''] ?? [];
        $learnedV3 = self::readJson($root.'/experiments/real_learned_v3/results.json');
        $learnedV3Best = $learnedV3['runs'][$learnedV3['best'] ?? ''] ?? [];

        $syn = $eval['synthetic_rules'] ?? [];
        $abl = $eval['personalization_ablation']['by_mode'] ?? [];
        $ml = $eval['rules_vs_ml'] ?? [];

        $videoAcc = null;
        $vres = $fer['video_results'] ?? [];
        if (is_array($vres) && $vres !== []) {
            $ok = 0;
            foreach ($vres as $row) {
                if (! empty($row['ok'])) {
                    $ok++;
                }
            }
            $videoAcc = $ok / max(count($vres), 1);
        }

        return [
            'fer_val_acc' => $ft['best_val_acc'] ?? $ft['final_val_acc'] ?? null,
            'fer_proto_acc' => $fer['proto_accuracy'] ?? null,
            'fer_video_acc' => $videoAcc,
            'synthetic_n' => $syn['n'] ?? null,
            'synthetic_acc' => $syn['accuracy'] ?? null,
            'synthetic_f1' => $syn['macro_f1'] ?? null,
            'synthetic_per_class' => $syn['per_class'] ?? [],
            'personal_acc' => $abl['personal']['accuracy'] ?? null,
            'global_clip_acc' => $abl['global_clip']['accuracy'] ?? null,
            'rules_f1' => $ml['rules']['macro_f1'] ?? null,
            'ml_f1' => $ml['ml']['macro_f1'] ?? null,
            'fer_test_acc' => $ft['test_flip_tta']['accuracy'] ?? $ft['test']['accuracy'] ?? null,
            'fer_test_f1' => $ft['test_flip_tta']['macro_f1'] ?? $ft['test']['macro_f1'] ?? null,
            'fer_prev_test_acc' => $ft['previous_model_test']['accuracy'] ?? null,
            'fer_history' => $ft['history'] ?? [],
            'real_fer_acc' => $real['fer']['tpr']['accuracy'] ?? null,
            'real_fer_f1' => $real['fer']['tpr']['macro_f1'] ?? null,
            'real_lmk_acc' => $real['landmarks']['tpr']['accuracy'] ?? null,
            'real_global_acc' => $real['fer:global_clip']['tpr']['accuracy'] ?? null,
            'real_confusion' => $real['fer']['tpr']['confusion_matrix'] ?? null,
            'real_n' => $real['fer']['tpr']['n'] ?? null,
            'tuned_fer_acc' => $tuned['fer']['tpr']['accuracy'] ?? null,
            'tuned_lmk_acc' => $tuned['landmarks']['tpr']['accuracy'] ?? null,
            'learned_best' => $learned['best'] ?? null,
            'learned_acc' => $learnedBest['accuracy'] ?? null,
            'learned_f1' => $learnedBest['macro_f1'] ?? null,
            'learned_runs' => $learned['runs'] ?? [],
            'learned_v3_acc' => $learnedV3Best['accuracy'] ?? null,
            'learned_v3_f1' => $learnedV3Best['macro_f1'] ?? null,
            'backbone' => $ft['pretrained_backbone'] ?? 'ImageNet ResNet18',
            'dataset' => $ft['dataset'] ?? 'FER-2013',
        ];
    }

    public static function classExplain(string $class): string
    {
        $head = explode('/', $class)[0];

        return match ($head) {
            'Transient' => 'Normal → change → normal. A short burst that returned to this person’s own baseline.',
            'Persistent' => 'Normal → change that held. The expression stayed away from this person’s baseline.',
            'Recurrent' => 'Change ↔ normal ↔ change. The person left baseline more than once.',
            'BaselineStable' => 'No lasting departure from this person’s personal baseline was found.',
            default => 'Baseline-relative temporal classification of facial change.',
        };
    }

    public static function classTone(string $class): string
    {
        $head = explode('/', $class)[0];

        return match ($head) {
            'Transient' => 'tone-transient',
            'Persistent' => 'tone-persistent',
            'Recurrent' => 'tone-recurrent',
            'BaselineStable' => 'tone-stable',
            default => '',
        };
    }

    /** Data-viz colour per class (validated categorical slots, dark surface). */
    public static function classColor(?string $class): string
    {
        return match (explode('/', (string) $class)[0]) {
            'Transient' => '#338ced',
            'Persistent' => '#e76624',
            'Recurrent' => '#00a888',
            default => '#8fa3b8',
        };
    }

    private static function readJson(string $path): array
    {
        if (! is_file($path)) {
            return [];
        }
        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data) ? $data : [];
    }
}
