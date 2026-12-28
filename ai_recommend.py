import sys
import json
import urllib.request

# Paste your free Google Gemini API key here (from aistudio.google.com)
# Note: Change it back to "YOUR_GEMINI_API_KEY" before uploading to GitHub!
API_KEY = "YOUR_GEMINI_API_KEY"


def rule_based_fallback(make, model, year, mileage, habits, history):
    recs = []

    if mileage >= 40000 or "hilly" in habits.lower() or "rough" in habits.lower():
        recs.append(
            f"Brake & Suspension Inspection (High Priority) - At {mileage:,} km with {habits} driving, "
            f"brake pads and suspension components need a thorough safety check."
        )

    if mileage >= 10000:
        recs.append(
            f"Full Engine Check-up & Service (High Priority) - Based on your {mileage:,} km mileage "
            f"and {habits} driving, a complete engine diagnostic, oil, and filter change is strongly recommended."
        )
    else:
        recs.append(
            f"Basic Oil Change (Medium Priority) - Keep your {year} {make} {model} running smoothly "
            f"with fresh engine oil and a filter replacement."
        )

    if "city" in habits.lower() or mileage >= 10000:
        recs.append(
            f"Tire Rotation & Alignment (Medium Priority) - Frequent {habits} driving causes uneven "
            f"tire wear; rotating and aligning your tires improves fuel efficiency."
        )

    return "\n".join(f"{i}. {rec}" for i, rec in enumerate(recs, start=1))


def get_ai_recommendation(make, model, year, mileage, habits, history):
    if not API_KEY or API_KEY == "YOUR_GEMINI_API_KEY":
        return rule_based_fallback(make, model, year, mileage, habits, history)

    prompt = (
        f"Act as an expert automotive service advisor. Analyze this car profile:\n"
        f"- Vehicle: {year} {make} {model}\n"
        f"- Current Mileage: {mileage:,} km\n"
        f"- Driving Habits: {habits}\n"
        f"- Last Service History: {history}\n\n"
        f"Recommend 2 to 3 most relevant packages ONLY from this list: "
        f"[Basic Oil Change, Full Engine Check-up & Service, Tire Rotation & Alignment, Brake & Suspension Inspection]. "
        f"Format as a numbered list (1., 2., 3.) in plain text with NO markdown or asterisks. "
        f"For each item, include Package Name, Priority (High/Medium/Low), and a concise 1-sentence reason."
    )

    url = f"https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={API_KEY}"
    payload = json.dumps({"contents": [{"parts": [{"text": prompt}]}]}).encode("utf-8")
    req = urllib.request.Request(
        url, data=payload, headers={"Content-Type": "application/json"}
    )

    try:
        with urllib.request.urlopen(req, timeout=10) as response:
            data = json.loads(response.read().decode("utf-8"))
            return data["candidates"][0]["content"]["parts"][0]["text"].strip()
    except Exception:
        return rule_based_fallback(make, model, year, mileage, habits, history)


if __name__ == "__main__":
    if hasattr(sys.stdout, "reconfigure"):
        sys.stdout.reconfigure(encoding="utf-8", errors="replace")

    if len(sys.argv) < 7:
        print("Error: Missing car profile arguments.")
        sys.exit(1)

    make = sys.argv[1].strip()
    model = sys.argv[2].strip()
    year = sys.argv[3].strip()
    try:
        mileage = int(sys.argv[4].replace(",", "").strip())
    except ValueError:
        mileage = 0
    habits = sys.argv[5].strip()
    history = sys.argv[6].strip()

    print(get_ai_recommendation(make, model, year, mileage, habits, history))