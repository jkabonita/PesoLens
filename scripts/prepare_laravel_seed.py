"""Offline handoff: research dataset -> versioned Laravel seed. No network or LLM."""
import hashlib
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
SOURCE = ROOT / "outputs/sahodcheck-2026-12-12/dataset.json"
TARGET = ROOT / "apps/laravel/database/data/research.json"
PREFIXES = {
    "National Capital Region (NCR)": "NCR", "Cordillera Administrative Region (CAR)": "CAR",
    "Region I (Ilocos Region)": "I", "Region II (Cagayan Valley)": "II",
    "Region III (Central Luzon)": "III", "Region IV-A (CALABARZON)": "IV-A",
    "MIMAROPA Region": "IV-B", "Region V (Bicol Region)": "V",
    "Region VI (Western Visayas)": "VI", "Negros Island Region (NIR)": "NIR",
    "Region VII (Central Visayas)": "VII", "Region VIII (Eastern Visayas)": "VIII",
    "Region IX (Zamboanga Peninsula)": "IX", "Region X (Northern Mindanao)": "X",
    "Region XI (Davao Region)": "XI", "Region XII (SOCCSKSARGEN)": "XII",
    "Region XIII (Caraga)": "CARAGA", "Bangsamoro Autonomous Region in Muslim Mindanao (BARMM)": "BARMM",
}
PREFIXES.update({
    'NCR - National Capital Region':'NCR','CAR - Cordillera Administrative Region':'CAR',
    'I - Ilocos Region':'I','II - Cagayan Valley':'II','III - Central Luzon':'III',
    'IV-A - CALABARZON':'IV-A','V - Bicol Region':'V','VI - Western Visayas':'VI',
    'VII - Central Visayas':'VII','VIII - Eastern Visayas':'VIII','IX - Zamboanga Peninsula':'IX',
    'X - Northern Mindanao':'X','XI - Davao Region':'XI','XII - SOCCSKSARGEN':'XII',
    'XIII - Caraga':'CARAGA','BARMM - Bangsamoro Autonomous Region in Muslim Mindanao':'BARMM',
})

def region(label):
    if not label.startswith("..") or label.startswith("...."):
        return None
    clean = label[2:]
    matches = [code for prefix, code in PREFIXES.items() if clean == prefix or clean.startswith(prefix + " ")]
    if len(matches) > 1:
        raise ValueError(f"Ambiguous geography: {label}")
    return matches[0] if matches else None

def main():
    raw = SOURCE.read_bytes()
    data = json.loads(raw)
    rates = data["rates"]
    for row in rates:
        next_dates = [r["effective_date"] for r in rates if r["region"] == row["region"]
                      and r["category"] == row["category"] and r["effective_date"] > row["effective_date"]]
        row["end_date"] = min(next_dates) if next_dates else None
        # The new Region II order splits the old all-sector category by locality.
        if row["region"] == "II" and row["category"] == "All sectors":
            row["end_date"] = "2026-12-16"
    thresholds = []
    for kind in ["food", "poverty"]:
        for row in data[kind]:
            code = region(row["Geolocation"])
            if code:
                thresholds.append({"region": code, "year": int(row["Year"]), "kind": kind,
                    "annual_per_capita_php": row["value"], "source_label": row["Geolocation"],
                    "source_url": row["source_url"]})
    cpi = []
    for row in data["cpi"]:
        code = region(row["Geolocation"])
        if code and row.get("period_date") and row["period_date"] <= "2026-11-30":
            cpi.append({"region": code, "component": row["Commodity Description"],
                        "period": row["period_date"], "value": row["value"], "source_url": row["source_url"]})
    payload = {"compiled_as_of": "2026-12-12", "source_sha256": hashlib.sha256(raw).hexdigest(),
               "rates": rates, "thresholds": thresholds, "cpi": cpi}
    TARGET.parent.mkdir(parents=True, exist_ok=True)
    TARGET.write_text(json.dumps(payload, ensure_ascii=False, indent=2), encoding="utf-8")
    print(f"Prepared {len(rates)} rates, {len(thresholds)} thresholds, {len(cpi)} CPI observations: {TARGET}")

if __name__ == "__main__":
    main()
