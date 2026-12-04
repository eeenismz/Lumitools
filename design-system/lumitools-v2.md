# Lumitools design system v2: insight, not mirror

Extends `lumitools.md` (tokens, tone, paper-doll signature unchanged). Rule for v2: every number on screen must be
something the game does not show (derived income, spend by kind, best spare, history). Plain HTML/CSS/vanilla JS,
system fonts, no libraries, bars are CSS only. Phone first, one thumb: the primary answer sits in the top 400px.

## Navigation (4 tabs)
```
| Home | Gear | Silver | Settings |   4 equal columns, same tab component (icon 22px + 12px label)
```
Routes: `home`, `gear` (renamed from `character`; keep a redirect `#/character` -> `#/gear` for old bookmarks), `silver`,
`settings`. Gear icon: shield outline; Silver icon: coin. Active tab rule unchanged (accent + 3px top bar).

## New tokens and shared classes (add to app.css)
```css
:root{ --pos:var(--ok); --neg:var(--fail); }
/* Big stat tile: number first, label under, delta as text with arrow glyph */
.stat{display:grid;gap:var(--s1);padding:var(--s4);background:var(--surface);border:1px solid var(--line);border-radius:var(--radius)}
.stat-label{font-size:var(--fs-sm);color:var(--muted)}
.stat-num{font:700 var(--fs-xl)/1.1 var(--mono);font-variant-numeric:tabular-nums}
.stat-note{font-size:var(--fs-sm);color:var(--muted)}
.stat-grid{display:grid;grid-template-columns:1fr 1fr;gap:var(--s3)}
.stat--wide{grid-column:1/-1}
.num-pos{color:var(--pos)} .num-neg{color:var(--neg)}   /* always printed with a sign: "+1,200" / "-300" */
/* Horizontal share bar: <div class="bar"><i style="width:42%"></i></div> */
.bar{height:8px;background:var(--surface-2);border-radius:var(--radius-pill);overflow:hidden}
.bar>i{display:block;height:100%;background:var(--accent);border-radius:inherit}
.bar--neg>i{background:var(--warn)}
/* Section title row with optional right-side link */
.sec-head{display:flex;justify-content:space-between;align-items:baseline;margin:var(--s5) 0 var(--s2)}
.sec-head h2{margin:0;font-size:var(--fs-lg)}
/* Window switch reuses .seg (radiogroup). Skeleton while loading: */
.skel{background:linear-gradient(90deg,var(--surface) 0,var(--surface-2) 50%,var(--surface) 100%);
  background-size:200% 100%;border-radius:var(--radius-sm);min-height:1em;animation:sk 1.4s linear infinite}
@keyframes sk{to{background-position:-200% 0}}
/* reduced-motion rule from v1 already kills the animation; skeleton then shows flat --surface */
```
Number format: thousands separators, signed deltas use the real minus sign "−" and "+", never colour alone.
Time: "Last synced" and receipts in Asia/Bangkok (UTC+7); data from the server is UTC, convert once in one helper.

## Home: the insight dashboard
Purpose: answer "how did my silver go and what should I do next" in one glance.
```
+-------------------------------+
| Lumitools            ●Online  |  h1 + status dot with word
| MockHero · Iron Fist 99/50    |  muted one line (replaces big char card)
| [Offline: data from 14:20]    |  banner only when offline
| +---------------------------+ |
| | Silver, last 24h          | |  .stat .stat--wide, window seg below
| |  −12,400                  | |  net = silverNow − silverStart, signed
| |  Farm income ≈ +48,200    | |  derived; "≈" + (i) explains formula
| |  Biggest cost: Refine 71% | |  top byKind with .bar
| |  [==========-------]      | |
| | [ 24h | 72h ]             | |  .seg
| +---------------------------+ |
| +-------------+-------------+ |
| | Refine cost | Silver now  | |  .stat-grid
| | 1,250/try   | 100,000     | |  cost per attempt = silver/count of refine
| | 38 attempts | starfall    | |
| +-------------+-------------+ |
| | UPGRADE HINT              | |  card, accent left edge; hidden if none
| | Armor: +14 DEF vs worn    | |  from Best spare (chosen stat = DEF default)
| | [ See in Gear > ]         | |  48px link-button
| +---------------------------+ |
| | BUILD CHECK 2/3  ✅ ⚠️ ❌  | |  existing card--check, compact
| | Last synced: 3 min ago    | |
+-------------------------------+
```
Components: `.stat`, `.stat--wide`, `.stat-grid`, `.bar`, `.seg`, existing `.card.card--check`, `.pips`, `.synced`, `.banner`.
Order is fixed by value: silver net, refine cost, upgrade hint, build check. Window choice persists in localStorage and is
shared with the Silver screen. Hint card: `.card.card--hint{border-left:4px solid var(--accent)}`.
- Empty (no token): single card "Add your access token" + [Settings]. Nothing else renders.
- Loading: cached numbers render instantly; with no cache show three `.skel` blocks of stat height (88px) so nothing jumps; v1 progress line stays.
- Window too young (<24h of server history): note under net "Based on 6h of data so far", tile still shows.
- No refines in window: Refine tile shows "No refines" in muted and the label "in last 24h".
- No upgrade hint: card replaced by one muted line "No spare beats your worn gear on DEF."
- Offline: banner + last cached values; Settings link not needed.
- Error: card "Could not load the explorer. Showing data from 14:20." + [Try again] (min 48px).
A11y: h1 receives focus on route change; each `.stat` is a `<section aria-labelledby>`; the net number has a visually
hidden prefix "net loss"/"net gain"; bars have `role=img aria-label="Refine 71 percent of spending"`.

## Gear (was Character)
Purpose: see what you wear, the Blood Lord set and Build Check, and find better pieces among ~390 spares.
Top-level switch inside the screen: `.seg` with **Worn | Search** (default Worn). Job switch (Kensei | Iron Fist) stays
on Worn only.
```
Worn view                          Search view
+---------------------------+     +---------------------------+
| [ Worn | Search ]         |     | [ Worn | Search ]         |
| [ Kensei | Iron Fist ]    |     | [ Search name…        ]   |  input 48px, type=search
| (i) mismatch banner       |     | Slot [All v] Tier [All v] |  two selects, 48px
| paper doll (unchanged)    |     | Where [All v] Sort [ATK v]|  sort by stat (default: ATK)
| [Tag all worn armor as    |     | BEST SPARE PER SLOT       |  sec-head
|  Blood Lord]  (full w.)   |     | sword  +12 ATK  V Katana  |  rows, see below
| STATS chips               |     | armor  +14 DEF  ...       |
| BUILD CHECK rows          |     | 389 results               |  count, aria-live via #live
+---------------------------+     | rows ... (50 per page)    |
                                  | [ Show 50 more ]          |
                                  +---------------------------+
```
**Tag all** button: `.btn.btn--ghost.btn--block`, label "Tag worn armor as Blood Lord (6 slots)". Tap opens no
confirm (undoable): result toast via `#live` plus an inline "Undo" `.btn` for 8s in a `.banner` under the button
("Tagged 5 pieces. [Undo]"). Slots with no worn piece are skipped and named: "Face was empty." Offline: button
`aria-disabled`, reason text "Offline: can't save tags".

**Filters** (new CSS):
```css
.filters{display:grid;grid-template-columns:1fr 1fr;gap:var(--s2);margin:var(--s3) 0}
.filters .input{grid-column:1/-1}
.filters select{appearance:none;padding:0 32px 0 var(--s3);border:1px solid var(--line);border-radius:var(--radius-sm);
  background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8'%3E%3Cpath d='M1 1l5 5 5-5' fill='none' stroke='%23a3abd1' stroke-width='2'/%3E%3C/svg%3E");
  background-repeat:no-repeat;background-position:right 12px center}
/* Result row: name, meta line, stat value on the right */
.res{display:grid;grid-template-columns:1fr auto;gap:var(--s1) var(--s3);align-items:center;width:100%;text-align:left;
  min-height:64px;padding:var(--s3);background:var(--surface);border:0;border-bottom:1px solid var(--line)}
.res-name{font-weight:600}
.res-meta{grid-column:1;font-size:var(--fs-sm);color:var(--muted)}      /* "armor · Tier V · bag" */
.res-val{grid-row:1/3;grid-column:2;font:700 var(--fs-lg) var(--mono);text-align:right}   /* chosen stat total */
/* Best-spare row: spare vs worn with delta chip */
.best{composes:res}
.delta{display:inline-block;padding:2px 8px;border-radius:var(--radius-pill);font:700 var(--fs-sm) var(--mono)}
.delta--up{background:var(--ok);color:var(--bg)} .delta--down{background:var(--surface-2);color:var(--neg);border:1px solid var(--neg)}
.delta--same{background:var(--surface-2);color:var(--muted)}
```
(`.best` is shorthand: give Best-spare rows the class `res` plus `res--best`; no `composes` in real CSS.) Delta text is
"+14 DEF" or "−3 DEF" or "= same"; the up chip also shows a "▲" glyph, the down "▼". Best-spare row: line 1 spare name,
line 2 "vs worn +7 Armor (DEF 42)", right side delta chip. Only slots where a spare exists are listed; slots where worn
is already best show one muted line "Worn is best: head, face, shoes". Total stat = bonuses[stat] summed; refine ignored
and labelled "bonus only" in the sec-head hint so no false precision. Tapping any row opens the Gear sheet with that
row as opener. Search runs on `input` with 150ms debounce; filters re-render list only, never the controls.
- Empty search: "No gear matches. Clear filters" with [Clear filters] button.
- No spare gear at all: "Nothing in bag or storage."
- Loading: Worn view as v1; Search shows 6 `.skel` rows of 64px.
- Offline: works fully from cache (search is client-side); banner shown. Tagging disabled with reason.
- Error: same card as Home.
A11y: input has a visible `<label>` ("Search gear", may be `.sr-only` only if the placeholder is also present);
result count written into `#live` (debounced 500ms); selects are native; list is `<ul>` of `<li><button>`; 50-row paging
keeps the DOM small; after "Show 50 more" focus moves to the first new row.

## Gear sheet additions (v1 sheet unchanged above the new rows)
```
| +7 V Katana              [X]  |
| Tier V · sword · Worn         |
| Bonuses chips / BL toggle     |
| WHERE IS IT                   |  sec-head h3
| ● In your bag now             |  or Worn / Storage; icon + word
| Left bag 2 days ago to ... *  |  event rows, last 3 days, newest first
| HISTORY                       |
| 11 Dec 14:02  sold  12,000 S  |  at (Bangkok), from -> to, silver mono
|  Alice -> Bob                 |
| (empty) No sales or trades    |
|  recorded for this serial.    |
+-------------------------------+
```
```css
.timeline{list-style:none;margin:0;padding:0}
.timeline li{display:grid;grid-template-columns:auto 1fr auto;gap:var(--s2) var(--s3);padding:var(--s3) 0;border-bottom:1px solid var(--line)}
.timeline time{font:var(--fs-xs) var(--mono);color:var(--muted)}
.timeline .who{grid-column:2/4;font-size:var(--fs-sm);color:var(--muted)}
```
Rows are `<li>` with text, no icon-only meaning. States: loading = 2 `.skel` rows inside each section (sheet opens at once
with snapshot data; history fetches after); error = "Could not load history. [Try again]" inside that section only;
offline = "History needs a connection." (muted); empty texts as above. Fetch is by serial, cached per serial for the session.
A11y: v1 sheet rules; sections are `<h3>` under the sheet `<h2>`; async results announced via `#live` ("History loaded, 3 events").

## Silver (new route)
Purpose: show where silver went and what you really earned, which the game never tells you.
```
+-------------------------------+
| Silver                        |  h1
| [ 24h | 72h ]                 |  .seg, shared with Home
| +---------------------------+ |
| | Silver now    100,000     | |
| | Net            −12,400    | |  .stat--wide
| | Farm income ≈ +48,200 (i) | |
| +---------------------------+ |
| WHERE IT WENT   −60,600 total |  sec-head
| Refine      43,000  71% x38   |  row: label, silver, share, count
| [==============------]        |  .bar
| Repair       9,000  15% x12   |
| [=======-------------]        |
| Shop / NPC … (top 5, rest in  |
| "Other 4 kinds")              |
| BETWEEN PLAYERS               |
| Sent −15,000  Received +3,000 |  .stat-grid two tiles
| Mail ▸ Bob  −15,000 12 Dec    |  receipts list (newest 20)
| [ Show all receipts ]         |
| LAST 14 DAYS                  |  trend, appears after >=3 daily rows
| ▂ ▃ ▅ ▂ ▇ ▃ ▁ …   (bars)      |  farm per day
+-------------------------------+
```
Formula text (shown in an inline `<details>` under Farm income, 14px muted): "Farm income ≈ (silver now − silver at start) +
paid to game + sent − received. The explorer cannot see monster, quest or NPC-sale income, so this is an estimate."
Trend: daily farm bars, 7/14/30 shown depending on rows, newest on the right, selectable via the window-less `.seg`
"7d | 30d" only when >7 rows exist.
```css
.spend-row{display:grid;grid-template-columns:1fr auto;gap:var(--s1) var(--s3);padding:var(--s3) 0}
.spend-row .bar{grid-column:1/-1}
.spend-meta{font-size:var(--fs-sm);color:var(--muted)}
.trend{display:flex;align-items:flex-end;gap:4px;height:96px;padding:var(--s2) 0;border-bottom:1px solid var(--line)}
.trend>li{flex:1;list-style:none;background:var(--accent);border-radius:3px 3px 0 0;min-height:2px;height:var(--h)} /* --h set inline, e.g. style="--h:62%" */
.trend>li.neg{background:var(--warn)}   /* day with negative farm */
.trend-labels{display:flex;justify-content:space-between;font:var(--fs-xs) var(--mono);color:var(--muted)}
.receipt{display:grid;grid-template-columns:1fr auto;gap:var(--s1) var(--s3);padding:var(--s3) 0;border-bottom:1px solid var(--line)}
```
Receipt row: line 1 "Mail · Bob" (kind + counterparty, "to"/"from" spelled by direction), line 2 muted
"12 Dec 14:02 · Katana x1", right the signed silver (`.num-pos`/`.num-neg`). Kinds with silver 0 (items swapped) show
"no silver". Spend kinds get friendly names (refine -> "Refine", npc_buy -> "NPC shop", affix_forge -> "Affix forge").
- Empty window (no spending, no receipts): "No silver moved in the last 24h." + [Try 72h].
- No trend yet: "Trend appears after 3 days of data. Day 1 of 3 saved." (no placeholder bars).
- Loading: cached first; else skeleton of one `.stat--wide` plus 3 `.spend-row`.
- Offline: cached window with banner "Offline: data from 14:20"; switching to an uncached window shows "72h needs a connection."
- Error: "Could not read Silver from the explorer. [Try again]". Negative farm (silver spent from savings): show it, no alarm.
A11y: spend bars `role=img` with the percent; trend is `<ol>` with each `<li>` carrying `aria-label="12 Dec: farm +4,100"`
(hidden bar height is decorative), plus a visually-adjacent text line "Best day +9,300 on 11 Dec, average +4,200"
so the chart is not the only source; receipts are a `<ul>`; window switch announces "Showing 72 hours" via `#live`.

## Settings
Unchanged from v1, plus one row: "Data window default" `.seg` (24h | 72h) and a read-only "Server history: 6 days
saved" line (explains when the trend appears). No other additions.

## System states (extends v1)
- One shared helper per state, same wording across screens: Offline banner (v1), "Could not load X. [Try again]" card,
  `.skel` loading, "No X yet" muted card with the fix. Never a bare spinner, never an empty screen.
- Token rejected (401): any screen shows "Token rejected. Check it in Settings." + link; cached data stays visible.
- Explorer back-off (server paused 60s after a failure): message "The explorer is busy. Retrying in a minute." with
  the cached data still shown; [Try again] stays enabled but says "Try again (may be paused)".
- Stale data (>60 min): synced line turns warn colour with the word "Old data".

## Accessibility summary (v2 additions)
- Every new colour pair reuses v1 tokens (all >=7:1 on `--surface`; `--bg` on `--ok`/`--accent` chips >=9:1).
- Signed numbers, arrows (▲▼), and words carry meaning; colour is reinforcement only.
- Targets >=44px: `.res` rows 64px, selects/inputs 48px, `.seg` 48px, Undo and Try again 48px.
- All new controls get v1 `:focus-visible` ring; reduced-motion removes skeleton shimmer and sheet slide.
- Only the single `#live` region announces (counts, undo result, loaded history); no per-render status nodes.
- Fits 320px: `.stat-grid` collapses to one column under 340px (`@media(max-width:340px){.stat-grid{grid-template-columns:1fr}}`);
  `.stat-num` drops to `--fs-lg` there.

## Signature (unchanged)
The paper doll remains the identity. v2 adds one echo of it: Best-spare rows and the Home upgrade hint use the same
refine "+N" gem chip and slot-name label as the doll slot, so an upgrade reads as "the doll slot that could be better".
