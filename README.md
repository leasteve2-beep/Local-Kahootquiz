# local_kahootquiz (v0.1.0 skeleton)

## Changelog
- **2026111107**: cmid lookup from ?attempt= now applies to EVERY quiz page lacking cmid/id (review.php included), not just reviewquestion.php.
- **2026111106**: Kahoot styling now applied on mod/quiz/reviewquestion.php (teacher per-question popup from Results). That page was not in the pagetype list and has no cmid/id param, so cmid is derived from ?attempt= via quiz_attempts -> course_modules. Unverified: pagetype string `mod-quiz-reviewquestion`.
- **2026111105**: Fixed "Submit all and finish" hidden on summary.php. The `.submitbtns { display:none }` rule (auto-check + auto-next) is now only injected on mod-quiz-attempt; summary.php reuses the `.submitbtns` wrapper for its own buttons.
- **2026111104**: ROOT CAUSE of the count failure: `question_answers` names its FK column `question`, not `questionid` (confirmed by DESCRIBE on the live DB). Query fixed.
- **2026111103**: Replaced the GROUP BY COUNT query (threw "Error reading from database" on this site) with a plain recordset counted in PHP; exception detail now logged.
- **2026111102**: Diagnostics: console logging ([local_kahootquiz]) plus a server-side lookup trail (`cfg.debug`) to find why multi-answer counts were not reaching the page; slot-number fallback match.
- **2026111101** (0.2.0): True/false support and multi-answer auto-check.
  - CSS selectors now cover `.que.truefalse` as well as `.que.multichoice`
    (via `:is()`); true/false uses blue (True) / red (False).
    True/false markup CONFIRMED: `.answer > div.r0/r1 > input[radio] + label.ms-1`
    (no `data-region` div, no `.answernumber`), so every answer-surface
    selector is now `:is([data-region="answer-label"], label)`.
  - Auto-check no longer fires on the first tick of a checkbox question.
    The hook reads the number of correct answers (answers with fraction > 0)
    from `question_answers` for the current attempt and passes only that
    COUNT to the page. Checkbox questions auto-check once that many
    options are ticked; ticking more reveals the Check button; unknown
    count = no automation. Radio/true-false auto-check on first selection.
  - Auto-next now only fires on the page load straight after a check
    (sessionStorage flag), not merely because a question is answered.
  - A "Choose N answers" hint is added above multi-answer questions.
  - Check button is hidden per question (`.kahoot-auto`) rather than
    globally, so unautomated questions keep it. No DB changes.
- **2026090614**: Fixed radio/checkbox buttons showing through on Boost
  Union with prof_alice_styles.css active (they didn't show on stock
  Boost). Root cause: that site-wide stylesheet has a global
  `input[type="radio"]`/`input[type="checkbox"]` rule using `!important`
  on display/width/height/margin (to give every radio on the site a
  custom circle look). `!important` always wins over non-`!important`
  regardless of selector specificity or load order, so it was overriding
  our hide-input rule outright even though ours is far more specific.
  Added matching `!important` to every property in that rule — with both
  sides `!important`, specificity decides normally, and our three-level
  selector wins over the site-wide one-level selector, as intended.
- **2026090613**: Adopted the hand-refined version of `styles/kahootquiz.css`
  (correct/incorrect review states, sparkle animation, centred question
  text, hidden native feedback icons, hidden "Clear my choice") as the new
  canonical file. Also: when BOTH auto-check and auto-next are enabled,
  the Check button and Previous/Next buttons are now hidden via CSS
  (`.im-controls` and `.submitbtns`, injected conditionally by
  `hook_callbacks.php` rather than living in the static CSS file, since
  it's setting-dependent). `.submitbtns`/`mod_quiz-prev-nav`/
  `mod_quiz-next-nav` are confirmed from Moodle core source
  (`mod/quiz/renderer.php::attempt_navigation_buttons()`), not guessed.
  Only fires when both settings are on — auto-check alone (auto-next off)
  still needs a visible Next button, so it isn't hidden in that case.
- **2026090612**: Fixed the auto-check selector, following real markup
  inspection. The Check button is `.im-controls button[type="submit"]`,
  not `input[type="submit"][value="Check"]` as originally guessed — it's
  a `<button>` (not `<input>`) and "Check" is its text content, not a
  `value` attribute. Auto-next was already confirmed working before this
  fix, so only the auto-check line changed.
- **2026090611**: Added a warning (via `\core\notification::warning()`,
  shown on the next page after saving) when auto-check or auto-next is
  enabled but the quiz isn't set to one question per page. Deliberately
  NOT auto-fixed — properly repaginating an existing quiz's questions is
  a structural change to `quiz_slots`, not a simple flag flip like the
  behaviour/review-option settings above, so it'd be too invasive to do
  silently. Point the teacher at the quiz's own Repaginate control instead.
- **2026090610**: Added two new settings, "Automatically check response"
  and "Automatically move to next question" (only shown once Kahoot-style
  display itself is checked, via `hideIf`). Enabling Kahoot-style display
  now also forces the quiz's question behaviour to "Immediate feedback"
  and its "During the attempt" review options to only "Whether correct"
  — reapplied every time the quiz is saved while enabled. Requires a
  proper `db/upgrade.php` this time (the table already has live data),
  adding `autocheck`/`autonext` columns.
  **Caveats**: the auto-check JS targets `input[type="submit"][value="Check"]`
  for the per-question Check button — this has NOT been verified against
  real markup yet (unlike `[data-region="answer-label"]`, which has). If
  auto-check doesn't fire, inspect that button's real markup first. Both
  auto-features assume one question per page; with more than one question
  per page, auto-check submits all questions on the page together. The
  behaviour/review-option force-set only affects new attempts, not ones
  already in progress, and bypasses quiz's own update-instance event path.
- **2026090609**: Rewrote all CSS selectors against REAL confirmed markup
  (obtained via browser inspection), replacing guesses based on
  documented/assumed stock Moodle structure. This platform's multichoice
  renderer has NO `<label>` element around each option — the input is
  linked via `aria-labelledby` to a plain `<div data-region="answer-label">`
  sibling instead. Every rule targeting `label` was structurally
  guaranteed never to match, which is exactly why the grid/hidden-input
  rules worked (they don't depend on `label`) but none of the button
  colour/padding/cursor styling did. Selectors now target
  `[data-region="answer-label"]`. Also dropped the CSS-counter-based
  letter generation — core already renders "a. "/"b. " via
  `.answernumber`, so this now just re-cases it with
  `text-transform: uppercase` instead of hiding it and reinventing it.
- **2026090608**: Removed `add_body_class()` entirely — it throws
  "Cannot call add_body_class after output has been started" when called
  from `before_standard_head_html_generation`, confirmed via testing.
  By the time head-content hooks run, the body tag is already finalised
  elsewhere in the render pipeline; this isn't platform-specific, it's
  just not what this hook point is for. Since injection was already
  conditional on the `enabled` check, body-class scoping was never
  actually necessary — CSS selectors no longer require a `body.kahoot-mode`
  prefix, and the hook now injects the CSS plus a small inline `<script>`
  directly via the hook's own `add_html()`, rather than via
  `$PAGE->add_body_class()` / `$PAGE->requires`. The AMD JS module is
  removed (its logic is now the inline script) to minimise dependence on
  further page-lifecycle machinery after several earlier surprises here.
- **2026090607**: Real fix, following diagnostic testing that pinpointed
  the actual cause. `$PAGE->cm` was confirmed EMPTY at hook-dispatch time
  on `mod/quiz/attempt.php` on this platform, even though `$PAGE->pagetype`
  (`mod-quiz-attempt`) and the request's `cmid` parameter were both correct.
  Detection now matches on `$PAGE->pagetype` + the raw `cmid`/`id` request
  parameter instead of `$PAGE->cm`, sidestepping that broken property
  entirely. This is the version to actually test properly — 602 through
  606 were progressively narrower diagnostics used to find this, not
  intended for real use.
- **2026090603**: Replaced the legacy `before_standard_html_head()`
  callback with the proper Hooks API — `db/hooks.php` registers
  `classes/hook_callbacks.php::before_standard_head_html_generation()`
  against `\core\hook\output\before_standard_head_html_generation`.
  The legacy callback was deprecated in Moodle 4.4; its compatibility
  shim should still process old-style callbacks but wasn't firing
  reliably in testing, so this moves fully onto the modern, non-deprecated
  entry point — the right call anyway for a 4.5+-only target.
- **2026090602**: Replaced `extend_navigation()` with
  `before_standard_html_head()`. Confirmed via testing that
  `mod/quiz/attempt.php` uses the stripped-down "incourse" page layout,
  which never builds a navigation tree — so `extend_navigation` never
  fired there at all, meaning the body class and CSS/JS were never
  added on the one page type that matters most. `before_standard_html_head()`
  is called directly during every page's header rendering regardless of
  layout, so it fires reliably on attempt.php, review.php, and everywhere
  else.
- **2026090601**: Fixed checkbox not persisting across page reloads. The
  pre-population code in `coursemodule_standard_elements()` was reading
  `$cm->id`, which isn't reliably set on the form's "current" data object
  — the course module id is exposed there as `$cm->coursemodule`. The
  save path was already correct; this only affected reading the value
  back. Also added `setType(..., PARAM_INT)` on the checkbox as hygiene.

Adds a "Kahoot-style display" checkbox to quiz settings. When enabled,
multiple choice questions in that quiz render as a coloured grid of
buttons (no radio/checkbox visuals) with an auto-lettered prefix
(A., B., C. ...) instead of the standard list layout.

## Architecture

- **Storage**: one row per quiz course module in `local_kahootquiz`
  (`cmid`, `enabled`). No student/personal data is stored — see
  `classes/privacy/provider.php` (implements `null_provider`).
- **Settings UI**: `local_kahootquiz_coursemodule_standard_elements()`
  in `lib.php` injects the checkbox into the quiz edit form (this
  callback fires for every activity type's form, so it checks
  `modulename === 'quiz'` and bails otherwise).
- **Saving**: `local_kahootquiz_coursemodule_edit_post_actions()`
  persists the checkbox value after the course module is saved.
- **Activation on quiz pages**: `classes/hook_callbacks.php`, registered
  via `db/hooks.php` against `\core\hook\output\before_standard_head_html_generation`.
  Detects the relevant quiz page via `$PAGE->pagetype` (checked against
  a fixed list of quiz pagetypes) plus the raw `cmid`/`id` request
  parameter — deliberately NOT via `$PAGE->cm`, which testing showed is
  empty at this point in `mod/quiz/attempt.php`'s render path on this
  platform. When the quiz is enabled, injects the CSS and a small inline
  `<script>` directly into `<head>` via the hook's own `add_html()`.
- **Display**: CSS in `styles/kahootquiz.css`, scoped under
  `.que.multichoice` only — no body class needed, since injection is
  already conditional server-side. Answer letters are generated with a
  CSS counter (correct automatically even when answers are shuffled,
  since it just counts render order). Answer images are unaffected —
  multichoice already supports images in answer text natively, the CSS
  just sizes them to fit the button.
- **JS**: a small inline `<script>` (built directly in
  `hook_callbacks.php`, not a separate AMD module) mirrors the selected
  radio/checkbox state onto the answer's grid cell (not just the label)
  so future styling can highlight the whole button. The core
  grid/colour/letter presentation works without JS at all.

## Debugging journey (kept for context — read if something breaks again)

Getting activation working reliably took several iterations, each
disproving a reasonable-looking assumption:
1. `extend_navigation()` never fired on `mod/quiz/attempt.php` — that
   layout doesn't build a navigation tree at all.
2. The legacy `before_standard_html_head()` callback (deprecated since
   4.4) didn't fire reliably either, despite its compatibility shim.
3. Moving to the proper Hooks API class fixed dispatch — confirmed via
   a deliberate diagnostic exception that showed up in the real Moodle
   stack trace.
4. Detection via `$PAGE->cm` still failed: confirmed empty at
   hook-dispatch time on this platform's `attempt.php`, even though
   `$PAGE->pagetype` and the request's `cmid` param were both correct.
   Switched detection to those instead.
5. `$PAGE->add_body_class()` itself then failed with "Cannot call
   add_body_class after output has been started" — by hook-dispatch
   time, the body tag is already finalised elsewhere in the render
   pipeline. Removed the body-class approach entirely in favour of
   directly injecting scoped CSS via the hook's `add_html()`.


## Before rolling out to all ~100 instances

1. **DOM verified (2026090609).** Confirmed via real browser inspection
   on the target platform — see the header comment in
   `styles/kahootquiz.css` for the exact structure. Still worth a spot
   check on any instance running a meaningfully different theme, since
   `[data-region="answer-label"]` is a semantic attribute (likely stable)
   but the surrounding classes (`d-flex`, `w-auto`) could still vary.
2. **Confirm the Hooks API detection still matches your platform.**
   We deliberately avoid `$PAGE->cm` here (see debugging journey above) —
   worth re-verifying pagetype/cmid detection if you deploy to instances
   running a meaningfully different theme or Moodle point release.
3. **Accessibility pass**: colour is never the only signal (letter +
   grid position also identify each option), and the native input
   stays in the DOM/tab order — only visually hidden. Worth a
   screen-reader smoke test before wide rollout.
4. **Question numbering setting**: the CSS force-hides core's own
   `.answernumber` span regardless of the question's own numbering
   setting, so there's no double-lettering — no teacher-side
   configuration needed.

## Not in scope for this plugin

The leaderboard/scoring layer is intentionally a separate plugin
project — this one only handles display.
