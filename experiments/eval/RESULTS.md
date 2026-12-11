# PTFEA Evaluation Results

## FER fine-tune + baseline-relative T/P/R

- Backbone: ImageNet ResNet18 → fine-tuned on public **FER-2013**
- Checkpoint: `models/fer/resnet18_fer2013.pt`
- Fine-tune metrics: `experiments/fer_finetune/metrics.json`
- PTFEA FER E2E summary: `experiments/runs/fer_embedding_e2e/summary.json`

- Fine-tune best val acc: 0.48944444444444446

| Path | Accuracy |
|---|---:|
| FER prototype logits → T/P/R | **1.000** |
| FER Neutral/Happy videos → T/P/R | **1.000** |

This is the core research claim check: personal baseline + deviation duration/return classifies Transient / Persistent / Recurrent.

## Synthetic clip classification (rules)

- N = 120
- Accuracy = 0.958
- Macro-F1 = 0.959

| Class | Precision | Recall | F1 | Support |
|---|---:|---:|---:|---:|
| BaselineStable | 1.000 | 1.000 | 1.000 | 30 |
| Transient | 1.000 | 0.967 | 0.983 | 30 |
| Persistent | 1.000 | 0.867 | 0.929 | 30 |
| Recurrent | 0.857 | 1.000 | 0.923 | 30 |

## Personalization ablation (smoke T/P/R)

| Mode | Accuracy | Macro-F1 |
|---|---:|---:|
| personal | 1.000 | 1.000 |
| global_clip | 0.000 | 0.000 |
| global_prior | 1.000 | 1.000 |

## Rules vs ML (held-out synthetic)

| Backend | Accuracy | Macro-F1 |
|---|---:|---:|
| Rules | 0.944 | 0.944 |
| ML (RF) | 1.000 | 1.000 |
