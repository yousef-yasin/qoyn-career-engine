import pytest

from qoyn_career.linking.scored import FEATURES, FeatureLinker, LinkCalibrator, auroc, fit_logistic


class Fixed:
    def __init__(self, name, run):
        self.name, self.run = name, run

    def rank(self, texts, k=20):
        return [self.run for _ in texts]


def test_feature_linker_features():
    fl = FeatureLinker(Fixed("bm25", [("a", 5.0), ("b", 3.0)]), Fixed("dense", [("a", 0.9), ("c", 0.7)]))
    (row,) = fl.rank_features(["x"], k=3)
    feats = dict(row)
    assert set(feats["a"]) == set(FEATURES)
    assert feats["a"]["agree"] == 1.0 and feats["a"]["rank1"] == 1.0 and feats["a"]["cos"] == 0.9
    assert feats["a"]["dense_gap12"] == pytest.approx(0.2)
    assert feats["b"]["cos"] == 0.7          # not in dense list -> dense floor


def test_logistic_learns_separable_signal_and_roundtrips(tmp_path):
    pytest.importorskip("numpy")      # fitting needs the optional [semantic] extra; scoring does not
    X = [[1, c, 0, 0, 0, 0, 0, 0, 0] for c in (0.1, 0.2, 0.3, 0.7, 0.8, 0.9)]
    y = [0, 0, 0, 1, 1, 1]
    cal = LinkCalibrator(fit_logistic(X, y, l2=0.1))
    f = lambda c: dict(zip(FEATURES, [1, c, 0, 0, 0, 0, 0, 0, 0]))  # noqa: E731
    assert cal.prob(f(0.9)) > 0.5 > cal.prob(f(0.1))
    cal.save(tmp_path / "c.json", {"threshold": 0.5})
    assert LinkCalibrator.load(tmp_path / "c.json").prob(f(0.9)) == pytest.approx(cal.prob(f(0.9)))


def test_auroc():
    assert auroc([0.9, 0.8, 0.2, 0.1], [True, True, False, False]) == 1.0
    assert auroc([0.5, 0.5], [True, False]) == 0.5
    assert auroc([0.1, 0.9], [True, False]) == 0.0


def test_shipped_calibrators_match_feature_schema():
    from importlib import resources
    for f in ("link_calibrator_rrf-small.json", "link_calibrator_rrf_e5-base.json"):
        LinkCalibrator.load(resources.files("qoyn_career.data").joinpath(f))
