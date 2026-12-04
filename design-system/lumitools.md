# Lumitools design system (Phase 1)

Point of view: a game companion, not an admin panel. Deep ink-indigo night, one luminous mint "lumi" accent,
gear laid out like a paper-doll equipment screen. Signature: the **paper-doll gear grid** with refine "+N" gem chips
and a crimson rim on Blood Lord pieces. Plain HTML/CSS/JS, system fonts, no web fonts (offline-first).

## Tokens (paste into :root)
```css
:root{
  --bg:#0c0f1f;        /* page, ink indigo */
  --surface:#151a33;   /* cards, tab bar */
  --surface-2:#1e2447; /* slots, inputs, pressed */
  --line:#2c3466;      /* 1px borders */
  --text:#eef0ff;      /* 15:1 on bg */
  --muted:#a3abd1;     /* 7:1 on surface */
  --accent:#4fe3c8;    /* lumi mint; text on accent = --bg */
  --ok:#4ade80; --warn:#fbbf24; --fail:#ff7a7a;      /* all >=7:1 on surface */
  --bloodlord:#c42a43; --bloodlord-text:#fff;        /* 5.3:1 white on it */
  --radius:14px; --radius-sm:10px; --radius-pill:999px;
  --s1:4px; --s2:8px; --s3:12px; --s4:16px; --s5:24px; --s6:32px;
  --fs-xs:12px; --fs-sm:14px; --fs-md:16px; --fs-lg:20px; --fs-xl:28px; /* body min 16 on inputs: stops iOS zoom */
  --tap:44px; --tabbar-h:60px;
  --font:system-ui,-apple-system,"Segoe UI",Roboto,"Noto Sans Thai",sans-serif;
  --mono:ui-monospace,SFMono-Regular,Menlo,monospace; /* serials, numbers */
}
html{color-scheme:dark;background:var(--bg)}
body{margin:0;font:var(--fs-md)/1.45 var(--font);color:var(--text);background:var(--bg);
  padding-bottom:calc(var(--tabbar-h) + env(safe-area-inset-bottom) + var(--s4))}
select,input,button{font:inherit;color:var(--text);min-height:var(--tap)}
select{background-color:var(--surface-2)}
select option{background-color:var(--surface-2);color:var(--text)}
```
Headings: 700 weight, `--fs-lg`; big numbers (Silver, score) `--fs-xl` in `--mono`, `font-variant-numeric:tabular-nums`.
Viewport meta: `viewport-fit=cover`. Header top padding: `env(safe-area-inset-top)`.

## Bottom tab bar (all screens)
`<nav>` fixed bottom, height `calc(60px + env(safe-area-inset-bottom))`, `padding-bottom:env(safe-area-inset-bottom)`,
background `--surface`, top border `--line`. Tabs are a flex row of equal `<a>` (min-height 44px, icon 22px inline SVG
above 12px label). Active tab: accent colour plus a 3px accent bar on top edge (not colour alone). Later tabs
(Silver, Goals, Digest) just add more `<a>`; at 5+ tabs hide nothing, labels stay at 12px.
```
| Home | Character | Settings |   <- now (3 equal columns)
| Home | Char | Silver | Goals | Digest | Settings |  <- later, same component
```

## Home (375px)
```
+-------------------------------+
| Lumitools                     |  header, 20px
| +---------------------------+ |
| | (o) MockHero         ●on  | |  character card, surface, radius 14
| | Iron Fist  Base 99/Job 50 | |  online dot: ok + word "Online"
| | Silver 100,000   starfall | |  silver in mono
| | Last synced: 3 min ago    | |  muted 14px (Thailand time on tap/title)
| +---------------------------+ |
| +---------------------------+ |
| | BUILD CHECK · Iron Fist   | |  card with accent left edge 4px
| |  2/3   ✅ ⚠️ ❌ pips       | |  score 28px; pips = 3 icons
| |  [ Open Character  > ]    | |  full-width 48px link-button
| +---------------------------+ |
| (no token -> card "Add your   |
|  access token" + [Settings])  |
+-------------------------------+
```
Score colour: 3/3 ok, otherwise warn, 0 fail; always printed as text too.

## Character
```
+-------------------------------+
| [ Kensei | Iron Fist ]        |  segmented control, 48px, radius pill
| (i) Game shows you on Iron    |  mismatch banner: surface-2, warn left
|  Fist; checking saved Kensei. |  edge 4px, info icon, role=note
|  gear.                        |
|        [head] [face]          |  PAPER DOLL grid: 3 cols, 8px gap
| [sword][armor][shield]        |   row1: head face mouth
| [garment][shoes][ammo]        |   row2: sword armor shield
|  [acc1] [acc2]                |   row3: garment shoes ammo
|                               |   row4: accessory1 accessory2 (cols 1-2)
| STATS  STR 119 AGI 113 ...    |  chips, wrap, mono
| BUILD CHECK                   |
| ✅ Blood Lord set  6/6        |  rows, see below
| ⚠️ Stats  AGI +8 V Boots      |
| ❌ Weapon  Katana worn, ...   |
| (!) 1 tag has no gear: re-tag |  orphan notice, warn style, link
+-------------------------------+
```
**Gear slot** (a `<button>`, min-height 84px, aspect via `min-height`, never `aspect-ratio` alone): surface-2, 1px `--line`,
radius 10. Top-left: slot name 12px muted uppercase. Centre: piece name 14px, 2-line clamp. Top-right **refine chip**:
"+7" mono 12px bold, accent bg, `--bg` text, pill, min 28x20, hidden when 0. Empty slot: dashed border, "empty" muted.
**Blood Lord badge**: bottom-left pill, `--bloodlord` bg, white 11px bold "BL", followed by 11px "manual" in
`rgba(255,255,255,.8)` inside the same pill ("BL · manual"). Slot also gets `box-shadow:0 0 0 1px var(--bloodlord)`
(rim). Untagged armor-set slots show nothing extra. Tapping opens the Gear sheet.

**Build Check row**: grid `[icon 28px][text]`, padding 12px, border-bottom `--line`. Icon is an inline SVG circle with glyph
(check / triangle-bang / cross) coloured ok/warn/fail, so never colour alone. Title 16px 600; reason 14px muted on one
line (wrap allowed, never truncated). fail rows get a 3px `--fail` left edge, warn `--warn`.
**Segmented control**: `role=radiogroup`, two `<button role=radio aria-checked>`; selected = accent bg, `--bg` text;
unselected surface-2; 2px focus ring offset -2.

## Gear bottom sheet
```
+-------------------------------+
|///////// dimmed page /////////|  scrim rgba(5,7,18,.7), tap closes
+-------------------------------+
|           ───                 |  grab bar 36x4 (decor, aria-hidden)
| +7 V Katana              [X]  |  h2 tabindex=-1 (focus target); X 44px
| Tier V · sword · Worn         |  muted
| Bonuses: STR +5  CRIT +3      |  chips
| Blood Lord set   [ toggle ]   |  switch 52x32; row min 56px
|  (Offline: can't save tags)   |  reason text shown when disabled
| History         Not available |  rows, muted value
| Where is it     with mock data|
+-------------------------------+
```
Sheet: `role=dialog aria-modal=true aria-labelledby`, max-height 85dvh, scroll inside, radius 20px 20px 0 0, bottom padding
`calc(16px + env(safe-area-inset-bottom))`. Open: `visibility:visible` with **`transition:visibility 0s`**, transform
slides 200ms; close: delay visibility `0s 200ms`. On open: focus the **h2** (never an input; keyboard shift on iPhone).
The opener element is passed explicitly to `openSheet(opener)` and refocused on close (iPhone Safari does not focus
buttons on tap). Set `inert` on the page behind (iOS 15.5+) plus Escape and scrim close. Disabled toggle uses
`aria-disabled` + `aria-describedby` pointing at the reason.

## Settings
```
| Settings                      |
| Access token                  |  label above field
| [••••••••••••••••] [Show]     |  type=password, 48px, Show toggle
| [ Save token ]                |  accent button, full width
| Character   MockHero          |  read-only; "Set on the server."
| Data source ● mock            |  status dot + word
| [ Clear cached data ]         |  outlined fail-coloured button, confirm step
```
First run with no token: Home shows the prompt card; Settings token field gets the heading focus, not the input.

## System states
- **Offline banner**: sticky under header, surface-2, warn left edge, "Offline: data from 14:20" (Asia/Bangkok), no
  dismiss; appears with `hidden` removal only (no layout jump: reserve 40px min-height while shown).
- **Last synced**: muted 14px "Last synced: 3 min ago", updates in place; turns warn colour after 60 min.
- **Errors/empty**: say what happened + fix, e.g. "Token rejected. Check it in Settings." with a link button.
- **Loading**: cached data renders first; a 2px accent progress line under the header while refreshing.

## Accessibility
- Contrast AA verified by the tokens above (text 15:1, muted 7:1, status colours >=7:1, white on blood lord 5.3:1).
- Touch targets >=44px (tabs, slots, toggle rows, chips that act); 8px gaps minimum between targets.
- Focus: `:focus-visible{outline:3px solid var(--accent);outline-offset:2px}`; never `outline:none` without replacement.
- **One live region**: `<div id="live" role="status" aria-live="polite" class="sr-only">` in `index.html`, outside any
  re-rendered view; JS writes messages (offline, synced, tag saved) into it. Do not create status nodes during render.
- Icons always paired with text; `aria-hidden` on decor. Headings in order, one `<h1>` per view (focus it on route change).
- `@media (prefers-reduced-motion:reduce){*{transition-duration:0s!important;animation:none!important}}`.
- Minimal motion otherwise: 150-200ms transform/opacity only.

## App icon (draw programmatically, 512x512 PNG)
All art stays inside the **maskable safe zone**: centre circle radius 204 (diameter 80%). Background fills the whole square.
1. Square 0,0-512,512 fill `#0c0f1f` (full bleed).
2. Ring: circle centre (256,256) r 190, stroke 14, `#2c3466`, no fill.
3. Lumi diamond: square rotated 45 deg, centre (256,256), half-diagonal 150 (points at 106/406 on each axis), fill `#4fe3c8`.
4. Cut-out: diamond, half-diagonal 78, fill `#0c0f1f` (same centre).
5. Spark: circle centre (256,256) r 26, fill `#4fe3c8`.
Check: farthest point is 190+7=197 < 204, so the maskable version is the same drawing. `icon-192.png` is the same art
downscaled; `icon-512.png` may use the identical file (art already padded), `icon-maskable-512.png` must have step 1 full-bleed.

## Wide screens (>= 600px)
Phones are unchanged. Below 600px wide, or below 500px tall (landscape phones), the layout is the mobile layout above.
At `(min-width:600px) and (min-height:500px)` the app is a 480px column (`--col`) centred over a fixed wallpaper
(`public/img/lv-wallpaper-1024.webp`, darkened by an indigo gradient). The column has a 1px gold hairline (`--frame`)
and a deep shadow; the tab bar and sheet match the column edges. At `(min-width:1000px)` the logo
(`public/img/lv-logo-480.webp`) floats in the left gutter with a cyan glow. Both images are CSS backgrounds, so
phones never request them. The art is gitignored (personal-use licence): create it with `./fetch-art.sh`.
