# Phase 10 — Thesis / Report Outline

## Title
Personalized Temporal Facial Expression Analysis: Baseline-Relative Classification of Transient, Persistent, and Recurrent Facial Shifts

## Chapter plan

1. **Introduction**
   - Problem: FER says “current emotion”, not personal temporal change type
   - Goal + contribution bullet list
   - Thesis statement (one-liner from Phase 1)

2. **Related Work**
   - Paste/adapt `reports/phase1/RELATED_WORK_AND_GAP.md` table
   - Positioning rules (do/don’t claim)

3. **Proposed Framework**
   - Formal definitions from Phase 2
   - Decision tree for T/P/R
   - Worked examples

4. **System Design**
   - Architecture diagram (Phase 4)
   - Face → landmarks → baseline → deviation → segment → classify
   - Hardening (Phase 6)

5. **Datasets & Annotation**
   - Hybrid strategy (Phase 3)
   - Synthetic + smoke for controlled eval; custom/DISFA/RAVDESS plan

6. **Experiments**
   - Synthetic rules metrics
   - Personal vs global ablation
   - Rules vs ML
   - Qualitative timelines

7. **Discussion & Limitations**
   - Landmark robustness to fake warps
   - Need real annotated video for external validity
   - Threshold sensitivity

8. **Conclusion & Future Work**
   - AU/embeddings, larger custom corpus, clinical HCI studies (careful claims)

## Figures to include
1. Pipeline diagram  
2. T/P/R decision tree  
3. Timeline examples (3 classes)  
4. Personalization ablation bar chart  
5. Confusion matrix
