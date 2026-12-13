# "Ask DIS" Hybrid Assistant — Implementation Plan

> Executed inline (superpowers:executing-plans); commit straight to `main` (user's standing choice).

**Goal:** A free chat assistant on every page that answers everyday questions in Urdu, Roman Urdu and English from our own database. A free AI tier is used only as an optional fallback for questions the keyword engine can't understand.

**Architecture:**
- **Phase 1** (build now): a keyword engine in plain PHP (`src/assistant*.php`) that turns a question into an intent plus filters. It answers with our existing query functions, through `public/ask.php` (JSON), shown in a small chat panel (vanilla JS, no library).
- **Phase 2** (gated, see below): a provider-neutral `ai_answer()` hook that the engine calls only when it can't classify a question. It sends the question plus already-public listings, and the phones, links and buttons shown still come from our database.

**Spec:** User decisions, 2026-12-13:
- free only, no paid API, no Anthropic account
- hybrid: keyword engine first, free AI tier only as fallback
- everyone can use it, with limits
- minimal UI, no flashy motion

## Global Constraints
- All earlier constraints still hold: PHP 8.0, prepared statements, `e()` on output, CSRF on POST, `t()` for every string (Urdu test must pass), logical CSS only, 44 px touch targets.
- **The assistant is read-only.** It never writes business data. Its only writes are rate-limit rows and the "unanswered questions" log.
- **Privacy is enforced in code, never by prompt:**
  - donor phones only for logged-in users (same rule as `donors.php`)
  - no user emails or unpublished rows in answers
  - nothing personal is ever sent to an AI service
- **Limits:** 30 questions per session per hour and 100 per IP per hour (IP stored only as a salted hash). Questions are capped at 300 characters.
- Answers are server-rendered HTML fragments built with `e()`. The JS inserts only that HTML and never builds HTML from strings.
- **No-AI path:** if Phase 2 is off or fails, every question still gets an answer. An unclassified question falls back to a directory search with "I didn't fully understand; here's what I found".

## Phase 2 — AI fallback: open questions to settle BEFORE building it
Checked against Google's live docs on 2026-12-13 (ai.google.dev now redirects to aistudio.google.com/docs):
- **API:** the current docs show the *Interactions API*: `POST https://generativelanguage.googleapis.com/v1beta/interactions`, header `x-goog-api-key`, body `model`, `input`, `system_instruction`, `generation_config.max_output_tokens`. Example model: `gemini-4-hydrogen` (free tier: "Free of charge"). The exact free-tier daily limits aren't published; they're shown per account in AI Studio.
- **Terms that conflict with a public free site (needs the user's decision):**
  - "You must be 18 years of age or older" and no use in an app "likely to be accessed by individuals under the age of 18". A public city directory probably will be.
  - Gemini API is "for developers building … for professional or business purposes, not for consumer use".
  - Free tier: Google uses submissions "to provide, improve, and develop Google products", "human reviewers may read" them, and "Do not submit sensitive, confidential, or personal information to the Unpaid Services". Users type free text, so we can only partly strip phone and email patterns.
  - Access only from an "available region". Whether Pakistan is on the list is not yet checked.
- **Decision recorded:** Phase 2 is designed (an interface plus a config switch, off by default) but **not wired to any provider** until the user has read these points and chosen. The other options are a different free provider whose terms fit, or a self-hosted open model.

## Review Focus
1. **Urdu input variants:** Arabic vs Urdu letter forms (ي/ی, ك/ک, ه/ہ), with or without diacritics, Roman Urdu spellings ("dawai", "dawa", "medical"). All must map to the same intent.
2. **Mixed or ambiguous questions** ("pharmacy and doctor in saddar", "blood"): pick one sensible intent, mention the alternative, never error.
3. **Donor phone privacy:** the same question asked as a guest vs logged in. A guest must not get phones in the fragment HTML.
4. **Abuse:** very long input, HTML or script input, rapid repeats, a missing or old CSRF token. Each gets a clear message and no PHP error.
5. **Empty results** ("dentist in xyz" with no match): an honest answer, plus a link to add the business.

---

### Task 1: Question parser + lexicon (pure)
**Files:**
- Create `src/assistant_lexicon.php`:
  - `assistant_lexicon(): array`, mapping intent and category keys to synonym lists in en, ur and Roman Urdu
  - `MANDI_SYNONYMS`
- Create `src/assistant.php`:
  - `assistant_normalize(string $q): string`: lower-case, unify Arabic to Urdu letter forms, strip diacritics and punctuation, collapse spaces
  - `assistant_parse(string $q): array` returning `['intent' => 'listings'|'donors'|'mandi'|'prayer'|'weather'|'jobs'|'notices'|'unknown', 'category' => ?string, 'blood_group' => ?string, 'item' => ?string, 'terms' => string]`, where `terms` is the leftover words used as a search query

**Intent precedence:** blood group or donor words → donors; mandi item or price words → mandi; prayer words → prayer; weather words → weather; job words → jobs; notice words → notices; a category → listings; leftover words that match something → listings with `terms`; otherwise unknown.

**Tests:** `tests/AssistantParseTest.php`, a data provider with **at least 30 real-style questions**, each with its expected parse, including:
- `'pharmacy in topanwala'`
- `'میڈیکل اسٹور ٹوپانوالہ'` (both Urdu letter forms)
- `'dawai ki dukan'`
- `'O+ blood chahiye saddar'`
- `'او پازیٹو خون'`
- `'tamatar ka rate'`, `'ٹماٹر کی قیمت'`
- `'namaz ka waqt'`, `'عصر کب ہے'`
- `'mausam'`
- `'naukri'`
- `'bijli band'`
- `'gomal university'` (terms only)
- `'asdfgh'` (unknown)
- `'<script>alert(1)</script>'` (unknown, no crash)

### Task 2: Answer builder
**Files:** in `src/assistant.php`:
- `assistant_answer(string $q, ?array $user): array` returns `['intent' => string, 'html' => string, 'understood' => bool]`
- It reuses `listing_search`, `donors_search`, `mandi_latest`, `prayer_today` / `next_prayer`, `weather_now`, `jobs_active` and `notices_active`
- At most 5 cards per answer, plus a "See all" link to the right page with the filters applied
- Donor cards include phones only when `$user` is set

**Tests:** `tests/AssistantAnswerTest.php`:
- listings answer contains the business name and a `tel:` link
- guest donors answer has no phone digits
- logged-in donors answer has phone digits
- mandi item without rates says so
- unknown intent falls back to a search and sets `understood = false`
- an injected `<b>` in a business name comes out escaped
- answers come out in Urdu when `lang` is `ur`

### Task 3: Endpoint, limits, unanswered log
**Files:**
- New table `assistant_log(id, question VARCHAR(300), intent VARCHAR(20), understood TINYINT, created_at)`. No IP or user, and rows older than 30 days are deleted.
- New table `assistant_hits(key_hash CHAR(64), created_at)`.
- `public/ask.php`: POST only, CSRF, `request_strings_only`, a 300-character cap, rate limits, JSON `{html}`.
- `assistant_rate_ok(string $sessionKey, string $ip): bool` with the salt from config.

**Tests:**
- the 31st request in an hour is refused, and a different session is still allowed
- the log stores the question and intent, prunes rows older than 30 days, and stores no IP
- over-long input is rejected

### Task 4: Chat panel UI
- A floating "Ask DIS / پوچھیں" button (bottom inline-end) opens a `<dialog>` holding:
  - a message list (`aria-live="polite"`)
  - 4 suggestion chips (Pharmacy near me / O+ donor / Tomato price / Next prayer)
  - an input and a Send button
- The JS file is `public/assistant.js`, under 120 lines, no library. The Enter key sends. A "thinking…" line shows while waiting, and Escape closes the panel.
- Styling follows the design system, with no animation beyond the existing 120 ms colour transition. It must work in RTL.
- **Verify:** screenshots at 390 px and 1440 px in English and Urdu; keyboard-only use.

### Task 5: Admin — unanswered questions
- A section in `admin.php` lists the last 50 questions where `understood = 0`, with their counts.
- This lets the admin add synonyms to the lexicon over time.
- **Test:** `assistant_unanswered(int $limit): array` groups identical questions and sorts them by count.

### Task 6 (gated): AI fallback hook
- `src/ai.php`: `ai_answer(string $question, array $publicFacts): ?string`. It returns null when `AI_PROVIDER` is empty, which is the default. The question has phone and email patterns stripped before sending.
- Decided 2026-12-13: Cloudflare Workers AI (no age limit in its terms, does not train on or keep customer content). Free-plan model `@cf/meta/llama-3.3-70b-instruct-fp8-fast` chosen after an Urdu / Roman Urdu test of five models. Token lives in env or git-ignored `storage/secrets.php`.
