"""FER embedding / logits from fine-tuned ResNet18 (ImageNet → FER-2013)."""

from __future__ import annotations

from pathlib import Path
from typing import Any

import cv2
import numpy as np

_DEFAULT_CKPT = Path(__file__).resolve().parents[2] / "models" / "fer" / "resnet18_fer2013.pt"


class EmbeddingExtractor:
    def __init__(self, config: dict[str, Any], mode: str = "embedding"):
        self.config = config
        self.mode = mode  # embedding | emotion_logits
        self.model = None
        self.device = None
        self.input_size = 64
        fcfg = config.get("features", {})
        self.ckpt = Path(fcfg.get("fer_checkpoint") or _DEFAULT_CKPT)
        if not self.ckpt.is_file():
            repo_root = Path(__file__).resolve().parents[2]
            candidate = repo_root / self.ckpt
            if candidate.is_file():
                self.ckpt = candidate

    def fit_or_load(self) -> None:
        if self.model is not None:
            return
        import torch
        from torchvision import models

        if not self.ckpt.is_file():
            raise FileNotFoundError(
                f"FER checkpoint missing: {self.ckpt}. "
                "Run: PYTHONPATH=. python scripts/finetune_fer_resnet.py"
            )

        payload = torch.load(self.ckpt, map_location="cpu", weights_only=False)
        self.input_size = int(payload.get("input_size", 64))
        model = models.resnet18(weights=None)
        model.fc = torch.nn.Linear(model.fc.in_features, len(payload.get("emotions", [0] * 7)))
        model.load_state_dict(payload["model_state"])
        model.eval()
        self.device = torch.device("cuda" if torch.cuda.is_available() else "cpu")
        self.model = model.to(self.device)
        self._torch = torch

        # embedding = penultimate features
        self._feat = {}

        def _hook(_m, _i, o):
            self._feat["x"] = o.detach()

        model.avgpool.register_forward_hook(_hook)

    def _preprocess(self, bgr: np.ndarray):
        torch = self._torch
        gray = cv2.cvtColor(bgr, cv2.COLOR_BGR2GRAY)
        gray = cv2.resize(gray, (self.input_size, self.input_size), interpolation=cv2.INTER_LINEAR)
        x = gray.astype(np.float32) / 255.0
        x = (x - 0.5) / 0.5
        x = np.stack([x, x, x], axis=0)  # 3xHxW
        t = torch.from_numpy(x).unsqueeze(0).to(self.device)
        return t

    def transform(
        self, crops: list[np.ndarray | None], valid: np.ndarray
    ) -> np.ndarray:
        self.fit_or_load()
        torch = self._torch
        valid = np.asarray(valid, dtype=bool)
        # probe dim
        with torch.no_grad():
            dummy = np.zeros((self.input_size, self.input_size, 3), dtype=np.uint8)
            _ = self.model(self._preprocess(dummy))
            if self.mode == "emotion_logits":
                dim = 7
            else:
                dim = int(self._feat["x"].reshape(1, -1).shape[1])

        X = np.full((len(crops), dim), np.nan, dtype=float)
        with torch.no_grad():
            for i, crop in enumerate(crops):
                if not valid[i] or crop is None:
                    continue
                logits = self.model(self._preprocess(crop))
                if self.mode == "emotion_logits":
                    X[i] = logits.detach().cpu().numpy().reshape(-1)
                else:
                    X[i] = self._feat["x"].reshape(-1).cpu().numpy()
        return X
